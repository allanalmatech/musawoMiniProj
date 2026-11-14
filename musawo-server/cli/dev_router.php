<?php
/**
 * Router for PHP's built-in web server (DEVELOPMENT ONLY). It does what
 * public/.htaccess or the Nginx block does in production:
 *
 *   php -S 127.0.0.1:8000 -t public cli/dev_router.php
 *
 * Use PHP_CLI_SERVER_WORKERS=4 so the SSE stream does not block other requests.
 */
$public = dirname(__DIR__) . '/public';
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

if (preg_match('#(^|/)\.#', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
if (strpos($path, '/api/v1') === 0) {
    $_SERVER['SCRIPT_NAME'] = '/api/v1/index.php';
    require $public . '/api/v1/index.php';
    return true;
}
if ($path !== '/' && is_file($public . $path)) {
    return false; // let the built-in server serve the file / run the PHP page
}
$dirIndex = rtrim($public . $path, '/') . '/index.php';
if (is_file($dirIndex)) {
    $_SERVER['SCRIPT_NAME'] = rtrim($path, '/') . '/index.php';
    chdir(dirname($dirIndex));
    require $dirIndex;
    return true;
}
http_response_code(404);
echo 'Not found';
return true;
