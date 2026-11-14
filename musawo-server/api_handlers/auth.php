<?php
/**
 * API handlers: registration, login, token refresh, logout, password reset.
 */

/** Tokens + user object returned after a successful sign-in or sign-up. */
function api_session_payload(array $user, ?string $deviceLabel = null): array
{
    return ['tokens' => issue_token_pair($user, null, $deviceLabel), 'user' => auth_user_payload($user)];
}

/** POST /auth/register/student */
function api_register_student(array $params): void
{
    enforce_rate_limit('register:' . client_ip(), 10, 3600, 'Too many accounts were created from this network. Try again later.');
    [$clean, $errors] = validate(request_data(), student_registration_rules());
    if ($errors) {
        json_validation_error($errors);
    }
    $result = register_student($clean);
    if (!$result['ok']) {
        json_validation_error($result['errors']);
    }
    $user = db_one('SELECT * FROM users WHERE id = ?', [$result['user_id']]);
    json_ok(api_session_payload($user, (string) (request_data()['device_label'] ?? '')), 201);
}

/** POST /auth/register/doctor (multipart/form-data, optional file field "licence_document") */
function api_register_doctor(array $params): void
{
    enforce_rate_limit('register:' . client_ip(), 10, 3600, 'Too many accounts were created from this network. Try again later.');
    [$clean, $errors] = validate(request_data(), doctor_registration_rules());
    if ($errors) {
        json_validation_error($errors);
    }
    $result = register_doctor($clean, $_FILES['licence_document'] ?? null);
    if (!$result['ok']) {
        json_validation_error($result['errors']);
    }
    $user = db_one('SELECT * FROM users WHERE id = ?', [$result['user_id']]);
    json_ok(api_session_payload($user, (string) (request_data()['device_label'] ?? '')), 201);
}

/** POST /auth/login */
function api_login(array $params): void
{
    $data = request_data();
    [$clean, $errors] = validate($data, ['email' => 'required|email', 'password' => 'required|string|max:128', 'device_label' => 'string|max:100']);
    if ($errors) {
        json_validation_error($errors);
    }
    $result = attempt_login($clean['email'], $clean['password'], 'api');
    if (!$result['ok']) {
        if ($result['error'] === 'rate_limited') {
            header('Retry-After: ' . (int) $result['retry_after']);
            json_error('rate_limited', $result['message'], 429);
        }
        json_error($result['error'], $result['message'], 401);
    }
    json_ok(api_session_payload($result['user'], $clean['device_label']));
}

/** POST /auth/refresh */
function api_refresh(array $params): void
{
    $token = (string) (request_data()['refresh_token'] ?? '');
    $result = refresh_token_rotate($token);
    if (!$result['ok']) {
        $messages = [
            'invalid'           => 'The refresh token is not valid. Sign in again.',
            'reused'            => 'This session was ended for your security. Sign in again.',
            'expired'           => 'Your session has expired. Sign in again.',
            'account_suspended' => 'This account has been suspended. Contact your administrator.',
        ];
        json_error('refresh_' . $result['error'], $messages[$result['error']], 401);
    }
    json_ok(['tokens' => $result['tokens'], 'user' => auth_user_payload($result['user'])]);
}

/** POST /auth/logout (ends this device's session; also unregisters its push token when given) */
function api_logout(array $params): void
{
    $data = request_data();
    refresh_token_revoke((string) ($data['refresh_token'] ?? ''));
    $userId = current_user_id();
    if ($userId !== null) {
        if (!empty($data['fcm_token']) && is_string($data['fcm_token'])) {
            db_run('DELETE FROM device_tokens WHERE token_hash = ? AND user_id = ?', [token_hash($data['fcm_token']), $userId]);
        }
        audit_log('auth.logout', 'user', $userId, ['channel' => 'api'], $userId);
    }
    json_ok(['message' => 'Signed out.']);
}

/** POST /auth/forgot-password (always answers the same, whether or not the email exists) */
function api_forgot_password(array $params): void
{
    [$clean, $errors] = validate(request_data(), ['email' => 'required|email']);
    if ($errors) {
        json_validation_error($errors);
    }
    enforce_rate_limit('forgot:' . sha1(client_ip() . '|' . $clean['email']), 3, 900);
    $user = db_one('SELECT * FROM users WHERE email = ? AND status <> \'suspended\'', [$clean['email']]);
    if ($user !== null) {
        mail_password_reset($user, create_password_reset((int) $user['id']));
        audit_log('auth.password_reset_requested', 'user', (int) $user['id'], ['channel' => 'api'], (int) $user['id']);
    }
    json_ok(['message' => 'If that email address is registered, a reset link has been sent to it.']);
}

/** POST /auth/reset-password */
function api_reset_password(array $params): void
{
    [$clean, $errors] = validate(request_data(), ['token' => 'required|string|max:200', 'password' => 'required|password']);
    if ($errors) {
        json_validation_error($errors);
    }
    enforce_rate_limit('reset:' . client_ip(), 10, 900);
    if (!consume_password_reset($clean['token'], $clean['password'])) {
        json_error('invalid_token', 'This reset link is invalid or has expired. Request a new one.', 400);
    }
    json_ok(['message' => 'Your password has been changed. You can sign in now.']);
}
