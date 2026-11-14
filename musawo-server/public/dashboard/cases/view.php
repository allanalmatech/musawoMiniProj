<?php
/**
 * Case detail: triage explanation, AI suggestion, answers, timeline, assignments, status updates,
 * notes and admin reassignment. Personal health data only for the users case_access() allows;
 * every opening is written to the audit log.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
$me = require_login();
$meId = (int) $me['id'];
$caseId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$case = case_find($caseId);
if ($case === null) {
    abort_page(404, 'Not found', 'The case was not found.');
}
$access = require_case_access($case);

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'accept' || $action === 'decline') {
        require_permission('case.accept');
        $r = $action === 'accept' ? case_accept($caseId, $meId) : case_decline($caseId, $meId, (string) ($_POST['reason'] ?? ''));
        flash($r['ok'] ? 'success' : 'error', $r['ok'] ? ($action === 'accept' ? 'You accepted the case.' : 'You declined the case.') : $r['message']);
    } elseif ($action === 'status') {
        require_permission('case.update_status');
        $r = case_update_status($caseId, $meId, (string) ($_POST['status'] ?? ''), (string) ($_POST['notes'] ?? ''));
        flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Status updated.' : $r['message']);
    } elseif ($action === 'note') {
        require_any_permission(['case.update_status', 'case.reassign']);
        $note = trim((string) ($_POST['note'] ?? ''));
        if ($note !== '' && ($access['description'] || can('case.reassign'))) {
            case_event($caseId, 'note', $case['status'], $case['status'], has_global_scope() || can('case.reassign') ? 'admin' : 'doctor', $meId, $case['current_facility_id'] !== null ? (int) $case['current_facility_id'] : null, mb_substr($note, 0, 2000));
            audit_log('case.note', 'case', $caseId);
            flash('success', 'Note added.');
        }
    } elseif ($action === 'reassign') {
        require_permission('case.reassign');
        $target = (int) ($_POST['facility_id'] ?? 0);
        require_facility_access($target);
        $r = case_reassign($caseId, $target, $meId, (string) ($_POST['note'] ?? ''));
        flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'The case was sent to the facility and its clinicians were alerted.' : $r['message']);
    }
    redirect('/dashboard/cases/view.php', ['id' => $caseId]);
}

audit_log('case.view_detail', 'case', $caseId, ['as' => $access['as'], 'description' => $access['description'], 'channel' => 'dashboard'], null, $case['current_facility_id'] !== null ? (int) $case['current_facility_id'] : null);
notifications_mark_case_read($meId, $caseId);

$explanation = json_decode((string) $case['triage_explanation'], true) ?: [];
$ai = $case['ai_suggestion'] !== null ? json_decode((string) $case['ai_suggestion'], true) : null;
$answers = $access['description'] ? triage_case_answers($caseId) : [];
$student = $access['description'] ? db_one('SELECT u.full_name, u.phone, sp.student_reg_no, sp.emergency_contact_name, sp.emergency_contact_phone FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = ?', [(int) $case['student_id']]) : null;
$events = case_events_list($caseId);
$assignments = db_all('SELECT a.*, u.full_name, f.name AS facility_name FROM case_assignments a JOIN users u ON u.id = a.doctor_id JOIN facilities f ON f.id = a.facility_id WHERE a.case_id = ? ORDER BY a.round, a.id', [$caseId]);
$doctorName = $case['assigned_doctor_id'] !== null ? db_value('SELECT full_name FROM users WHERE id = ?', [(int) $case['assigned_doctor_id']]) : null;
$awaitingMe = (bool) db_value("SELECT 1 FROM case_assignments a JOIN emergency_cases c ON c.id = a.case_id WHERE a.case_id = ? AND a.doctor_id = ? AND a.response = 'pending' AND c.status = 'pending' AND a.round = c.escalation_round", [$caseId, $meId]);
$isMine = $case['assigned_doctor_id'] !== null && (int) $case['assigned_doctor_id'] === $meId;
$reassignTargets = [];
if (can('case.reassign') && in_array($case['status'], ['pending', 'unassigned_alert', 'assigned', 'en_route'], true)) {
    $p = [];
    $reassignTargets = db_all("SELECT f.id, f.name, " . haversine_sql('f.lat', 'f.lng') . " AS km,
        (SELECT COUNT(*) FROM doctor_profiles d JOIN availability_status a ON a.doctor_id = d.user_id WHERE d.facility_id = f.id AND d.verification_status = 'verified' AND a.status IN ('available','on_call')) AS available
        FROM facilities f WHERE f.status = 'approved'" . scope_where('f.id', $p) . ' ORDER BY km', array_merge(haversine_params((float) $case['lat'], (float) $case['lng']), $p));
}
$pageTitle = 'Case ' . $case['case_ref'];
$activeNav = 'board';
$useMap = true;
$pageScripts = ['case-view.js'];
$pageData = ['case' => ['lat' => (float) $case['lat'], 'lng' => (float) $case['lng'], 'ref' => $case['case_ref']],
    'facility' => $case['current_facility_id'] !== null ? ['lat' => (float) $case['facility_lat'], 'lng' => (float) $case['facility_lng'], 'name' => $case['facility_name']] : null];
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <?= severity_badge($case['severity']) ?> <?= case_status_badge($case['status']) ?>
    <span><?= e($case['category_name']) ?> &middot; patient: <?= $case['patient_type'] === 'self' ? 'the reporting student' : 'someone else' ?></span>
    <span class="text-muted small ms-auto">Reported <?= e(fmt_dt($case['created_at'])) ?> (<?= e(time_ago($case['created_at'])) ?>)</span>
</div>
<?php if ($case['status'] === 'unassigned_alert'): ?><div class="alert alert-danger"><strong>No clinician accepted this case.</strong> Call the student<?= $student ? ' on ' . e($student['phone']) : '' ?> and reassign it below.</div><?php endif; ?>
<?php if ($awaitingMe): ?>
<div class="card border-success mb-3"><div class="card-body d-flex flex-wrap gap-2 align-items-center">
    <strong class="me-auto">This case is waiting for your answer.</strong>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $caseId ?>"><button class="btn btn-success btn-lg" name="action" value="accept">Accept</button></form>
    <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $caseId ?>"><input class="form-control" name="reason" placeholder="Reason (optional)"><button class="btn btn-outline-danger" name="action" value="decline">Decline</button></form>
</div></div>
<?php endif; ?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3"><div class="card-header">Triage (rule-based, score <?= (int) $case['triage_score'] ?>)</div><div class="card-body">
            <ul class="mb-2"><?php foreach ($explanation['summary'] ?? [] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul>
            <div class="small text-muted">Required service: <?= e($case['required_service_name']) ?></div>
            <?php if ($ai !== null && $access['description']): ?>
            <div class="alert alert-light border mt-3 mb-0 small"><strong>AI suggestion (advisory only):</strong> <?= e(humanize($ai['category_key'] ?? '')) ?>, <?= e($ai['severity'] ?? '') ?>.
                <?= e($ai['reason'] ?? '') ?> <?= !empty($ai['agrees_with_rules']) ? '<span class="text-success">Agrees with the rules.</span>' : '<span class="text-warning">Differs from the rules: review clinically.</span>' ?></div>
            <?php endif; ?>
        </div></div>
        <div class="card mb-3"><div class="card-header">Report</div><div class="card-body">
        <?php if ($access['description']): ?>
            <p class="mb-2"><strong>Description:</strong> <?= $case['description'] !== null ? nl2br(e($case['description'])) : '<span class="text-muted">none given</span>' ?></p>
            <table class="table table-sm mb-2"><?php foreach ($answers as $a): ?><tr><td><?= e($a['question_text']) ?></td><td class="fw-semibold <?= (int) $a['answer'] ? 'text-danger' : '' ?>"><?= (int) $a['answer'] ? 'Yes' : 'No' ?></td></tr><?php endforeach; ?></table>
            <?php if ($student): ?><dl class="row small mb-0">
                <dt class="col-sm-4">Student</dt><dd class="col-sm-8"><?= e($student['full_name']) ?> <?= $student['student_reg_no'] ? '(' . e($student['student_reg_no']) . ')' : '' ?></dd>
                <dt class="col-sm-4">Phone</dt><dd class="col-sm-8"><a href="tel:<?= e($student['phone']) ?>"><?= e($student['phone']) ?></a></dd>
                <dt class="col-sm-4">Emergency contact</dt><dd class="col-sm-8"><?= e(trim(($student['emergency_contact_name'] ?? '') . ' ' . ($student['emergency_contact_phone'] ?? ''))) ?: '-' ?></dd>
            </dl><?php endif; ?>
            <?php if ($case['closing_notes']): ?><p class="mt-2 mb-0"><strong>Closing notes:</strong> <?= nl2br(e($case['closing_notes'])) ?></p><?php endif; ?>
        <?php else: ?>
            <p class="text-muted mb-0">The description, answers and the student's identity are shown only to the clinician who accepts the case, their facility admin and system administrators.</p>
        <?php endif; ?>
        </div></div>
        <?php if ($isMine && isset(CASE_TRANSITIONS[$case['status']])): ?>
        <div class="card mb-3 border-primary"><div class="card-header">Update status</div><div class="card-body">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $caseId ?>"><input type="hidden" name="action" value="status">
                <textarea class="form-control mb-2" name="notes" rows="2" placeholder="Notes (saved as closing notes when you close the case)"></textarea>
                <div class="d-flex flex-wrap gap-2"><?php foreach (CASE_TRANSITIONS[$case['status']] as $next): ?>
                    <button class="btn btn-<?= $next === 'closed' ? 'success' : 'outline-primary' ?>" name="status" value="<?= e($next) ?>" <?= $next === 'closed' ? 'data-confirm="Close this case?"' : '' ?>><?= e(humanize($next)) ?></button><?php endforeach; ?></div>
            </form></div></div>
        <?php endif; ?>
        <div class="card mb-3"><div class="card-header">Timeline</div><div class="card-body"><ul class="timeline">
        <?php foreach ($events as $ev): $meta = json_decode((string) $ev['meta'], true) ?: []; ?>
            <li><div class="small text-muted"><?= e(fmt_dt($ev['created_at'], 'd M H:i:s')) ?> &middot; <?= e(humanize($ev['actor_type'])) ?></div>
                <div><strong><?= e(humanize($ev['event_type'])) ?></strong><?= $ev['to_status'] && $ev['to_status'] !== $ev['from_status'] ? ' &rarr; ' . e(humanize($ev['to_status'])) : '' ?><?= $ev['facility_name'] ? ' &middot; ' . e($ev['facility_name']) : '' ?>
                <?= isset($meta['round']) ? '<span class="small text-muted"> (round ' . (int) $meta['round'] . (isset($meta['doctors_notified']) ? ', ' . (int) $meta['doctors_notified'] . ' notified' : '') . ')</span>' : '' ?></div>
                <?php if ($ev['note'] !== null && ($access['description'] || $ev['event_type'] !== 'status_changed')): ?><div class="small"><?= e($ev['note']) ?></div><?php endif; ?></li>
        <?php endforeach; ?></ul>
        <?php if (($access['description'] || can('case.reassign')) && can_any(['case.update_status', 'case.reassign'])): ?>
            <form method="post" class="d-flex gap-2 mt-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $caseId ?>"><input type="hidden" name="action" value="note">
                <input class="form-control" name="note" placeholder="Add a note to the timeline" maxlength="2000"><button class="btn btn-outline-primary">Add</button></form>
        <?php endif; ?>
        </div></div>
    </div>
    <div class="col-lg-5">
        <div class="card mb-3"><div class="card-header">Location</div><div class="card-body p-0"><div id="case-map" class="map map-sm border-0"></div></div>
            <div class="card-footer bg-white small"><?= e($case['lat'] . ', ' . $case['lng']) ?> (<?= e($case['location_source']) ?><?= $case['location_accuracy_m'] ? ', ±' . (int) $case['location_accuracy_m'] . ' m' : '' ?>)
                <a class="ms-2" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= e($case['lat'] . ',' . $case['lng']) ?>">Directions</a></div></div>
        <div class="card mb-3"><div class="card-header">Assignment</div><div class="card-body small">
            <div>Facility: <strong><?= e($case['facility_name'] ?? 'none') ?></strong> <?= $case['facility_phone'] ? '<a href="tel:' . e($case['facility_phone']) . '">' . e($case['facility_phone']) . '</a>' : '' ?></div>
            <div>Clinician: <strong><?= e($doctorName ?? 'not yet') ?></strong></div>
            <div>Escalation round: <?= (int) $case['escalation_round'] ?> of <?= (int) setting('max_escalation_rounds', 4) ?></div>
            <?php if ($case['assigned_at']): ?><div>Response time: <?= e(human_duration(strtotime($case['assigned_at']) - strtotime($case['created_at']))) ?></div><?php endif; ?>
        </div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Round</th><th>Clinician</th><th>Answer</th></tr></thead><tbody>
            <?php foreach ($assignments as $a): ?><tr><td><?= (int) $a['round'] ?></td><td><?= e($a['full_name']) ?><div class="small text-muted"><?= e($a['facility_name']) ?></div></td>
                <td><?= e(humanize($a['response'])) ?><?= $a['decline_reason'] ? '<div class="small text-muted">' . e($a['decline_reason']) . '</div>' : '' ?></td></tr><?php endforeach; ?>
            <?php if (!$assignments): ?><tr><td colspan="3" class="text-muted text-center">Nobody was alerted.</td></tr><?php endif; ?>
        </tbody></table></div></div>
        <?php if ($reassignTargets): ?>
        <div class="card mb-3 border-warning"><div class="card-header">Reassign</div><div class="card-body">
            <form method="post" data-confirm="Send this case to the selected facility? Its available clinicians will be alerted."><?= csrf_field() ?><input type="hidden" name="id" value="<?= $caseId ?>"><input type="hidden" name="action" value="reassign">
                <select class="form-select mb-2" name="facility_id"><?php foreach ($reassignTargets as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?> (<?= e(format_distance((float) $t['km'])) ?>, <?= (int) $t['available'] ?> available)</option><?php endforeach; ?></select>
                <input class="form-control mb-2" name="note" placeholder="Note (optional)"><button class="btn btn-warning w-100">Reassign case</button></form>
        </div></div>
        <?php endif; ?>
    </div>
</div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
