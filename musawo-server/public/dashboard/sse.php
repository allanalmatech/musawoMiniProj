<?php
/**
 * Server-Sent Events stream for the live case board and live map.
 *
 * Sends "version" events whenever anything on the user's board changes; the
 * browser then reloads the board from cases/feed.php. The connection is kept
 * open for about 25 seconds and then closed, and the browser reconnects at
 * once (the "retry" field). This keeps PHP workers free on shared hosting.
 * If the stream cannot be used, assets/js/board.js falls back to polling every 5 seconds.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_any_permission(['case.view_all', 'case.view_facility', 'case.view_assigned']);
session_write_close(); // do not block the user's other requests

@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', 'off');
@ini_set('implicit_flush', '1');
while (ob_get_level() > 0) {
    ob_end_flush();
}
ignore_user_abort(false);
set_time_limit(40);

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store');
header('X-Accel-Buffering: no'); // Nginx: do not buffer this response
header('Connection: keep-alive');

$send = function (string $event, array $data, ?string $id = null): void {
    if ($id !== null) {
        echo 'id: ' . $id . "\n";
    }
    echo 'event: ' . $event . "\n" . 'data: ' . json_encode($data) . "\n\n";
    @flush();
};

echo "retry: 2000\n";
echo ':' . str_repeat(' ', 2048) . "\n\n"; // padding defeats proxy buffering on some hosts
$last = (string) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? ($_GET['last'] ?? ''));
$started = time();
$lastPing = time();
while (time() - $started < 25) {
    if (connection_aborted()) {
        exit;
    }
    $version = board_version();
    if ($version !== $last) {
        $send('version', ['version' => $version, 'server_time' => date('c')], $version);
        $last = $version;
    } elseif (time() - $lastPing >= 10) {
        echo ": ping\n\n";
        @flush();
        $lastPing = time();
    }
    sleep(2);
}
