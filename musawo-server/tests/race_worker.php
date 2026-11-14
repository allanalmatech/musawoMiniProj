<?php
/** Worker for the concurrency tests: php race_worker.php <accept|escalate> <caseId> <doctorId> <startAtMicrotime> */
require dirname(__DIR__) . '/includes/bootstrap.php';
[, $action, $caseId, $arg, $startAt] = $argv;
db(); // connect before the start signal so all workers fire together
while (microtime(true) < (float) $startAt) {
    usleep(100);
}
if ($action === 'accept') {
    $r = case_accept((int) $caseId, (int) $arg);
    echo $r['ok'] ? 'WIN' : $r['error'];
} elseif ($action === 'escalate') {
    echo routing_check_escalation((int) $caseId) ? 'MOVED' : 'no';
}
