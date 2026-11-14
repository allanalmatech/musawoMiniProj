<?php
/**
 * One clinician: profile, licence documents (inline viewer), verification actions, availability history.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
$me = require_login();
require_permission('doctor.view');
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$doctor = doctor_profile($id, true);
if ($doctor === null) {
    abort_page(404, 'Not found', 'The clinician was not found.');
}
require_facility_access((int) $doctor['facility_id']);

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    require_permission(in_array($action, ['suspend', 'reinstate'], true) ? 'doctor.suspend' : 'doctor.verify');
    $result = doctor_decide($id, $action, (int) $me['id'], (string) ($_POST['reason'] ?? ''));
    flash($result['ok'] ? 'success' : 'error', $result['message']);
    redirect('/dashboard/doctors/view.php', ['id' => $id]);
}
$user = db_one('SELECT * FROM users WHERE id = ?', [$id]);
$documents = db_all('SELECT * FROM doctor_documents WHERE doctor_id = ? ORDER BY id DESC', [$id]);
$availability = availability_get($id);
$logs = db_all('SELECT l.*, u.full_name AS changer FROM availability_logs l LEFT JOIN users u ON u.id = l.changed_by WHERE l.doctor_id = ? ORDER BY l.id DESC LIMIT 15', [$id]);
$caseStats = db_one("SELECT COUNT(*) AS handled, AVG(TIMESTAMPDIFF(SECOND, created_at, assigned_at)) AS avg_response FROM emergency_cases WHERE assigned_doctor_id = ?", [$id]);
$verifier = $doctor['verified_by'] ? db_value('SELECT full_name FROM users WHERE id = ?', [(int) $doctor['verified_by']]) : null;
audit_log('doctor.view', 'doctor', $id, [], null, (int) $doctor['facility_id']);
$pageTitle = $user['full_name'];
$activeNav = $doctor['verification_status'] === 'pending_verification' ? 'verify' : 'doctors';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="row g-3">
    <div class="col-lg-5">
        <div class="card mb-3"><div class="card-header">Profile</div><div class="card-body"><dl class="row mb-0">
            <dt class="col-5">Verification</dt><dd class="col-7"><?= state_badge($doctor['verification_status']) ?></dd>
            <dt class="col-5">Facility</dt><dd class="col-7"><?= e($doctor['facility_name']) ?></dd>
            <dt class="col-5">Cadre</dt><dd class="col-7"><?= e(humanize($doctor['cadre'])) ?></dd>
            <dt class="col-5">Specialty</dt><dd class="col-7"><?= e($doctor['specialty_name']) ?></dd>
            <dt class="col-5">Licence number</dt><dd class="col-7"><strong><?= e($doctor['licence_number']) ?></strong> <span class="text-muted">(<?= e($doctor['licensing_council']) ?>)</span></dd>
            <dt class="col-5">Email</dt><dd class="col-7"><?= e($user['email']) ?></dd>
            <dt class="col-5">Phone</dt><dd class="col-7"><?= e($user['phone']) ?></dd>
            <dt class="col-5">Signed up</dt><dd class="col-7"><?= e(fmt_dt($doctor['created_at'])) ?></dd>
            <dt class="col-5">Decision</dt><dd class="col-7"><?= $doctor['verified_at'] ? e(fmt_dt($doctor['verified_at']) . ($verifier ? ' by ' . $verifier : '')) : '-' ?>
                <?php if ($doctor['rejection_reason']): ?><div class="small text-muted"><?= e($doctor['rejection_reason']) ?></div><?php endif; ?></dd>
            <dt class="col-5">Cases handled</dt><dd class="col-7"><?= (int) $caseStats['handled'] ?><?= $caseStats['avg_response'] !== null ? ' (avg. response ' . e(human_duration((int) $caseStats['avg_response'])) . ')' : '' ?></dd>
        </dl></div></div>
        <?php if (can('doctor.verify') && in_array($doctor['verification_status'], ['pending_verification', 'rejected'], true)): ?>
        <div class="card mb-3 border-warning"><div class="card-header">Verification decision</div><div class="card-body">
            <p class="small text-muted">Check the licence number with the <?= e($doctor['licensing_council']) ?> register and the uploaded document before verifying.</p>
            <form method="post" class="mb-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="verify">
                <button class="btn btn-success w-100"><i class="bi bi-patch-check"></i> Verify clinician</button></form>
            <?php if ($doctor['verification_status'] === 'pending_verification'): ?>
            <form method="post" data-confirm="Reject this clinician?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="reject">
                <textarea class="form-control mb-2" name="reason" rows="2" placeholder="Reason (sent to the clinician)" required></textarea>
                <button class="btn btn-outline-danger w-100">Reject</button></form>
            <?php endif; ?>
        </div></div>
        <?php endif; ?>
        <?php if (can('doctor.suspend') && in_array($doctor['verification_status'], ['verified', 'suspended'], true)): ?>
        <form method="post" class="card card-body mb-3" data-confirm="<?= $doctor['verification_status'] === 'verified' ? 'Suspend this clinician? They will receive no cases.' : 'Reinstate this clinician?' ?>">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="<?= $doctor['verification_status'] === 'verified' ? 'suspend' : 'reinstate' ?>">
            <?php if ($doctor['verification_status'] === 'verified'): ?><input class="form-control mb-2" name="reason" placeholder="Reason (optional)"><?php endif; ?>
            <button class="btn btn-<?= $doctor['verification_status'] === 'verified' ? 'outline-danger' : 'outline-success' ?>"><?= $doctor['verification_status'] === 'verified' ? 'Suspend clinician' : 'Reinstate clinician' ?></button>
        </form>
        <?php endif; ?>
    </div>
    <div class="col-lg-7">
        <div class="card mb-3"><div class="card-header">Licence documents</div><div class="card-body">
            <?php if (!$documents): ?><p class="text-muted mb-0">No document was uploaded. Verify the licence number directly with the council.</p><?php endif; ?>
            <?php foreach ($documents as $i => $doc): $docUrl = url('/dashboard/doctors/document.php', ['id' => $doc['id']]); ?>
                <div class="d-flex justify-content-between align-items-center mb-2"><span><i class="bi bi-file-earmark-<?= $doc['mime_type'] === 'application/pdf' ? 'pdf' : 'image' ?>"></i> <?= e($doc['original_name']) ?> <span class="text-muted small">(<?= round($doc['size_bytes'] / 1024) ?> KB, <?= e(fmt_dt($doc['uploaded_at'])) ?>)</span></span>
                    <a class="btn btn-sm btn-outline-primary" href="<?= e($docUrl) ?>" target="_blank" rel="noopener">Open</a></div>
                <?php if ($i === 0): ?>
                    <?php if ($doc['mime_type'] === 'application/pdf'): ?><iframe class="doc-frame" src="<?= e($docUrl) ?>" title="Licence document"></iframe>
                    <?php else: ?><img class="img-fluid border rounded" src="<?= e($docUrl) ?>" alt="Licence document"><?php endif; ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </div></div>
        <div class="card"><div class="card-header">Availability: <?= availability_badge($availability['status']) ?> <span class="small text-muted ms-2">last heartbeat <?= e(time_ago($availability['last_heartbeat_at'])) ?></span></div>
            <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>When</th><th>Change</th><th>Source</th><th>Note</th></tr></thead><tbody>
            <?php foreach ($logs as $l): ?><tr><td class="small"><?= e(fmt_dt($l['created_at'])) ?></td><td><?= e(humanize((string) $l['old_status'])) ?> &rarr; <?= availability_badge($l['new_status']) ?></td><td class="small"><?= e(humanize($l['source'])) ?></td><td class="small"><?= e((string) $l['note']) ?></td></tr><?php endforeach; ?>
            <?php if (!$logs): ?><tr><td colspan="4" class="text-muted text-center py-3">No changes yet.</td></tr><?php endif; ?>
            </tbody></table></div></div>
    </div>
</div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
