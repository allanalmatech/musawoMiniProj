<?php
/**
 * Musawo - CSRF protection for dashboard forms (session based).
 *
 * In a form:      <?= csrf_field() ?>
 * In a handler:   require_csrf();
 * In fetch():     send the token in the X-CSRF-Token header (see csrf_meta()).
 */

/** Current session token (created on first use). */
function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('csrf_token() needs an active session.');
    }
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = random_token(32);
    }
    return $_SESSION['_csrf'];
}

/** Issue a fresh token (called on login and logout). */
function csrf_rotate(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_csrf'] = random_token(32);
    }
}

/** Hidden input for POST forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Meta tag read by dashboard JavaScript for fetch() requests. */
function csrf_meta(): string
{
    return '<meta name="csrf-token" content="' . e(csrf_token()) . '">';
}

/** True when the submitted token matches the session token. */
function csrf_verify(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['_csrf'])) {
        return false;
    }
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals($_SESSION['_csrf'], $sent);
}

/** Stop the request with 419 unless a valid token was sent. Call on every POST. */
function require_csrf(): void
{
    if (csrf_verify()) {
        return;
    }
    app_log('warning', 'CSRF check failed', ['uri' => $_SERVER['REQUEST_URI'] ?? '', 'ip' => client_ip()]);
    $wantsJson = strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
        || !empty($_SERVER['HTTP_X_CSRF_TOKEN']);
    if ($wantsJson) {
        json_error('csrf_failed', 'Your session has expired. Reload the page and try again.', 419);
    }
    abort_page(419, 'Page expired', 'Your form session has expired. Go back, reload the page and try again.');
}
