<?php
/**
 * Musawo REST API v1 - single front file.
 *
 * Every request to /api/v1/... lands here (see public/.htaccess and the Nginx
 * block in docs/DEPLOYMENT.md). The route table below maps METHOD + path to a
 * function in /api_handlers. No framework, no router library.
 *
 * Route: [method, path, handler file, function, access]
 *   access 'public'   no token needed (a valid token is still recognised)
 *   access 'auth'     a valid access token is required
 *   access 'auth*'    as 'auth', and still usable while a password change is pending
 */

define('MUSAWO_API', true);
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$routes = [
    ['POST',   '/auth/register/student',        'auth.php',          'api_register_student',      'public'],
    ['POST',   '/auth/register/doctor',         'auth.php',          'api_register_doctor',       'public'],
    ['POST',   '/auth/login',                   'auth.php',          'api_login',                 'public'],
    ['POST',   '/auth/refresh',                 'auth.php',          'api_refresh',               'public'],
    ['POST',   '/auth/logout',                  'auth.php',          'api_logout',                'public'],
    ['POST',   '/auth/forgot-password',         'auth.php',          'api_forgot_password',       'public'],
    ['POST',   '/auth/reset-password',          'auth.php',          'api_reset_password',        'public'],

    ['GET',    '/me',                           'profile.php',       'api_me_get',                'auth*'],
    ['PUT',    '/me',                           'profile.php',       'api_me_update',             'auth'],
    ['POST',   '/me/change-password',           'profile.php',       'api_me_change_password',    'auth*'],

    ['POST',   '/devices',                      'devices.php',       'api_device_register',       'auth*'],
    ['DELETE', '/devices/{token}',              'devices.php',       'api_device_delete',         'auth*'],
    ['POST',   '/heartbeat',                    'devices.php',       'api_heartbeat',             'auth*'],

    ['GET',    '/facilities',                   'facilities.php',    'api_facilities_list',       'public'],
    ['GET',    '/facilities/approved-list',     'facilities.php',    'api_facilities_approved',   'public'],
    ['GET',    '/facilities/{id}',              'facilities.php',    'api_facility_get',          'public'],
    ['GET',    '/services',                     'facilities.php',    'api_services',              'public'],

    ['GET',    '/triage/categories',            'triage.php',        'api_triage_categories',     'public'],

    ['POST',   '/cases',                        'cases.php',         'api_case_create',           'auth'],
    ['GET',    '/cases/mine',                   'cases.php',         'api_cases_mine',            'auth'],
    ['GET',    '/cases/{id}',                   'cases.php',         'api_case_get',              'auth'],
    ['POST',   '/cases/{id}/cancel',            'cases.php',         'api_case_cancel',           'auth'],
    ['GET',    '/cases/{id}/status',            'cases.php',         'api_case_status',           'auth'],

    ['GET',    '/doctor/availability',          'availability.php',  'api_availability_get',      'auth'],
    ['PUT',    '/doctor/availability',          'availability.php',  'api_availability_set',      'auth'],
    ['GET',    '/doctor/shifts',                'availability.php',  'api_shifts_get',            'auth'],
    ['PUT',    '/doctor/shifts',                'availability.php',  'api_shifts_set',            'auth'],
    ['GET',    '/doctor/cases',                 'doctors.php',       'api_doctor_cases',          'auth'],
    ['POST',   '/doctor/cases/{id}/accept',     'doctors.php',       'api_doctor_accept',         'auth'],
    ['POST',   '/doctor/cases/{id}/decline',    'doctors.php',       'api_doctor_decline',        'auth'],
    ['POST',   '/doctor/cases/{id}/status',     'doctors.php',       'api_doctor_case_status',    'auth'],

    ['GET',    '/notifications',                'notifications.php', 'api_notifications_list',    'auth'],
    ['GET',    '/notifications/unread-count',   'notifications.php', 'api_notifications_unread',  'auth'],
    ['POST',   '/notifications/read-all',       'notifications.php', 'api_notifications_read_all', 'auth'],
    ['POST',   '/notifications/{id}/read',      'notifications.php', 'api_notification_read',     'auth'],
];

cors_headers();

// Path after /api/v1, whether reached through a rewrite or as index.php/...
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$marker = strpos($path, '/api/v1');
$path = $marker !== false ? substr($path, $marker + strlen('/api/v1')) : $path;
if (strpos($path, '/index.php') === 0) {
    $path = substr($path, strlen('/index.php'));
}
$path = '/' . trim($path, '/');
$method = request_method();
if ($method === 'HEAD') {
    $method = 'GET';
}

$match = null;
$params = [];
$pathKnown = false;
foreach ($routes as $route) {
    $regex = '#^' . preg_replace_callback('/\{(\w+)\}/', function (array $m): string {
        return $m[1] === 'id' ? '(?P<id>\d+)' : '(?P<' . $m[1] . '>[^/]+)';
    }, $route[1]) . '$#';
    if (!preg_match($regex, $path, $found)) {
        continue;
    }
    $pathKnown = true;
    if ($route[0] !== $method) {
        continue;
    }
    $match = $route;
    foreach ($found as $key => $value) {
        if (!is_int($key)) {
            $params[$key] = rawurldecode($value);
        }
    }
    break;
}

if ($match === null) {
    if ($pathKnown) {
        json_error('method_not_allowed', 'This endpoint does not support ' . $method . '.', 405);
    }
    json_error('not_found', 'Unknown API endpoint.', 404);
}

[, , $file, $function, $access] = $match;

if ($access === 'public') {
    // Anonymous traffic is limited per IP; a valid token switches to the per-token limit.
    if (api_authenticate(false) === null) {
        enforce_rate_limit('api_ip:' . client_ip(), 120, 60);
    }
} else {
    api_authenticate(true);
    if ($access !== 'auth*') {
        api_require_password_fresh();
    }
}

require MUSAWO_ROOT . '/api_handlers/' . $file;
$function($params);

// Handlers always answer with json_ok() / json_error(), which end the request.
json_error('server_error', 'The endpoint returned no response.', 500);
