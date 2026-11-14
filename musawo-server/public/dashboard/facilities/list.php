<?php
/**
 * All facilities (Super Admin). Facility Admins are sent to their own facility.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
require_login();
require_permission('facility.view');
if (!has_global_scope()) {
    $own = user_facility_id();
    if ($own === null) {
        abort_page(404, 'Not found', 'Your account is not linked to a facility.');
    }
    redirect('/dashboard/facilities/view.php', ['id' => $own]);
}
$status = in_array($_GET['status'] ?? '', ['pending', 'approved', 'rejected', 'suspended'], true) ? $_GET['status'] : '';
$q = trim((string) ($_GET['q'] ?? ''));
$where = '1 = 1';
$params = [];
if ($status !== '') { $where .= ' AND f.status = ?'; $params[] = $status; }
if ($q !== '') { $where .= ' AND (f.name LIKE ? OR f.district LIKE ? OR f.licence_number LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($params, $like, $like, $like); }
[$page, $perPage, $offset] = page_params(25);
$total = (int) db_value('SELECT COUNT(*) FROM facilities f WHERE ' . $where, $params);
$rows = db_all(
    "SELECT f.*, (SELECT COUNT(*) FROM doctor_profiles d WHERE d.facility_id = f.id AND d.verification_status = 'verified') AS doctors,
            (SELECT COUNT(*) FROM doctor_profiles d JOIN availability_status a ON a.doctor_id = d.user_id WHERE d.facility_id = f.id AND d.verification_status = 'verified' AND a.status IN ('available','on_call')) AS available
     FROM facilities f WHERE $where ORDER BY f.status = 'pending' DESC, f.name LIMIT $perPage OFFSET $offset", $params);
$pageTitle = 'Facilities';
$activeNav = 'facilities';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<form class="row g-2 mb-3" method="get">
    <div class="col-sm-5"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search name, district or licence"></div>
    <div class="col-sm-3"><select class="form-select" name="status" data-autosubmit><option value="">All statuses</option>
        <?php foreach (['pending', 'approved', 'rejected', 'suspended'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= humanize($s) ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-2"><button class="btn btn-outline-primary w-100">Search</button></div>
    <?php if (can('facility.create')): ?><div class="col-sm-2"><a class="btn btn-primary w-100" href="<?= e(url('/dashboard/facilities/register.php')) ?>"><i class="bi bi-plus"></i> Add</a></div><?php endif; ?>
</form>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Name</th><th>Type</th><th>District</th><th>Status</th><th>Emergency unit</th><th>Clinicians</th><th>Available now</th></tr></thead>
    <tbody>
<?php foreach ($rows as $r): ?>
        <tr><td><a href="<?= e(url('/dashboard/facilities/view.php', ['id' => $r['id']])) ?>"><?= e($r['name']) ?></a></td><td><?= e(humanize($r['type'])) ?></td><td><?= e($r['district']) ?></td>
            <td><?= state_badge($r['status']) ?></td><td><?= (int) $r['emergency_unit_open'] ? '<span class="text-success">Open</span>' : '<span class="text-danger">Closed</span>' ?></td>
            <td><?= (int) $r['doctors'] ?></td><td><?= (int) $r['available'] ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No facilities found.</td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="card-footer bg-white"><?= pagination_links(pagination_meta($total, $page, $perPage)) ?></div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
