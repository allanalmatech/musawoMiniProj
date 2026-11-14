<?php
/**
 * Musawo cron - notification delivery. Run EVERY MINUTE.
 *
 *   * * * * * php /path/to/musawo-server/cli/cron_notifications.php >> /path/to/musawo-server/storage/logs/cron.log 2>&1
 *
 * 1. Sends the SMS fallback for new-case alerts a clinician has not opened
 *    within 30 seconds (checked every 5 seconds for about 55 seconds).
 * 2. Retries failed push / SMS / email deliveries, up to 3 retries each,
 *    waiting 1, 5 and 15 minutes.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
cli_only();
$lock = cli_lock('cron_notifications');

$sms = 0;
$retried = 0;
$until = MUSAWO_START + (cli_option('once') ? 0 : 55);
do {
    $sms += notify_sms_fallback_due();
    $retried += notify_retry_failed();
    if (microtime(true) + 5 >= $until) {
        break;
    }
    sleep(5);
} while (true);
if ($sms > 0 || $retried > 0) {
    cli_out('cron_notifications: ' . $sms . ' fallback SMS sent, ' . $retried . ' delivery retry(ies).');
}
