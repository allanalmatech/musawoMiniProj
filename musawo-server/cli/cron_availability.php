<?php
/**
 * Musawo cron - availability. Run EVERY 5 MINUTES.
 *
 *   (crontab line is shown below this comment block)
 *
 * 1. Applies weekly shift boundaries (available at shift start, off duty at shift end).
 * 2. Sets clinicians who are available / on call but silent for
 *    AVAILABILITY_TIMEOUT_HOURS to "unknown" and pushes a confirmation request.
 * 3. Once a day: housekeeping (expired tokens, old login attempts, rate-limit
 *    buckets) and the data-retention clean-up.
 */
// crontab:  */5 * * * * php /path/to/musawo-server/cli/cron_availability.php >> /path/to/musawo-server/storage/logs/cron.log 2>&1
require dirname(__DIR__) . '/includes/bootstrap.php';
cli_only();
$lock = cli_lock('cron_availability');

$shiftChanges = availability_apply_shifts();
$expired = availability_expire_stale();
rate_limit_purge();
if ($shiftChanges > 0 || $expired > 0) {
    cli_out('cron_availability: ' . $shiftChanges . ' shift change(s), ' . $expired . ' clinician(s) set to unknown.');
}

$marker = storage_path('cache/housekeeping.date');
if (@file_get_contents($marker) !== date('Y-m-d')) {
    file_put_contents($marker, date('Y-m-d'));
    $purged = auth_purge_expired();
    $anonymised = data_retention_apply();
    cli_out('cron_availability: daily housekeeping done (' . $purged . ' expired row(s) removed, ' . $anonymised . ' old case(s) anonymised).');
}
