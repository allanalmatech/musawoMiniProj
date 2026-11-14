<?php
/**
 * Clinicians list. Facility Admins see only their facility (enforced in the SQL).
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
require_login();
require_permission('doctor.view');
$params = [];
$where = '1 = 1' . scope_where('d.facility_id', $params);
$status = in_array($_GET['status'] ?? '', ['pending_verification', 'verified', 'rejected', 'suspended'], true) ? $_GET['status'] : '';
if ($status !== '') { $where .= ' AND d.verification_status = ?'; $params[] = $status; }
$facilityFilter = (int) ($_GET['facility_id'] ?? 0);
if ($facilityFilter > 0 && has_global_scope()) { $where .= ' AND d.facility_id = ?'; $params[] = $facilityFilter; }
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR d.licence_number LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($params, $like, $like, $like); }
[$page, $perPage, $offset] = page_params(25);
$from = ' FROM doctor_profiles d JOIN users u ON u.id = d.user_id JOIN facilities f ON f.id = d.facility_id JOIN services s ON s.id = d.specialty_service_id LEFT JOIN availability_status a ON a.doctor_id = d.user_id WHERE ' . $where;
$total = (int) db_value('SELECT COUNT(*)' . $from, $params);
$rows = db_all('SELECT u.id, u.full_name, u.email, u.phone, d.cadre, d.licence_number, d.verification_status, f.name AS facility_name, s.name AS specialty, a.status AS availability, a.last_heartbeat_at'
    . $from . " ORDER BY FIELD(d.verification_status,'pending_verification','verified','suspended','rejected'), u.full_name LIMIT $perPage OFFSET $offset", $params);
$facilities = has_global_scope() ? db_all('SELECT id, name FROM facilities ORDER BY name') : [];
$pageTitle = 'Clinicians';
$activeNav = 'doctors';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<form class="row g-2 mb-3" method="get">
    <div class="col-sm-4"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search name, email or licence"></div>
    <div class="col-sm-3"><select class="form-select" name="status" data-autosubmit><option value="">All statuses</option>
        <?php foreach (['pending_verification', 'verified', 'suspended', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= humanize($s) ?></option><?php endforeach; ?></select></div>
    <?php if ($facilities): ?><div class="col-sm-3"><select class="form-select" name="facility_id" data-autosubmit><option value="">All facilities</option>
        <?php foreach ($facilities as $f): ?><option value="<?= (int) $f['id'] ?>" <?= $facilityFilter === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div class="col-sm-2"><button class="btn btn-outline-primary w-100">Search</button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Name</th><th>Cadre</th><th>Specialty</th><?php if (has_global_scope()): ?><th>Facility</th><?php endif; ?><th>Licence</th><th>Verification</th><th>Availability</th><th>Last seen</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
    <tr><td><a href="<?= e(url('/dashboard/doctors/view.php', ['id' => $r['id']])) ?>"><?= e($r['full_name']) ?></a><div class="small text-muted"><?= e($r['phone']) ?></div></td>
        <td><?= e(humanize($r['cadre'])) ?></td><td><?= e($r['specialty']) ?></td><?php if (has_global_scope()): ?><td><?= e($r['facility_name']) ?></td><?php endif; ?>
        <td><?= e($r['licence_number']) ?></td><td><?= state_badge($r['verification_status']) ?></td>
        <td><?= $r['verification_status'] === 'verified' ? availability_badge($r['availability']) : '-' ?></td><td class="small"><?= e(time_ago($r['last_heartbeat_at'])) ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">No clinicians found.</td></tr><?php endif; ?>
</tbody></table></div><div class="card-footer bg-white"><?= pagination_links(pagination_meta($total, $page, $perPage)) ?></div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
