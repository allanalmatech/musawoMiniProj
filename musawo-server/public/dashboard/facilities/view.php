<?php
/**
 * One facility: profile, services, hours, capacity, clinicians. Scoped to the user's own facility unless global.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
require_login();
require_any_permission(['facility.update', 'facility.approve', 'doctor.view']);
$id = (int) ($_GET['id'] ?? 0);
require_facility_access($id);
$f = db_one('SELECT f.*, u.full_name AS reviewer FROM facilities f LEFT JOIN users u ON u.id = f.reviewed_by WHERE f.id = ?', [$id]);
if ($f === null) {
    abort_page(404, 'Not found', 'The facility was not found.');
}
$services = db_column('SELECT s.name FROM facility_services fs JOIN services s ON s.id = fs.service_id WHERE fs.facility_id = ? ORDER BY s.sort_order', [$id]);
$hours = facility_hours_map($id);
$doctors = db_all(
    "SELECT u.id, u.full_name, u.phone, d.cadre, d.verification_status, s.name AS specialty, a.status AS availability, a.last_heartbeat_at
     FROM doctor_profiles d JOIN users u ON u.id = d.user_id JOIN services s ON s.id = d.specialty_service_id
     LEFT JOIN availability_status a ON a.doctor_id = d.user_id WHERE d.facility_id = ? ORDER BY FIELD(d.verification_status,'pending_verification','verified','suspended','rejected'), u.full_name", [$id]);
$admins = db_all('SELECT u.full_name, u.email, u.phone FROM facility_admins fa JOIN users u ON u.id = fa.user_id WHERE fa.facility_id = ?', [$id]);
$pageTitle = $f['name'];
$activeNav = has_global_scope() ? 'facilities' : 'facilities';
$useMap = true;
$pageScripts = ['facility-view.js'];
$pageData = ['lat' => (float) $f['lat'], 'lng' => (float) $f['lng'], 'name' => $f['name']];
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <?= state_badge($f['status']) ?> <span class="text-muted"><?= e(humanize($f['type'])) ?> &middot; <?= e($f['district']) ?></span>
    <span class="ms-auto"></span>
    <?php if (can('facility.update')): ?><a class="btn btn-primary btn-sm" href="<?= e(url('/dashboard/facilities/edit.php', ['id' => $id])) ?>"><i class="bi bi-pencil"></i> Edit profile and capacity</a><?php endif; ?>
    <?php if (can('facility.approve') && $f['status'] === 'pending'): ?><a class="btn btn-outline-primary btn-sm" href="<?= e(url('/dashboard/facilities/approve.php')) ?>">Review registration</a><?php endif; ?>
</div>
<?php if ($f['status_reason']): ?><div class="alert alert-secondary">Reason recorded: <?= e($f['status_reason']) ?></div><?php endif; ?>
<?php if (can('facility.suspend') && in_array($f['status'], ['approved', 'suspended'], true)): ?>
<form method="post" action="<?= e(url('/dashboard/facilities/approve.php')) ?>" class="card card-body mb-3 row-gap-2" data-confirm="<?= $f['status'] === 'approved' ? 'Suspend this facility? It will disappear from the map and receive no cases.' : 'Reinstate this facility?' ?>">
    <?= csrf_field() ?><input type="hidden" name="facility_id" value="<?= $id ?>"><input type="hidden" name="action" value="<?= $f['status'] === 'approved' ? 'suspend' : 'reinstate' ?>">
    <div class="d-flex gap-2 flex-wrap"><?php if ($f['status'] === 'approved'): ?><input class="form-control" name="reason" placeholder="Reason for suspension (required)" style="max-width:420px"><?php endif; ?>
    <button class="btn btn-<?= $f['status'] === 'approved' ? 'outline-danger' : 'outline-success' ?>"><?= $f['status'] === 'approved' ? 'Suspend facility' : 'Reinstate facility' ?></button></div>
</form>
<?php endif; ?>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-header">Profile</div><div class="card-body"><dl class="row mb-0">
            <dt class="col-sm-4">Licence</dt><dd class="col-sm-8"><?= e($f['licence_number']) ?></dd>
            <dt class="col-sm-4">Address</dt><dd class="col-sm-8"><?= e($f['address']) ?></dd>
            <dt class="col-sm-4">Emergency phone</dt><dd class="col-sm-8"><a href="tel:<?= e($f['emergency_phone']) ?>"><?= e($f['emergency_phone']) ?></a></dd>
            <dt class="col-sm-4">Email</dt><dd class="col-sm-8"><?= e($f['email']) ?></dd>
            <dt class="col-sm-4">Coordinates</dt><dd class="col-sm-8"><?= e($f['lat']) ?>, <?= e($f['lng']) ?></dd>
            <dt class="col-sm-4">Services</dt><dd class="col-sm-8"><?= e(implode(', ', $services) ?: '-') ?></dd>
            <dt class="col-sm-4">Reviewed</dt><dd class="col-sm-8"><?= $f['reviewed_at'] ? e(fmt_dt($f['reviewed_at']) . ' by ' . ($f['reviewer'] ?? 'system')) : '-' ?></dd>
            <dt class="col-sm-4">Admins</dt><dd class="col-sm-8"><?php foreach ($admins as $a): ?><div><?= e($a['full_name']) ?> <span class="text-muted small"><?= e($a['email']) ?></span></div><?php endforeach; ?></dd>
        </dl></div></div>
        <div class="card mb-3"><div class="card-header">Capacity now</div><div class="card-body"><div class="row text-center">
            <div class="col"><div class="kpi-value <?= (int) $f['emergency_unit_open'] ? 'text-success' : 'text-danger' ?>"><?= (int) $f['emergency_unit_open'] ? 'Open' : 'Closed' ?></div><div class="kpi-label">Emergency unit</div></div>
            <div class="col"><div class="kpi-value"><?= $f['beds_available'] !== null ? (int) $f['beds_available'] : '-' ?></div><div class="kpi-label">Beds available</div></div>
            <div class="col"><div class="kpi-value"><?= (int) $f['ambulance_available'] ? 'Yes' : 'No' ?></div><div class="kpi-label">Ambulance</div></div>
        </div><div class="small text-muted mt-2">Updated <?= e(time_ago($f['capacity_updated_at'])) ?></div></div></div>
        <div class="card mb-3"><div class="card-header">Opening hours</div><div class="card-body">
            <?php if ((int) $f['is_24_7']): ?><strong>Open 24/7</strong><?php else: ?>
            <table class="table table-sm mb-0"><?php foreach (weekday_names() as $d => $n): $h = $hours[$d] ?? null; ?>
                <tr><td><?= e($n) ?></td><td><?= $h === null || (int) $h['is_closed'] ? 'Closed' : e(substr($h['opens_at'], 0, 5) . ' - ' . substr($h['closes_at'], 0, 5)) ?></td></tr><?php endforeach; ?></table>
            <?php endif; ?>
        </div></div>
    </div>
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-header">Location</div><div class="card-body p-0"><div id="facility-map" class="map map-sm border-0"></div></div></div>
        <?php if (can('doctor.view')): ?>
        <div class="card"><div class="card-header d-flex justify-content-between"><span>Clinicians (<?= count($doctors) ?>)</span><a href="<?= e(url('/dashboard/doctors/list.php', ['facility_id' => $id])) ?>">All</a></div>
            <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Name</th><th>Cadre</th><th>Verification</th><th>Availability</th></tr></thead><tbody>
            <?php foreach ($doctors as $d): ?><tr><td><a href="<?= e(url('/dashboard/doctors/view.php', ['id' => $d['id']])) ?>"><?= e($d['full_name']) ?></a></td><td><?= e(humanize($d['cadre'])) ?></td>
                <td><?= state_badge($d['verification_status']) ?></td><td><?= $d['verification_status'] === 'verified' ? availability_badge($d['availability']) : '-' ?></td></tr><?php endforeach; ?>
            <?php if (!$doctors): ?><tr><td colspan="4" class="text-muted text-center py-3">No clinicians yet.</td></tr><?php endif; ?>
            </tbody></table></div></div>
        <?php endif; ?>
    </div>
</div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
