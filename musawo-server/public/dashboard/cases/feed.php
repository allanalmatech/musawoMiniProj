<?php
/**
 * JSON feed for the live case board.
 *   GET                      board data (scoped)
 *   GET ?map=1               active cases for the live map
 *   POST action=accept|decline (case_id, reason)   clinician actions from the board
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
$me = require_login();
require_any_permission(['case.view_all', 'case.view_facility', 'case.view_assigned']);

if (is_post()) {
    require_csrf();
    session_write_close(); // after the CSRF check: it needs the open session
    require_permission('case.accept');
    if (!is_verified_doctor((int) $me['id'])) {
        json_error('doctor_not_verified', 'Only verified clinicians can accept cases.', 403);
    }
    $caseId = (int) ($_POST['case_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'accept') {
        $result = case_accept($caseId, (int) $me['id']);
        if (!$result['ok']) {
            json_error($result['error'], $result['message'], 409);
        }
        json_ok(['message' => 'You accepted case ' . $result['case']['case_ref'] . '.', 'url' => url('/dashboard/cases/view.php', ['id' => $caseId])]);
    }
    if ($action === 'decline') {
        $result = case_decline($caseId, (int) $me['id'], (string) ($_POST['reason'] ?? ''));
        if (!$result['ok']) {
            json_error($result['error'], $result['message'], 409);
        }
        json_ok(['message' => 'You declined the case.']);
    }
    json_error('bad_action', 'Unknown action.', 400);
}
session_write_close(); // read-only from here: do not hold the session lock
if (!empty($_GET['map'])) {
    json_ok(['cases' => live_map_cases(), 'version' => board_version()]);
}
json_ok(board_data());
