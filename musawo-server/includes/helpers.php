<?php
/**
 * Musawo - general helper functions.
 *
 * Loaded first by bootstrap.php. Nothing in this file runs code at load time.
 */

// ---------------------------------------------------------------------------
// Environment and paths
// ---------------------------------------------------------------------------

/**
 * Read a value from .env / the process environment.
 * "true"/"false" become booleans. Empty or missing values return $default.
 */
function env(string $key, $default = null)
{
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }
    if (!is_string($value)) {
        return $value;
    }
    $lower = strtolower(trim($value));
    if ($lower === 'true') {
        return true;
    }
    if ($lower === 'false') {
        return false;
    }
    if ($lower === 'null') {
        return $default;
    }
    return trim($value);
}

function app_env(): string
{
    return (string) env('APP_ENV', 'production');
}

function is_production(): bool
{
    return app_env() === 'production';
}

function is_cli(): bool
{
    return PHP_SAPI === 'cli';
}

function is_api_request(): bool
{
    return defined('MUSAWO_API');
}

/** Absolute path inside the project root. */
function root_path(string $sub = ''): string
{
    return MUSAWO_ROOT . ($sub !== '' ? '/' . ltrim($sub, '/') : '');
}

/** Absolute path inside storage/ (outside the web root). */
function storage_path(string $sub = ''): string
{
    return root_path('storage' . ($sub !== '' ? '/' . ltrim($sub, '/') : ''));
}

// ---------------------------------------------------------------------------
// Output escaping and formatting
// ---------------------------------------------------------------------------

/** HTML-escape a value. Use for EVERY dynamic value printed in a view. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function fmt_dt(?string $datetime, string $format = 'd M Y, H:i'): string
{
    if ($datetime === null || $datetime === '') {
        return '-';
    }
    $ts = strtotime($datetime);
    return $ts === false ? '-' : date($format, $ts);
}

/** "3 min ago", "2 h ago", "5 d ago". */
function time_ago(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '-';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '-';
    }
    $diff = max(0, time() - $ts);
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' h ago';
    }
    return floor($diff / 86400) . ' d ago';
}

/** 95 -> "1 min 35 s". */
function human_duration(?int $seconds): string
{
    if ($seconds === null) {
        return '-';
    }
    $seconds = max(0, $seconds);
    if ($seconds < 60) {
        return $seconds . ' s';
    }
    if ($seconds < 3600) {
        return floor($seconds / 60) . ' min ' . ($seconds % 60) . ' s';
    }
    return floor($seconds / 3600) . ' h ' . floor(($seconds % 3600) / 60) . ' min';
}

function str_limit(?string $text, int $limit = 80): string
{
    $text = (string) $text;
    return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit - 1) . '…' : $text;
}

/** "mental_health" -> "Mental health". */
function humanize(?string $key): string
{
    return ucfirst(str_replace('_', ' ', (string) $key));
}

// ---------------------------------------------------------------------------
// Logging
// ---------------------------------------------------------------------------

/** Append a line to storage/logs/app-YYYY-MM-DD.log. Never throws. */
function app_log(string $level, string $message, array $context = []): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . strtoupper($level) . ' ' . $message;
    if ($context) {
        $line .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
    $file = storage_path('logs/app-' . date('Y-m-d') . '.log');
    if (@file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
        error_log('[musawo] ' . $line);
    }
}

// ---------------------------------------------------------------------------
// Settings (settings table -> .env -> built-in default)
// ---------------------------------------------------------------------------

/**
 * Built-in defaults: key => [default, type, description].
 * These are also the settings the Super Admin can edit in Dashboard > Settings.
 */
function setting_defaults(): array
{
    return [
        'escalation_timeout_seconds'          => [90, 'int', 'Seconds to wait for a doctor to accept before escalating (non-critical cases)'],
        'critical_escalation_timeout_seconds' => [60, 'int', 'Seconds to wait before escalating a critical case'],
        'max_escalation_rounds'               => [4, 'int', 'Facilities to try before raising an unassigned alert'],
        'availability_timeout_hours'          => [4, 'int', 'Hours without a heartbeat before available/on_call becomes unknown'],
        'critical_hospital_preference_km'     => [3, 'int', 'For critical cases, prefer a hospital over a nearer clinic within this distance'],
        'search_radius_km'                    => [50, 'int', 'Maximum distance when looking for candidate facilities'],
        'sms_fallback_delay_seconds'          => [30, 'int', 'Send an SMS if a doctor has not opened a new-case alert within this time'],
        'campus_emergency_number'             => ['', 'string', 'MUST campus emergency line shown to students'],
        'national_emergency_number'           => ['', 'string', 'National emergency number shown alongside the campus number'],
        'musawo_sms_number'                   => ['', 'string', 'Number or shortcode that receives offline SMS reports'],
        'sms_enabled'                         => [false, 'bool', 'Master switch for SMS sending'],
        'ai_triage_enabled'                   => [false, 'bool', 'Ask the AI endpoint for a suggestion (rule-based triage stays authoritative)'],
        'maintenance_mode'                    => [false, 'bool', 'When on, only administrators can use the dashboard and the API returns 503'],
        'data_retention_days'                 => [365, 'int', 'Closed cases older than this have their description and answers anonymised'],
        'privacy_notice_version'              => ['1.0', 'string', 'Version of the privacy notice students consent to at registration'],
        'triage_critical_min_score'           => [80, 'int', 'Score at or above which a case is critical'],
        'triage_urgent_min_score'             => [50, 'int', 'Score at or above which a case is urgent'],
        'triage_moderate_min_score'           => [25, 'int', 'Score at or above which a case is moderate (below is low)'],
    ];
}

function setting_cast($value, string $type)
{
    if ($value === null) {
        return null;
    }
    switch ($type) {
        case 'int':
            return (int) $value;
        case 'bool':
            return is_bool($value) ? $value : in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
        case 'json':
            if (is_array($value)) {
                return $value;
            }
            $decoded = json_decode((string) $value, true);
            return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        default:
            return (string) $value;
    }
}

/** All rows of the settings table, cast by value_type. Cached per request. */
function settings_all(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        try {
            foreach (db_all('SELECT setting_key, setting_value, value_type FROM settings') as $row) {
                $cache[$row['setting_key']] = setting_cast($row['setting_value'], $row['value_type']);
            }
        } catch (Throwable $ex) {
            app_log('error', 'Could not load settings: ' . $ex->getMessage());
        }
    }
    return $cache;
}

/**
 * Effective value of a setting.
 * Order: row in `settings` -> .env variable (UPPER_CASE key) -> built-in default -> $default.
 */
function setting(string $key, $default = null)
{
    $all = settings_all();
    if (array_key_exists($key, $all) && $all[$key] !== null) {
        return $all[$key];
    }
    $defaults = setting_defaults();
    $type = $defaults[$key][1] ?? 'string';
    $fromEnv = env(strtoupper($key));
    if ($fromEnv !== null) {
        return setting_cast($fromEnv, $type);
    }
    if (isset($defaults[$key])) {
        return $defaults[$key][0];
    }
    return $default;
}

/** Create or update a setting and refresh the cache. */
function setting_set(string $key, $value, ?int $userId = null): void
{
    $defaults = setting_defaults();
    $type = $defaults[$key][1] ?? (is_bool($value) ? 'bool' : (is_int($value) ? 'int' : (is_array($value) ? 'json' : 'string')));
    $description = $defaults[$key][2] ?? null;
    if ($type === 'bool') {
        $stored = setting_cast($value, 'bool') ? '1' : '0';
    } elseif ($type === 'json') {
        $stored = json_encode($value);
    } else {
        $stored = (string) $value;
    }
    db_run(
        'INSERT INTO settings (setting_key, setting_value, value_type, description, updated_by)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), value_type = VALUES(value_type), updated_by = VALUES(updated_by)',
        [$key, $stored, $type, $description, $userId]
    );
    settings_all(true);
}

// ---------------------------------------------------------------------------
// HTTP helpers
// ---------------------------------------------------------------------------

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    return env('TRUST_PROXY', false) && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Client IP. X-Forwarded-For is honoured only when TRUST_PROXY=true. */
function client_ip(): string
{
    if (env('TRUST_PROXY', false) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $first = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return $ip !== '' ? $ip : (is_cli() ? 'cli' : '0.0.0.0');
}

function user_agent(): ?string
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return $ua === '' ? null : mb_substr($ua, 0, 255);
}

function request_method(): string
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

function is_post(): bool
{
    return request_method() === 'POST';
}

/** Path prefix when the app is installed in a sub-folder (taken from APP_URL). */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $path = parse_url((string) env('APP_URL', ''), PHP_URL_PATH);
        $base = rtrim((string) $path, '/');
    }
    return $base;
}

/** Site-relative URL for links and redirects: url('/dashboard/login.php'). */
function url(string $path = '/', array $query = []): string
{
    $url = base_path() . '/' . ltrim($path, '/');
    if ($query) {
        $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($query);
    }
    return $url;
}

/** Absolute URL for emails: full_url('/dashboard/reset-password.php', ['token' => ...]). */
function full_url(string $path = '/', array $query = []): string
{
    $root = rtrim((string) env('APP_URL', ''), '/');
    $url = $root . '/' . ltrim($path, '/');
    if ($query) {
        $url .= '?' . http_build_query($query);
    }
    return $url;
}

function redirect(string $path, array $query = []): void
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path, $query);
    header('Location: ' . $target, true, 302);
    exit;
}

/** Store a one-time message shown on the next dashboard page. */
function flash(string $type, string $message): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }
}

/** Return and clear the pending flash messages. */
function flash_pull(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return [];
    }
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $messages;
}

/**
 * Stop with an error. JSON for the API, a small standalone HTML page otherwise.
 */
function abort_page(int $status, string $title, string $message = ''): void
{
    if (is_api_request()) {
        json_error($status === 404 ? 'not_found' : ($status === 403 ? 'forbidden' : 'error'), $message !== '' ? $message : $title, $status);
    }
    if (is_cli()) {
        fwrite(STDERR, $title . ($message !== '' ? ': ' . $message : '') . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
    }
    $home = e(url('/dashboard/index.php'));
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . ' - Musawo</title>'
        . '<style>body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f4f8f7;color:#1f2d2b;'
        . 'display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:1rem}'
        . '.box{background:#fff;border-radius:12px;padding:2rem;max-width:460px;width:100%;box-shadow:0 2px 12px rgba(0,0,0,.08);text-align:center}'
        . '.code{font-size:3rem;font-weight:700;color:#0f766e;margin:0}h1{font-size:1.25rem;margin:.5rem 0}'
        . 'a{color:#0f766e;font-weight:600}</style></head><body><div class="box">'
        . '<p class="code">' . (int) $status . '</p><h1>' . e($title) . '</h1>'
        . ($message !== '' ? '<p>' . e($message) . '</p>' : '')
        . '<p><a href="' . $home . '">Back to Musawo</a></p></div></body></html>';
    exit;
}

// ---------------------------------------------------------------------------
// Tokens, phones, references
// ---------------------------------------------------------------------------

/** Cryptographically random hex token (default 64 hex characters). */
function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

/**
 * Keyed SHA-256 of a secret token (refresh, reset, verification and device tokens).
 * Only this hash is stored. Changing APP_KEY invalidates all outstanding tokens.
 */
function token_hash(string $token): string
{
    return hash_hmac('sha256', $token, (string) env('APP_KEY', ''));
}

/**
 * Normalise a phone number to E.164. Ugandan local formats are accepted:
 * 0772123456, 772123456, 256772123456 and +256772123456 all become +256772123456.
 * Returns null when the number is not valid.
 */
function normalize_phone(?string $raw): ?string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    $hasPlus = $raw[0] === '+';
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '' || $digits === null) {
        return null;
    }
    if ($hasPlus) {
        $candidate = '+' . $digits;
    } elseif (strlen($digits) === 10 && $digits[0] === '0') {
        $candidate = '+256' . substr($digits, 1);
    } elseif (strlen($digits) === 12 && strpos($digits, '256') === 0) {
        $candidate = '+' . $digits;
    } elseif (strlen($digits) === 9 && in_array($digits[0], ['7', '3', '4', '2'], true)) {
        $candidate = '+256' . $digits;
    } else {
        return null;
    }
    if (!preg_match('/^\+[1-9]\d{7,14}$/', $candidate)) {
        return null;
    }
    if (strpos($candidate, '+256') === 0 && strlen($candidate) !== 13) {
        return null;
    }
    return $candidate;
}

/**
 * Next human-readable case reference, e.g. MSW-20261111-0042.
 * Atomic per day through case_ref_counters, safe under concurrent requests.
 */
function generate_case_ref(): string
{
    db_run(
        'INSERT INTO case_ref_counters (ref_date, last_seq) VALUES (CURDATE(), LAST_INSERT_ID(1))
         ON DUPLICATE KEY UPDATE last_seq = LAST_INSERT_ID(last_seq + 1)'
    );
    $seq = (int) db_value('SELECT LAST_INSERT_ID()');
    return sprintf('MSW-%s-%04d', date('Ymd'), $seq);
}

// ---------------------------------------------------------------------------
// Pagination
// ---------------------------------------------------------------------------

/** Read ?page=&per_page= safely. Returns [page, per_page, offset]. */
function page_params(int $defaultPerPage = 20, int $maxPerPage = 100): array
{
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = (int) ($_GET['per_page'] ?? $defaultPerPage);
    $perPage = max(1, min($maxPerPage, $perPage));
    return [$page, $perPage, ($page - 1) * $perPage];
}

/** Pagination block used by API list endpoints and dashboard tables. */
function pagination_meta(int $total, int $page, int $perPage): array
{
    return [
        'page'        => $page,
        'per_page'    => $perPage,
        'total'       => $total,
        'total_pages' => (int) max(1, ceil($total / max(1, $perPage))),
    ];
}

// ---------------------------------------------------------------------------
// Outbound HTTP (FCM, Africa's Talking, AI endpoint)
// ---------------------------------------------------------------------------

/**
 * Small cURL wrapper. Never throws.
 *
 * $body: string (sent as is) or array (form-encoded). $headers: ['Name: value', ...].
 * Returns ['status' => int (0 on network failure), 'body' => string, 'error' => ?string, 'ms' => int].
 */
function http_request(string $method, string $url, array $headers = [], $body = null, int $timeoutSeconds = 10): array
{
    $started = microtime(true);
    $ch = curl_init();
    $options = [
        CURLOPT_URL            => $url,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => $timeoutSeconds,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeoutSeconds),
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERAGENT      => 'Musawo/1.0',
    ];
    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = is_array($body) ? http_build_query($body) : (string) $body;
    }
    curl_setopt_array($ch, $options);
    $response = curl_exec($ch);
    $error = $response === false ? curl_error($ch) : null;
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [
        'status' => $response === false ? 0 : $status,
        'body'   => $response === false ? '' : (string) $response,
        'error'  => $error,
        'ms'     => (int) round((microtime(true) - $started) * 1000),
    ];
}

/** Emergency numbers shown to students (campus line first). Empty values are left out. */
function emergency_numbers(): array
{
    $numbers = [];
    $campus = trim((string) setting('campus_emergency_number', ''));
    if ($campus !== '') {
        $numbers[] = ['label' => 'Campus emergency line', 'number' => $campus];
    }
    $national = trim((string) setting('national_emergency_number', ''));
    if ($national !== '') {
        $numbers[] = ['label' => 'National emergency number', 'number' => $national];
    }
    return $numbers;
}

// ---------------------------------------------------------------------------
// Command line and cron helpers
// ---------------------------------------------------------------------------

/** Stop unless the script runs from the command line (cron scripts must never be reachable over HTTP). */
function cli_only(): void
{
    if (!is_cli()) {
        http_response_code(403);
        exit('This script runs from the command line only.');
    }
}

/**
 * Take an exclusive lock so two runs of the same cron job never overlap.
 * Exits quietly when another run still holds the lock. Keep the returned handle alive.
 */
function cli_lock(string $name)
{
    $handle = fopen(storage_path('cache/' . preg_replace('/[^a-z0-9_]/i', '_', $name) . '.lock'), 'c');
    if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
        fwrite(STDOUT, '[' . now() . '] ' . $name . ': previous run still active, skipping.' . PHP_EOL);
        exit(0);
    }
    return $handle;
}

function cli_out(string $message): void
{
    fwrite(STDOUT, '[' . now() . '] ' . $message . PHP_EOL);
}

/** Value of --name=value (or true for a bare --name) from the command line. */
function cli_option(string $name, $default = null)
{
    foreach (array_slice($_SERVER['argv'] ?? [], 1) as $arg) {
        if ($arg === '--' . $name) {
            return true;
        }
        if (strpos($arg, '--' . $name . '=') === 0) {
            return substr($arg, strlen($name) + 3);
        }
    }
    return $default;
}

/**
 * Split a .sql file into statements. Works for the Musawo SQL files, which
 * contain no procedures, no DELIMITER blocks and no semicolons inside strings.
 */
function sql_split_statements(string $sql): array
{
    $lines = [];
    foreach (preg_split('/\R/', $sql) as $line) {
        if (preg_match('/^\s*(--|#)/', $line) || trim($line) === '') {
            continue;
        }
        $lines[] = $line;
    }
    $statements = [];
    foreach (preg_split('/;\s*(\n|$)/', implode("\n", $lines)) as $statement) {
        if (trim($statement) !== '') {
            $statements[] = trim($statement);
        }
    }
    return $statements;
}

/**
 * Data retention (Data Protection and Privacy Act, 2019: keep personal data no
 * longer than necessary). For cases finished more than `data_retention_days`
 * ago: the description, clinical notes, AI suggestion and yes/no answers are
 * erased and the location is coarsened to about 1 km. Statistics (category,
 * severity, timings) are kept. Old notifications are deleted.
 * Returns the number of cases anonymised.
 */
function data_retention_apply(): int
{
    $days = max(30, (int) setting('data_retention_days', 365));
    $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
    $ids = db_column(
        'SELECT id FROM emergency_cases
         WHERE status IN (\'closed\', \'cancelled\') AND COALESCE(closed_at, cancelled_at, created_at) < ?
           AND (description IS NOT NULL OR closing_notes IS NOT NULL OR ai_suggestion IS NOT NULL OR location_source <> \'manual\' OR location_accuracy_m IS NOT NULL)
         LIMIT 500',
        [$cutoff]
    );
    foreach ($ids as $id) {
        db_transaction(function () use ($id) {
            db_run(
                'UPDATE emergency_cases SET description = NULL, closing_notes = NULL, ai_suggestion = NULL, cancel_reason = NULL,
                        lat = ROUND(lat, 2), lng = ROUND(lng, 2), location_source = \'manual\', location_accuracy_m = NULL
                 WHERE id = ?',
                [(int) $id]
            );
            db_run('DELETE FROM case_answers WHERE case_id = ?', [(int) $id]);
            db_run('UPDATE case_events SET note = NULL WHERE case_id = ?', [(int) $id]);
        });
    }
    db_run('DELETE FROM notifications WHERE created_at < ?', [$cutoff]);
    return count($ids);
}

// ---------------------------------------------------------------------------
// Dashboard view helpers
// ---------------------------------------------------------------------------

/** Per-request nonce for inline <script> tags (Content-Security-Policy). */
function csp_nonce(): string
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

/** Security headers for dashboard pages. Sent from PHP so they also apply under Nginx. */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    $cdn = 'https://cdn.jsdelivr.net';
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "' $cdn; "
        . "style-src 'self' 'unsafe-inline' $cdn; img-src 'self' data: https://*.tile.openstreetmap.org $cdn; "
        . "font-src 'self' $cdn; connect-src 'self'; frame-src 'self'; object-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');
    header('Cache-Control: no-store, private');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function badge(string $text, string $class): string
{
    return '<span class="badge ' . e($class) . '">' . e($text) . '</span>';
}

function severity_badge(?string $severity): string
{
    $map = ['critical' => 'text-bg-danger', 'urgent' => 'text-bg-warning', 'moderate' => 'text-bg-info', 'low' => 'text-bg-secondary'];
    return badge(humanize($severity), $map[$severity] ?? 'text-bg-light');
}

function case_status_badge(?string $status): string
{
    $map = [
        'pending' => 'text-bg-warning', 'assigned' => 'text-bg-primary', 'en_route' => 'text-bg-primary', 'patient_arrived' => 'text-bg-primary',
        'in_treatment' => 'text-bg-info', 'closed' => 'text-bg-success', 'cancelled' => 'text-bg-secondary', 'unassigned_alert' => 'text-bg-danger',
    ];
    return badge(humanize($status), $map[$status] ?? 'text-bg-light');
}

function availability_badge(?string $status): string
{
    $map = ['available' => 'text-bg-success', 'on_call' => 'text-bg-info', 'busy' => 'text-bg-warning', 'off_duty' => 'text-bg-secondary', 'unknown' => 'text-bg-dark'];
    return badge(humanize($status), $map[$status] ?? 'text-bg-light');
}

function state_badge(?string $status): string
{
    $map = [
        'approved' => 'text-bg-success', 'verified' => 'text-bg-success', 'active' => 'text-bg-success',
        'pending' => 'text-bg-warning', 'pending_verification' => 'text-bg-warning',
        'rejected' => 'text-bg-danger', 'suspended' => 'text-bg-dark',
    ];
    return badge(humanize($status), $map[$status] ?? 'text-bg-light');
}

/** Bootstrap pagination for a list page. Keeps the current query string. */
function pagination_links(array $meta): string
{
    if ($meta['total_pages'] <= 1) {
        return '';
    }
    $query = $_GET;
    $html = '<nav aria-label="Pages"><ul class="pagination pagination-sm flex-wrap mb-0">';
    for ($p = 1; $p <= $meta['total_pages']; $p++) {
        if ($meta['total_pages'] > 12 && $p > 2 && $p < $meta['total_pages'] - 1 && abs($p - $meta['page']) > 2) {
            if ($p === 3 || $p === $meta['total_pages'] - 2) {
                $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
            }
            continue;
        }
        $query['page'] = $p;
        $html .= '<li class="page-item' . ($p === $meta['page'] ? ' active' : '') . '"><a class="page-link" href="?' . e(http_build_query($query)) . '">' . $p . '</a></li>';
    }
    return $html . '</ul></nav>';
}

/** Value to re-display in a form field after a failed submit. */
function old(array $source, string $key, $default = ''): string
{
    $value = $source[$key] ?? $default;
    return is_scalar($value) ? (string) $value : '';
}

/** Validation message under a form field. */
function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
}

function weekday_names(): array
{
    return [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
}
