<?php
/** Two clinicians pressing Accept at the same moment: exactly one gets the case, every time. */
$rounds = 8;
$winners = [];
for ($i = 0; $i < $rounds; $i++) {
    make_routing_predictable([6, 7], []);
    db_run("DELETE FROM emergency_cases WHERE status <> 'closed'");
    $r = report(16 + ($i % 3), 'injury_trauma', ['deformity']);
    $caseId = (int) $r['case']['id'];
    $out = run_concurrently('accept', $caseId, [6, 7]);
    sort($out);
    $accepted = (int) db_value("SELECT COUNT(*) FROM case_assignments WHERE case_id = ? AND response = 'accepted'", [$caseId]);
    $case = db_one('SELECT status, assigned_doctor_id FROM emergency_cases WHERE id = ?', [$caseId]);
    $winner = (int) $case['assigned_doctor_id'];
    t($out === ['WIN', 'already_taken'] && $accepted === 1 && $case['status'] === 'assigned' && in_array($winner, [6, 7], true),
        "round $i: one winner (" . implode(' / ', $out) . ", doctor $winner)");
    $loser = $winner === 6 ? 7 : 6;
    t(db_value('SELECT status FROM availability_status WHERE doctor_id = ?', [$winner]) === 'busy'
        && db_value('SELECT status FROM availability_status WHERE doctor_id = ?', [$loser]) === 'available', "round $i: only the winner is busy");
    $winners[] = $winner;
    case_update_status($caseId, $winner, 'closed', 'test');
}
t(db_value("SELECT status FROM availability_status WHERE doctor_id = 6") === 'available', 'closing restores the previous status');

// Three clinicians at once
make_routing_predictable([6, 7, 8], []);
$r = report(16, 'injury_trauma');
$out = run_concurrently('accept', (int) $r['case']['id'], [6, 7, 8]);
t(count(array_filter($out, function ($o) { return $o === 'WIN'; })) === 1, 'three simultaneous accepts: one winner (' . implode(' / ', $out) . ')');

// A clinician with an active case cannot take a second one
$busyDoctor = (int) db_value('SELECT assigned_doctor_id FROM emergency_cases WHERE id = ?', [(int) $r['case']['id']]);
db_run("UPDATE availability_status SET status = 'available' WHERE doctor_id = ?", [$busyDoctor]);
$r2 = report(17, 'injury_trauma');
db_run("INSERT IGNORE INTO case_assignments (case_id, facility_id, doctor_id, round, response) VALUES (?, 1, ?, 1, 'pending')", [(int) $r2['case']['id'], $busyDoctor]);
t(case_accept((int) $r2['case']['id'], $busyDoctor)['error'] === 'has_active_case', 'cannot accept while handling another case');
t(case_accept((int) $r2['case']['id'], 14)['error'] === 'not_verified', 'unverified clinician cannot accept');
