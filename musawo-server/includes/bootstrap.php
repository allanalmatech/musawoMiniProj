<?php
/**
 * Musawo - application bootstrap.
 *
 * Every entry point requires this file first:
 *   dashboard page : require __DIR__ . '/../../includes/bootstrap.php';
 *   API front file : define('MUSAWO_API', true); before requiring it (no session, JSON errors)
 *   CLI / cron     : just require it
 *   Public page that must not start a session: define('MUSAWO_NO_SESSION', true); first
 *
 * It loads .env, sets the timezone and error handling, loads the core
 * includes and starts the dashboard session.
 */

if (defined('MUSAWO_BOOTSTRAPPED')) {
    return;
}
define('MUSAWO_BOOTSTRAPPED', true);
define('MUSAWO_ROOT', dirname(__DIR__));
define('MUSAWO_START', microtime(true));

require __DIR__ . '/helpers.php';
require __DIR__ . '/response.php';

// ---------------------------------------------------------------------------
// Composer autoloader and .env
// ---------------------------------------------------------------------------
if (!is_file(MUSAWO_ROOT . '/vendor/autoload.php')) {
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'Musawo is not installed yet: the vendor/ folder is missing. Run "composer install" in the project root (or upload vendor/).' . PHP_EOL;
    exit(1);
}
require MUSAWO_ROOT . '/vendor/autoload.php';

Dotenv\Dotenv::createImmutable(MUSAWO_ROOT)->safeLoad();

// ---------------------------------------------------------------------------
// Timezone, encoding, error handling
// ---------------------------------------------------------------------------
$musawoTimezone = (string) env('TIMEZONE', 'Africa/Kampala');
if (!in_array($musawoTimezone, timezone_identifiers_list(), true)) {
    $musawoTimezone = 'Africa/Kampala';
}
date_default_timezone_set($musawoTimezone);
unset($musawoTimezone);
mb_internal_encoding('UTF-8');

error_reporting(E_ALL);
// Never print errors in production, and never into JSON responses.
ini_set('display_errors', (!is_production() && !is_api_request()) ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', storage_path('logs/php-' . date('Y-m-d') . '.log'));

/** Last-resort handler: log the details, show a generic message. */
function musawo_handle_exception(Throwable $ex): void
{
    app_log('error', 'Uncaught ' . get_class($ex) . ': ' . $ex->getMessage(), [
        'file'  => $ex->getFile() . ':' . $ex->getLine(),
        'uri'   => $_SERVER['REQUEST_URI'] ?? (is_cli() ? implode(' ', $_SERVER['argv'] ?? []) : ''),
        'trace' => array_slice(explode("\n", $ex->getTraceAsString()), 0, 8),
    ]);
    $detail = is_production() ? '' : get_class($ex) . ': ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')';
    if (is_cli()) {
        fwrite(STDERR, 'Error: ' . $ex->getMessage() . PHP_EOL);
        exit(1);
    }
    if (is_api_request()) {
        json_error('server_error', $detail !== '' ? $detail : 'Something went wrong on the server. Please try again.', 500);
    }
    abort_page(500, 'Something went wrong', $detail !== '' ? $detail : 'The error has been logged. Please try again.');
}
set_exception_handler('musawo_handle_exception');

register_shutdown_function(function (): void {
    $error = error_get_last();
    if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }
    app_log('error', 'Fatal: ' . $error['message'], ['file' => $error['file'] . ':' . $error['line']]);
    if (is_cli() || headers_sent()) {
        return;
    }
    http_response_code(500);
    if (is_api_request()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'data' => null, 'error' => ['code' => 'server_error', 'message' => 'Something went wrong on the server. Please try again.']]);
    } else {
        echo 'Something went wrong. The error has been logged.';
    }
});

// ---------------------------------------------------------------------------
// Core includes
// ---------------------------------------------------------------------------
require __DIR__ . '/db.php';
require __DIR__ . '/validation.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/rate_limit.php';
require __DIR__ . '/audit.php';
require __DIR__ . '/rbac.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/upload.php';
require __DIR__ . '/geo.php';

// Domain logic
require __DIR__ . '/fcm.php';
require __DIR__ . '/sms.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notify.php';
require __DIR__ . '/availability.php';
require __DIR__ . '/triage.php';
require __DIR__ . '/ai_triage.php';
require __DIR__ . '/routing.php';
require __DIR__ . '/accounts.php';
require __DIR__ . '/dashboard.php';

// ---------------------------------------------------------------------------
// Configuration sanity checks
// ---------------------------------------------------------------------------
if (is_production()) {
    if (strlen((string) env('APP_KEY', '')) < 32) {
        throw new RuntimeException('APP_KEY must be set to at least 32 random characters in .env');
    }
    if (strlen((string) env('JWT_SECRET', '')) < 32) {
        throw new RuntimeException('JWT_SECRET must be set to at least 32 random characters in .env');
    }
}

// ---------------------------------------------------------------------------
// Web requests: headers, maintenance mode, session
// ---------------------------------------------------------------------------
if (!is_cli()) {
    header_remove('X-Powered-By');

    if (is_api_request()) {
        if (setting('maintenance_mode')) {
            json_error('maintenance', 'Musawo is being updated. If this is an emergency, call the emergency number now.', 503);
        }
    } elseif (!defined('MUSAWO_NO_SESSION')) {
        session_boot();
    }
}
