<?php
/** Escalation: timeout moves to the next facility, concurrent checks move once, max rounds -> unassigned alert. */
make_routing_predictable();
$r = report(16, 'breathing_difficulty'); // urgent, general: F1, F2, F3, F4 by distance
$caseId = (int) $r['case']['id'];
t((int) $r['case']['escalation_round'] === 1 && (int) $r['case']['current_facility_id'] === 1, 'routed to the nearest facility in round 1');
t(!routing_check_escalation($caseId), 'no escalation before the timeout');
t(routing_timeout_seconds('urgent') === 90 && routing_timeout_seconds('critical') === 60, 'timeouts: 90 s, 60 s for critical');

$path = [1];
for ($round = 1; $round <= 4; $round++) {
    db_run('UPDATE emergency_cases SET round_started_at = NOW() - INTERVAL 91 SECOND WHERE id = ?', [$caseId]);
    $out = run_concurrently('escalate', $caseId, [0, 0, 0]);
    $moved = count(array_filter($out, function ($o) { return $o === 'MOVED'; }));
    t($moved === 1, "round $round: three concurrent checks move the case exactly once (" . implode(' / ', $out) . ')');
    $row = db_one('SELECT status, escalation_round, current_facility_id FROM emergency_cases WHERE id = ?', [$caseId]);
    if ($round < 4) {
        $path[] = (int) $row['current_facility_id'];
    }
}
t($path === [1, 2, 3, 4], 'escalation visits facilities nearest first: ' . implode(' -> ', $path));
t($row['status'] === 'unassigned_alert' && (int) $row['escalation_round'] === 4, 'after 4 rounds: unassigned_alert');
t((int) db_value("SELECT COUNT(*) FROM case_assignments WHERE case_id = ? AND response = 'pending'", [$caseId]) === 0, 'no alert left pending');
$recipients = array_map('intval', db_column("SELECT user_id FROM notifications WHERE type = 'unassigned_alert' AND case_id = ? ORDER BY user_id", [$caseId]));
t($recipients === [1, 2, 3, 4, 5, 16], 'unassigned alert reaches the super admin, facility admins in range and the student');
t(strpos((string) db_value("SELECT body FROM notifications WHERE type = 'unassigned_alert' AND user_id = 16"), (string) setting('campus_emergency_number')) !== false, 'the student is given the emergency number');
t((int) db_value("SELECT COUNT(*) FROM case_events WHERE case_id = ? AND event_type IN ('routed', 'escalated', 'unassigned_alert')", [$caseId]) === 5, 'every step recorded in case_events');

// Critical cases escalate after 60 s, not 90
make_routing_predictable();
$c = report(17, 'breathing_difficulty', ['cannot_speak']);
$cid = (int) $c['case']['id'];
db_run('UPDATE emergency_cases SET round_started_at = NOW() - INTERVAL 61 SECOND WHERE id = ?', [$cid]);
t($c['triage']['severity'] === 'critical' && routing_check_escalation($cid), 'critical case escalates after 60 s');

// Everyone at the facility declines -> next facility at once
make_routing_predictable([6, 7, 12], [8]);
$d = report(18, 'injury_trauma');
$did = (int) $d['case']['id'];
case_decline($did, 6, 'In theatre');
case_decline($did, 7);
t((int) db_value('SELECT escalation_round FROM emergency_cases WHERE id = ?', [$did]) === 1, 'some declines: still waiting');
$last = case_decline($did, 8, 'Off site');
t($last['escalated'] && (int) db_value('SELECT current_facility_id FROM emergency_cases WHERE id = ?', [$did]) === 4, 'all declined: moves to the next facility immediately');

// Configurable maximum rounds
setting_set('max_escalation_rounds', 1);
make_routing_predictable();
$e = report(16, 'fever_illness');
db_run('UPDATE emergency_cases SET round_started_at = NOW() - INTERVAL 200 SECOND WHERE id = ?', [(int) $e['case']['id']]);
routing_tick();
t(db_value('SELECT status FROM emergency_cases WHERE id = ?', [(int) $e['case']['id']]) === 'unassigned_alert', 'MAX_ESCALATION_ROUNDS = 1 stops after the first facility');
setting_set('max_escalation_rounds', 4);

// No clinician anywhere: immediate alert
db_run("UPDATE availability_status SET status = 'off_duty'");
$f = report(17, 'injury_trauma');
t($f['case']['status'] === 'unassigned_alert' && (int) $f['case']['escalation_round'] === 0, 'no available clinician anywhere: immediate unassigned alert');

// Cancel and reassign
make_routing_predictable();
$g = report(18, 'injury_trauma');
t(case_cancel((int) $g['case']['id'], 17)['error'] === 'not_found', 'only the reporting student can cancel');
t(case_cancel((int) $g['case']['id'], 18)['ok'] && case_accept((int) $g['case']['id'], 6)['error'] === 'already_taken', 'cancelled case cannot be accepted');
t(case_reassign((int) $f['case']['id'], 4, 1, 'Phoned')['ok'] && db_value('SELECT status FROM emergency_cases WHERE id = ?', [(int) $f['case']['id']]) === 'pending', 'administrator reassigns an unassigned case');

// Availability auto-expiry
db_run("UPDATE availability_status SET status = 'available', last_heartbeat_at = NOW() - INTERVAL 5 HOUR WHERE doctor_id = 9");
t(availability_expire_stale() >= 1 && db_value('SELECT status FROM availability_status WHERE doctor_id = 9') === 'unknown', 'no heartbeat for 4 h: available -> unknown');
t((int) db_value("SELECT COUNT(*) FROM notifications WHERE user_id = 9 AND type = 'availability_expiry_warning'") === 1, 'expiry warning sent to the clinician');
