<?php
/**
 * Audit log (Super Admin): logins, verifications, approvals, role changes, reassignments,
 * settings changes and access to case details. Filter by action, user and date.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_permission('audit.view');
$action = trim((string) ($_GET['action'] ?? ''));
$userQ = trim((string) ($_GET['user'] ?? ''));
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? $_GET['from'] : '';
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? $_GET['to'] : '';
$where = '1 = 1';
$params = [];
if ($action !== '') { $where .= ' AND a.action LIKE ?'; $params[] = addcslashes($action, '%_\\') . '%'; }
if ($userQ !== '') { $where .= ' AND (u.email LIKE ? OR u.full_name LIKE ?)'; $like = '%' . addcslashes($userQ, '%_\\') . '%'; array_push($params, $like, $like); }
if ($from !== '') { $where .= ' AND a.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to !== '') { $where .= ' AND a.created_at < ? + INTERVAL 1 DAY'; $params[] = $to; }
[$page, $perPage, $offset] = page_params(50, 200);
$total = (int) db_value("SELECT COUNT(*) FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE $where", $params);
$rows = db_all("SELECT a.*, u.full_name, u.email, f.name AS facility_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN facilities f ON f.id = a.facility_id
    WHERE $where ORDER BY a.id DESC LIMIT $perPage OFFSET $offset", $params);
$actions = db_column('SELECT DISTINCT action FROM audit_logs ORDER BY action');
$pageTitle = 'Audit log';
$activeNav = 'audit';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<form class="row g-2 mb-3" method="get">
    <div class="col-md-3"><input class="form-control" name="action" list="actions" value="<?= e($action) ?>" placeholder="Action, e.g. doctor. or auth.login"><datalist id="actions"><?php foreach ($actions as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist></div>
    <div class="col-md-3"><input class="form-control" name="user" value="<?= e($userQ) ?>" placeholder="User name or email"></div>
    <div class="col-6 col-md-2"><input class="form-control" type="date" name="from" value="<?= e($from) ?>" aria-label="From"></div>
    <div class="col-6 col-md-2"><input class="form-control" type="date" name="to" value="<?= e($to) ?>" aria-label="To"></div>
    <div class="col-md-2"><button class="btn btn-outline-primary w-100">Filter</button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0 small">
    <thead><tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>Facility</th><th>Details</th><th>IP</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
    <tr><td class="text-nowrap"><?= e(fmt_dt($r['created_at'], 'd M Y H:i:s')) ?></td><td><?= e($r['full_name'] ?? 'system') ?><div class="text-muted"><?= e((string) $r['email']) ?></div></td>
        <td><code><?= e($r['action']) ?></code></td><td><?= $r['entity_type'] ? e($r['entity_type'] . ' #' . $r['entity_id']) : '-' ?></td><td><?= e((string) $r['facility_name']) ?></td>
        <td style="max-width:360px"><code class="text-wrap text-break"><?= e(str_limit((string) $r['meta'], 300)) ?></code></td><td><?= e((string) $r['ip_address']) ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No entries.</td></tr><?php endif; ?>
</tbody></table></div><div class="card-footer bg-white d-flex justify-content-between"><span class="small text-muted"><?= $total ?> entries</span><?= pagination_links(pagination_meta($total, $page, $perPage)) ?></div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
