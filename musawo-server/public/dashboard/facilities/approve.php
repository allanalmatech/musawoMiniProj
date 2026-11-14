<?php
/**
 * Facility approval queue (Super Admin): approve or reject pending registrations with a reason.
 * Also handles suspend / reinstate posted from the facility page.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
$user = require_login();
require_any_permission(['facility.approve', 'facility.suspend']);

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $facilityId = (int) ($_POST['facility_id'] ?? 0);
    $needed = in_array($action, ['suspend', 'reinstate'], true) ? 'facility.suspend' : 'facility.approve';
    require_permission($needed);
    $result = facility_decide($facilityId, $action, (int) $user['id'], (string) ($_POST['reason'] ?? ''));
    flash($result['ok'] ? 'success' : 'error', $result['message']);
    redirect(in_array($action, ['suspend', 'reinstate'], true) ? '/dashboard/facilities/view.php?id=' . $facilityId : '/dashboard/facilities/approve.php');
}
require_permission('facility.approve');
$pending = db_all(
    "SELECT f.*, (SELECT GROUP_CONCAT(s.name ORDER BY s.sort_order SEPARATOR ', ') FROM facility_services fs JOIN services s ON s.id = fs.service_id WHERE fs.facility_id = f.id) AS services,
            (SELECT CONCAT(u.full_name, ' (', u.email, ', ', u.phone, ')') FROM facility_admins fa JOIN users u ON u.id = fa.user_id WHERE fa.facility_id = f.id AND fa.is_primary = 1 LIMIT 1) AS admin
     FROM facilities f WHERE f.status = 'pending' ORDER BY f.created_at");
$recent = db_all("SELECT f.id, f.name, f.status, f.reviewed_at, f.status_reason FROM facilities f WHERE f.reviewed_at IS NOT NULL ORDER BY f.reviewed_at DESC LIMIT 10");
$pageTitle = 'Facility approvals';
$activeNav = 'approve';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<?php if (!$pending): ?><div class="alert alert-success">No facility is waiting for approval.</div><?php endif; ?>
<?php foreach ($pending as $f): ?>
<div class="card mb-3"><div class="card-header d-flex justify-content-between"><span><?= e($f['name']) ?></span><span class="small text-muted">Registered <?= e(fmt_dt($f['created_at'])) ?></span></div>
    <div class="card-body"><div class="row">
        <div class="col-md-7"><dl class="row mb-0 small">
            <dt class="col-sm-4">Type</dt><dd class="col-sm-8"><?= e(humanize($f['type'])) ?></dd>
            <dt class="col-sm-4">Licence</dt><dd class="col-sm-8"><?= e($f['licence_number']) ?></dd>
            <dt class="col-sm-4">District / address</dt><dd class="col-sm-8"><?= e($f['district'] . ', ' . $f['address']) ?></dd>
            <dt class="col-sm-4">Coordinates</dt><dd class="col-sm-8"><a href="https://www.openstreetmap.org/?mlat=<?= e($f['lat']) ?>&amp;mlon=<?= e($f['lng']) ?>#map=17/<?= e($f['lat']) ?>/<?= e($f['lng']) ?>" target="_blank" rel="noopener"><?= e($f['lat'] . ', ' . $f['lng']) ?></a></dd>
            <dt class="col-sm-4">Phone / email</dt><dd class="col-sm-8"><?= e($f['emergency_phone'] . ' / ' . $f['email']) ?></dd>
            <dt class="col-sm-4">Services</dt><dd class="col-sm-8"><?= e((string) $f['services']) ?></dd>
            <dt class="col-sm-4">Hours</dt><dd class="col-sm-8"><?= (int) $f['is_24_7'] ? '24/7' : 'Weekly schedule (see facility page)' ?></dd>
            <dt class="col-sm-4">Facility Admin</dt><dd class="col-sm-8"><?= e((string) $f['admin']) ?></dd>
        </dl><a class="small" href="<?= e(url('/dashboard/facilities/view.php', ['id' => $f['id']])) ?>">Open the full facility page</a></div>
        <div class="col-md-5 mt-3 mt-md-0">
            <form method="post" class="mb-2"><?= csrf_field() ?><input type="hidden" name="facility_id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="action" value="approve">
                <button class="btn btn-success w-100"><i class="bi bi-check2-circle"></i> Approve</button></form>
            <form method="post" data-confirm="Reject this facility registration?"><?= csrf_field() ?><input type="hidden" name="facility_id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="action" value="reject">
                <textarea class="form-control mb-2" name="reason" rows="2" placeholder="Reason for rejection (sent to the facility)" required></textarea>
                <button class="btn btn-outline-danger w-100"><i class="bi bi-x-circle"></i> Reject</button></form>
        </div>
    </div></div></div>
<?php endforeach; ?>
<div class="card"><div class="card-header">Recent decisions</div><div class="table-responsive"><table class="table table-sm mb-0"><tbody>
<?php foreach ($recent as $r): ?><tr><td><a href="<?= e(url('/dashboard/facilities/view.php', ['id' => $r['id']])) ?>"><?= e($r['name']) ?></a></td><td><?= state_badge($r['status']) ?></td><td class="small text-muted"><?= e((string) $r['status_reason']) ?></td><td class="small"><?= e(fmt_dt($r['reviewed_at'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
