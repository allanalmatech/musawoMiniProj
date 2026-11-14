<?php
/**
 * Verification queue: clinicians waiting for verification at the user's facility (all facilities for Super Admin).
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
require_login();
require_permission('doctor.verify');
$params = [];
$rows = db_all(
    "SELECT u.id, u.full_name, u.email, u.phone, d.cadre, d.licence_number, d.licensing_council, d.created_at, f.name AS facility_name, s.name AS specialty,
            (SELECT COUNT(*) FROM doctor_documents dd WHERE dd.doctor_id = d.user_id) AS documents
     FROM doctor_profiles d JOIN users u ON u.id = d.user_id JOIN facilities f ON f.id = d.facility_id JOIN services s ON s.id = d.specialty_service_id
     WHERE d.verification_status = 'pending_verification'" . scope_where('d.facility_id', $params) . ' ORDER BY d.created_at', $params);
$pageTitle = 'Verification queue';
$activeNav = 'verify';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<?php if (!$rows): ?><div class="alert alert-success">Nobody is waiting for verification.</div><?php else: ?>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Name</th><th>Cadre</th><th>Specialty</th><th>Licence</th><?php if (has_global_scope()): ?><th>Facility</th><?php endif; ?><th>Document</th><th>Waiting since</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
    <tr><td><?= e($r['full_name']) ?><div class="small text-muted"><?= e($r['email']) ?></div></td><td><?= e(humanize($r['cadre'])) ?></td><td><?= e($r['specialty']) ?></td>
        <td><?= e($r['licence_number']) ?> <span class="small text-muted"><?= e($r['licensing_council']) ?></span></td><?php if (has_global_scope()): ?><td><?= e($r['facility_name']) ?></td><?php endif; ?>
        <td><?= (int) $r['documents'] > 0 ? '<i class="bi bi-paperclip"></i> Yes' : '<span class="text-muted">None</span>' ?></td><td class="small"><?= e(time_ago($r['created_at'])) ?></td>
        <td><a class="btn btn-sm btn-primary" href="<?= e(url('/dashboard/doctors/view.php', ['id' => $r['id']])) ?>">Review</a></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
