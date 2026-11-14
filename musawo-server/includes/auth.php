<?php
/**
 * Musawo - authentication.
 *
 *   Dashboard : PHP session (secure, HttpOnly, SameSite=Lax cookie, 30-minute idle timeout)
 *   Mobile API: JWT access token (15 min) + rotating refresh token (30 days, stored hashed)
 *
 * Both use attempt_login(), which applies the login rate limit, the lockout
 * after repeated failures and generic error messages.
 */

use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

const AUTH_SESSION_NAME = 'musawo_session';
const AUTH_IDLE_TIMEOUT_SECONDS = 1800;
/** bcrypt hash of a random string, verified against when the email is unknown (equal timing). */
const AUTH_DUMMY_HASH = '$2y$10$e83oG9eIXrcM11MDqXFoq.59KLHptnfK1tbdbM2eUB8JCYLdpFiQW';

// ---------------------------------------------------------------------------
// Passwords
// ---------------------------------------------------------------------------

function password_algo()
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
}

/** Hash a password with Argon2id when available, otherwise bcrypt. */
function password_hash_new(string $password): string
{
    return password_hash($password, password_algo());
}

// ---------------------------------------------------------------------------
// Current user
// ---------------------------------------------------------------------------

/** Set the authenticated user for this request (used by the API after JWT checks). */
function auth_set_user(?array $user): void
{
    $GLOBALS['__musawo_user'] = $user;
}

/** The signed-in user row, or null. Dashboard: from the session. API: set by api_authenticate(). */
function current_user(): ?array
{
    if (array_key_exists('__musawo_user', $GLOBALS)) {
        return $GLOBALS['__musawo_user'];
    }
    $user = null;
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['uid'])) {
        $user = db_one('SELECT * FROM users WHERE id = ?', [(int) $_SESSION['uid']]);
    }
    $GLOBALS['__musawo_user'] = $user;
    return $user;
}

function current_user_id(): ?int
{
    $user = current_user();
    return $user ? (int) $user['id'] : null;
}

/** Record activity at most once a minute. */
function touch_last_seen(int $userId): void
{
    db_run(
        'UPDATE users SET last_seen_at = NOW() WHERE id = ? AND (last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL 60 SECOND)',
        [$userId]
    );
}

/** Demo and admin-created accounts must pick a new password, enforced in production. */
function must_change_password_enforced(array $user): bool
{
    return is_production() && (int) $user['must_change_password'] === 1;
}

// ---------------------------------------------------------------------------
// Login (shared by dashboard and API)
// ---------------------------------------------------------------------------

/**
 * Check credentials.
 *
 * Returns ['ok' => true, 'user' => row] or ['ok' => false, 'error' => code, 'message' => text].
 * Error codes: rate_limited, invalid_credentials (also used for locked accounts,
 * so nothing is revealed), account_suspended (only after a correct password).
 */
function attempt_login(string $email, string $password, string $channel = 'dashboard'): array
{
    $email = strtolower(trim($email));
    $generic = ['ok' => false, 'error' => 'invalid_credentials', 'message' => 'Invalid email or password, or the account is temporarily locked.'];

    $limit = rate_limit_login($email);
    if (!$limit['allowed']) {
        return [
            'ok' => false,
            'error' => 'rate_limited',
            'message' => 'Too many login attempts. Try again in ' . $limit['retry_after'] . ' seconds.',
            'retry_after' => $limit['retry_after'],
        ];
    }

    $user = $email !== '' ? db_one('SELECT * FROM users WHERE email = ?', [$email]) : null;
    $locked = $user !== null && $user['locked_until'] !== null && strtotime($user['locked_until']) > time();
    $passwordOk = password_verify($password, $user['password_hash'] ?? AUTH_DUMMY_HASH);
    $valid = $user !== null && $passwordOk && !$locked;

    db_run(
        'INSERT INTO login_attempts (email, ip_address, channel, success, user_agent) VALUES (?, ?, ?, ?, ?)',
        [mb_substr($email, 0, 190), client_ip(), $channel === 'api' ? 'api' : 'dashboard', $valid ? 1 : 0, user_agent()]
    );

    if (!$valid) {
        if ($user !== null && !$locked) {
            $maxFailures = max(1, (int) env('LOGIN_MAX_FAILURES', 5));
            $lockMinutes = max(1, (int) env('LOGIN_LOCKOUT_MINUTES', 15));
            $windowStart = date('Y-m-d H:i:s', time() - $lockMinutes * 60);
            $failures = (int) db_value(
                'SELECT COUNT(*) FROM login_attempts
                 WHERE email = ? AND success = 0 AND created_at > ?
                   AND created_at > COALESCE((SELECT MAX(s.created_at) FROM login_attempts s WHERE s.email = ? AND s.success = 1), ?)',
                [$email, $windowStart, $email, '1970-01-01 00:00:00']
            );
            if ($failures >= $maxFailures) {
                db_run('UPDATE users SET locked_until = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + $lockMinutes * 60), (int) $user['id']]);
                audit_log('auth.locked', 'user', (int) $user['id'], ['failures' => $failures, 'minutes' => $lockMinutes], (int) $user['id']);
            }
        }
        audit_log('auth.login_failed', 'user', $user ? (int) $user['id'] : null, ['channel' => $channel, 'locked' => $locked], $user ? (int) $user['id'] : null);
        return $generic;
    }

    if ($user['status'] === 'suspended') {
        audit_log('auth.login_blocked', 'user', (int) $user['id'], ['channel' => $channel, 'reason' => 'suspended'], (int) $user['id']);
        return ['ok' => false, 'error' => 'account_suspended', 'message' => 'This account has been suspended. Contact your administrator.'];
    }

    $userId = (int) $user['id'];
    if (password_needs_rehash($user['password_hash'], password_algo())) {
        db_run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash_new($password), $userId]);
    }
    db_run('UPDATE users SET last_login_at = NOW(), last_seen_at = NOW(), locked_until = NULL WHERE id = ?', [$userId]);
    rate_limit_clear(rate_limit_login_key($email));
    audit_log('auth.login', 'user', $userId, ['channel' => $channel], $userId);

    return ['ok' => true, 'user' => db_one('SELECT * FROM users WHERE id = ?', [$userId])];
}

// ---------------------------------------------------------------------------
// Dashboard sessions
// ---------------------------------------------------------------------------

/** Start the dashboard session with hardened cookie settings and the idle timeout. */
function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE || is_cli()) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) (AUTH_IDLE_TIMEOUT_SECONDS * 2));
    session_name(AUTH_SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() === '' ? '/' : base_path() . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    $now = time();
    if (!empty($_SESSION['uid']) && isset($_SESSION['last_activity']) && $now - (int) $_SESSION['last_activity'] > AUTH_IDLE_TIMEOUT_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_flash'][] = ['type' => 'warning', 'message' => 'You were signed out after 30 minutes without activity.'];
    }
    $_SESSION['last_activity'] = $now;
}

/** Mark the session as signed in. Regenerates the session id (session fixation defence). */
function login_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['login_at'] = time();
    $_SESSION['last_activity'] = time();
    csrf_rotate();
    auth_set_user($user);
}

/** Sign out of the dashboard and destroy the session. */
function logout_session(): void
{
    $userId = current_user_id();
    if ($userId !== null) {
        audit_log('auth.logout', 'user', $userId, ['channel' => 'dashboard'], $userId);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        if (!headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
        }
        session_destroy();
    }
    auth_set_user(null);
}

/**
 * Guard for every dashboard page. Redirects to the login page when signed out,
 * blocks suspended users, users without dashboard access and (in maintenance
 * mode) everyone who cannot manage settings, and forces a password change in
 * production for flagged accounts. Returns the user row.
 */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        if (session_status() === PHP_SESSION_ACTIVE && request_method() === 'GET') {
            $_SESSION['intended'] = (string) ($_SERVER['REQUEST_URI'] ?? '');
        }
        redirect('/dashboard/login.php');
    }
    if ($user['status'] === 'suspended') {
        logout_session();
        redirect('/dashboard/login.php', ['suspended' => 1]);
    }
    if (!can('dashboard.access')) {
        abort_page(403, 'No dashboard access', 'This account is for the Musawo mobile app and cannot open the dashboard.');
    }
    if (setting('maintenance_mode') && !can('settings.manage')) {
        abort_page(503, 'Maintenance', 'Musawo is being updated. Please try again in a few minutes.');
    }
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (must_change_password_enforced($user) && !in_array($script, ['profile.php', 'logout.php'], true)) {
        redirect('/dashboard/profile.php', ['force' => 1]);
    }
    touch_last_seen((int) $user['id']);
    return $user;
}

/** Where to send the user after a dashboard login (same-site paths only). */
function intended_url(string $default = '/dashboard/index.php'): string
{
    $intended = (string) ($_SESSION['intended'] ?? '');
    unset($_SESSION['intended']);
    if ($intended !== '' && $intended[0] === '/' && strpos($intended, '//') !== 0 && strpos($intended, '/dashboard/') !== false) {
        return $intended;
    }
    return url($default);
}

// ---------------------------------------------------------------------------
// Accounts
// ---------------------------------------------------------------------------

function email_taken(string $email, ?int $exceptUserId = null): bool
{
    return (bool) db_value('SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1', [strtolower(trim($email)), (int) $exceptUserId]);
}

function phone_taken(string $phone, ?int $exceptUserId = null): bool
{
    return (bool) db_value('SELECT 1 FROM users WHERE phone = ? AND id <> ? LIMIT 1', [$phone, (int) $exceptUserId]);
}

/**
 * Create a user and attach one role. The caller validates input and checks
 * uniqueness first. Returns the new user id.
 */
function create_user(string $fullName, string $email, string $phone, string $password, string $roleKey, string $status = 'active', ?int $assignedBy = null, bool $mustChangePassword = false): int
{
    return db_transaction(function () use ($fullName, $email, $phone, $password, $roleKey, $status, $assignedBy, $mustChangePassword) {
        $roleId = db_value('SELECT id FROM roles WHERE role_key = ?', [$roleKey]);
        if ($roleId === null) {
            throw new RuntimeException('Unknown role: ' . $roleKey);
        }
        $userId = db_insert(
            'INSERT INTO users (full_name, email, phone, password_hash, status, must_change_password) VALUES (?, ?, ?, ?, ?, ?)',
            [$fullName, strtolower(trim($email)), $phone, password_hash_new($password), $status, $mustChangePassword ? 1 : 0]
        );
        db_run('INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)', [$userId, (int) $roleId, $assignedBy]);
        return $userId;
    });
}

/** Set a new password, clear the forced-change flag and any lockout, and sign out all mobile sessions. */
function change_password(int $userId, string $newPassword): void
{
    db_run(
        'UPDATE users SET password_hash = ?, must_change_password = 0, locked_until = NULL WHERE id = ?',
        [password_hash_new($newPassword), $userId]
    );
    revoke_all_user_tokens($userId);
    audit_log('auth.password_changed', 'user', $userId, [], $userId);
    if (isset($GLOBALS['__musawo_user']['id']) && (int) $GLOBALS['__musawo_user']['id'] === $userId) {
        auth_set_user(db_one('SELECT * FROM users WHERE id = ?', [$userId]));
    }
}

/** Create a password-reset token valid for 60 minutes. Returns the raw token for the email link. */
function create_password_reset(int $userId): string
{
    $token = random_token(32);
    db_run('DELETE FROM password_resets WHERE user_id = ? AND used_at IS NULL', [$userId]);
    db_run(
        'INSERT INTO password_resets (user_id, token_hash, expires_at, ip_address) VALUES (?, ?, ?, ?)',
        [$userId, token_hash($token), date('Y-m-d H:i:s', time() + 3600), is_cli() ? null : client_ip()]
    );
    return $token;
}

/** Is this reset token still usable? Returns the user id or null. */
function check_password_reset(string $token): ?int
{
    if ($token === '') {
        return null;
    }
    $userId = db_value(
        'SELECT user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
        [token_hash($token)]
    );
    return $userId === null ? null : (int) $userId;
}

/** Use a reset token to set a new password. Each token works once. */
function consume_password_reset(string $token, string $newPassword): bool
{
    return db_transaction(function () use ($token, $newPassword) {
        $used = db_exec(
            'UPDATE password_resets SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
            [token_hash($token)]
        );
        if ($used !== 1) {
            return false;
        }
        $userId = (int) db_value('SELECT user_id FROM password_resets WHERE token_hash = ?', [token_hash($token)]);
        change_password($userId, $newPassword);
        audit_log('auth.password_reset', 'user', $userId, [], $userId);
        return true;
    });
}

/** Create an email-verification token valid for 48 hours. Returns the raw token. */
function create_email_verification(int $userId): string
{
    $token = random_token(32);
    db_run('DELETE FROM email_verifications WHERE user_id = ? AND verified_at IS NULL', [$userId]);
    db_run(
        'INSERT INTO email_verifications (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
        [$userId, token_hash($token), date('Y-m-d H:i:s', time() + 172800)]
    );
    return $token;
}

/** Confirm an email address. Returns the user id or null when the token is invalid or expired. */
function consume_email_verification(string $token): ?int
{
    if ($token === '') {
        return null;
    }
    return db_transaction(function () use ($token) {
        $hash = token_hash($token);
        $used = db_exec(
            'UPDATE email_verifications SET verified_at = NOW() WHERE token_hash = ? AND verified_at IS NULL AND expires_at > NOW()',
            [$hash]
        );
        if ($used !== 1) {
            return null;
        }
        $userId = (int) db_value('SELECT user_id FROM email_verifications WHERE token_hash = ?', [$hash]);
        db_run('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?', [$userId]);
        return $userId;
    });
}

/**
 * The user object returned to clients by /auth/login and /me:
 * profile, roles, permissions and the student / doctor / facility details.
 */
function auth_user_payload(array $user): array
{
    $userId = (int) $user['id'];
    $payload = [
        'id'                   => $userId,
        'full_name'            => $user['full_name'],
        'email'                => $user['email'],
        'phone'                => $user['phone'],
        'status'               => $user['status'],
        'email_verified'       => $user['email_verified_at'] !== null,
        'must_change_password' => must_change_password_enforced($user),
        'roles'                => user_role_keys($userId),
        'permissions'          => array_keys(user_permissions($userId)),
        'facility_id'          => user_facility_id($userId),
        'student'              => null,
        'doctor'               => null,
    ];

    $student = db_one('SELECT student_reg_no, emergency_contact_name, emergency_contact_phone FROM student_profiles WHERE user_id = ?', [$userId]);
    if ($student !== null) {
        $payload['student'] = $student;
    }

    $doctor = doctor_profile($userId);
    if ($doctor !== null) {
        $payload['doctor'] = [
            'facility_id'         => (int) $doctor['facility_id'],
            'facility_name'       => $doctor['facility_name'],
            'cadre'               => $doctor['cadre'],
            'specialty'           => ['id' => (int) $doctor['specialty_service_id'], 'key' => $doctor['specialty_key'], 'name' => $doctor['specialty_name']],
            'licence_number'      => $doctor['licence_number'],
            'licensing_council'   => $doctor['licensing_council'],
            'verification_status' => $doctor['verification_status'],
            'rejection_reason'    => $doctor['rejection_reason'],
            'availability'        => db_value('SELECT status FROM availability_status WHERE doctor_id = ?', [$userId]) ?? 'off_duty',
        ];
    }

    return $payload;
}

// ---------------------------------------------------------------------------
// JWT access tokens
// ---------------------------------------------------------------------------

function jwt_secret(): string
{
    $secret = (string) env('JWT_SECRET', '');
    if (strlen($secret) < 32) {
        throw new RuntimeException('JWT_SECRET must be set to at least 32 random characters in .env');
    }
    return $secret;
}

function jwt_ttl(): int
{
    return max(60, (int) env('JWT_TTL', 900));
}

function refresh_ttl(): int
{
    return max(3600, (int) env('REFRESH_TTL', 2592000));
}

/** Short fingerprint of the password hash: old access tokens die when the password changes. */
function jwt_password_version(array $user): string
{
    return substr(hash_hmac('sha256', (string) $user['password_hash'], jwt_secret()), 0, 12);
}

/** Issue a signed access token for a user. */
function jwt_issue_access(array $user): string
{
    $now = time();
    return JWT::encode([
        'iss' => (string) env('APP_URL', 'musawo'),
        'sub' => (string) $user['id'],
        'typ' => 'access',
        'pv'  => jwt_password_version($user),
        'jti' => random_token(12),
        'iat' => $now,
        'nbf' => $now,
        'exp' => $now + jwt_ttl(),
    ], jwt_secret(), 'HS256');
}

/** Verify signature and expiry. Throws on any problem (ExpiredException when expired). */
function jwt_decode_access(string $token): object
{
    JWT::$leeway = 5;
    $claims = JWT::decode($token, new Key(jwt_secret(), 'HS256'));
    if (($claims->typ ?? '') !== 'access' || empty($claims->sub) || empty($claims->jti)) {
        throw new UnexpectedValueException('Not an access token.');
    }
    return $claims;
}

/** The token from "Authorization: Bearer <token>", or null. */
function bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $header = $value;
                break;
            }
        }
    }
    if (preg_match('/^Bearer\s+(\S+)$/i', trim((string) $header), $m)) {
        return $m[1];
    }
    return null;
}

/**
 * Authenticate an API request from its Bearer token.
 *
 * $required = true : ends the request with 401 when the token is missing, invalid or expired.
 * $required = false: public endpoints; returns null instead (anonymous).
 * Also applies the global 120 requests/minute limit per token.
 */
function api_authenticate(bool $required = true): ?array
{
    $token = bearer_token();
    if ($token === null) {
        if ($required) {
            json_error('unauthenticated', 'Sign in to continue.', 401);
        }
        return null;
    }

    try {
        $claims = jwt_decode_access($token);
    } catch (ExpiredException $ex) {
        if ($required) {
            json_error('token_expired', 'Your session has expired. Refresh the token.', 401);
        }
        return null;
    } catch (RuntimeException | DomainException | InvalidArgumentException | TypeError $ex) {
        if ($ex instanceof RuntimeException && strpos($ex->getMessage(), 'JWT_SECRET') !== false) {
            throw $ex;
        }
        if ($required) {
            json_error('token_invalid', 'The access token is not valid.', 401);
        }
        return null;
    }

    $user = db_one('SELECT * FROM users WHERE id = ?', [(int) $claims->sub]);
    if ($user === null || !hash_equals(jwt_password_version($user), (string) ($claims->pv ?? ''))) {
        if ($required) {
            json_error('token_invalid', 'The access token is not valid.', 401);
        }
        return null;
    }
    if ($user['status'] === 'suspended') {
        json_error('account_suspended', 'This account has been suspended. Contact your administrator.', 401);
    }

    auth_set_user($user);
    rate_limit_api_token((string) $claims->jti);
    touch_last_seen((int) $user['id']);
    return $user;
}

/**
 * In production, accounts flagged must_change_password may only call the
 * endpoints needed to change it. The API front controller calls this for every
 * other authenticated route.
 */
function api_require_password_fresh(): void
{
    $user = current_user();
    if ($user !== null && must_change_password_enforced($user)) {
        json_error('password_change_required', 'You must change your password before continuing.', 403);
    }
}

// ---------------------------------------------------------------------------
// Refresh tokens (rotating, stored hashed in api_tokens)
// ---------------------------------------------------------------------------

/** Create a refresh token. A new login starts a new family; rotation keeps the family. */
function refresh_token_issue(int $userId, ?string $familyId = null, ?string $deviceLabel = null): string
{
    $token = random_token(48);
    db_run(
        'INSERT INTO api_tokens (user_id, token_hash, family_id, device_label, ip_address, user_agent, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [
            $userId,
            token_hash($token),
            $familyId ?? random_token(16),
            $deviceLabel !== null ? mb_substr($deviceLabel, 0, 100) : null,
            is_cli() ? null : client_ip(),
            user_agent(),
            date('Y-m-d H:i:s', time() + refresh_ttl()),
        ]
    );
    return $token;
}

/** Access + refresh token pair returned by login and refresh. */
function issue_token_pair(array $user, ?string $familyId = null, ?string $deviceLabel = null): array
{
    return [
        'token_type'         => 'Bearer',
        'access_token'       => jwt_issue_access($user),
        'expires_in'         => jwt_ttl(),
        'refresh_token'      => refresh_token_issue((int) $user['id'], $familyId, $deviceLabel),
        'refresh_expires_in' => refresh_ttl(),
    ];
}

/**
 * Exchange a refresh token for a new pair (rotation). Each refresh token works
 * once. Presenting an already-used token means it was copied: the whole family
 * is revoked and the user must sign in again.
 *
 * Returns ['ok' => true, 'user' => row, 'tokens' => pair]
 * or      ['ok' => false, 'error' => 'invalid' | 'reused' | 'expired' | 'account_suspended'].
 */
function refresh_token_rotate(string $token): array
{
    if ($token === '') {
        return ['ok' => false, 'error' => 'invalid'];
    }
    $row = db_one('SELECT * FROM api_tokens WHERE token_hash = ?', [token_hash($token)]);
    if ($row === null) {
        return ['ok' => false, 'error' => 'invalid'];
    }
    $revokeFamily = function () use ($row): void {
        db_run('UPDATE api_tokens SET revoked_at = NOW() WHERE family_id = ? AND revoked_at IS NULL', [$row['family_id']]);
        audit_log('auth.refresh_reuse', 'user', (int) $row['user_id'], ['family' => $row['family_id']], (int) $row['user_id']);
    };
    if ($row['revoked_at'] !== null) {
        $revokeFamily();
        return ['ok' => false, 'error' => 'reused'];
    }
    if (strtotime($row['expires_at']) <= time()) {
        return ['ok' => false, 'error' => 'expired'];
    }
    // Atomic claim: only one request can rotate a given token.
    $claimed = db_exec('UPDATE api_tokens SET revoked_at = NOW(), last_used_at = NOW() WHERE id = ? AND revoked_at IS NULL', [(int) $row['id']]);
    if ($claimed !== 1) {
        $revokeFamily();
        return ['ok' => false, 'error' => 'reused'];
    }
    $user = db_one('SELECT * FROM users WHERE id = ?', [(int) $row['user_id']]);
    if ($user === null || $user['status'] === 'suspended') {
        db_run('UPDATE api_tokens SET revoked_at = NOW() WHERE family_id = ? AND revoked_at IS NULL', [$row['family_id']]);
        return ['ok' => false, 'error' => 'account_suspended'];
    }
    touch_last_seen((int) $user['id']);
    return ['ok' => true, 'user' => $user, 'tokens' => issue_token_pair($user, $row['family_id'], $row['device_label'])];
}

/** Revoke one refresh token and its family (logout on one device). */
function refresh_token_revoke(string $token): void
{
    if ($token === '') {
        return;
    }
    $family = db_value('SELECT family_id FROM api_tokens WHERE token_hash = ?', [token_hash($token)]);
    if ($family !== null) {
        db_run('UPDATE api_tokens SET revoked_at = NOW() WHERE family_id = ? AND revoked_at IS NULL', [$family]);
    }
}

/** Revoke every refresh token of a user (password change, suspension). */
function revoke_all_user_tokens(int $userId): void
{
    db_run('UPDATE api_tokens SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL', [$userId]);
}

/** Housekeeping for cron: remove expired tokens and old login attempts. Returns rows deleted. */
function auth_purge_expired(): int
{
    $deleted = 0;
    $deleted += db_exec('DELETE FROM api_tokens WHERE expires_at < NOW() - INTERVAL 7 DAY OR revoked_at < NOW() - INTERVAL 7 DAY');
    $deleted += db_exec('DELETE FROM password_resets WHERE expires_at < NOW() - INTERVAL 1 DAY');
    $deleted += db_exec('DELETE FROM email_verifications WHERE expires_at < NOW() - INTERVAL 7 DAY AND verified_at IS NULL');
    $deleted += db_exec('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 30 DAY');
    return $deleted;
}
