<?php
/**
 * Musawo cron - case escalation. Run EVERY MINUTE.
 *
 *   * * * * * php /path/to/musawo-server/cli/cron_escalation.php >> /path/to/musawo-server/storage/logs/cron.log 2>&1
 *
 * Moves pending cases whose round timed out to the next facility and raises
 * the unassigned alert when no facility is left. The student app's status
 * poll runs the same check, so escalation continues even if cron is late.
 * The job loops for about 55 seconds and checks every 5 seconds, so a
 * 60-second timeout is honoured within seconds rather than within a minute.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
cli_only();
$lock = cli_lock('cron_escalation');

$moved = 0;
$until = MUSAWO_START + (cli_option('once') ? 0 : 55);
do {
    $moved += routing_tick();
    if (microtime(true) + 5 >= $until) {
        break;
    }
    sleep(5);
} while (true);
if ($moved > 0) {
    cli_out('cron_escalation: ' . $moved . ' case(s) moved.');
}
