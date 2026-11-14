<?php
/**
 * Roles and permissions (Super Admin). The matrix is stored in role_permissions and read by can().
 * The Super Admin role always keeps role.manage so nobody can lock themselves out.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_permission('role.manage');
$roles = db_all('SELECT * FROM roles ORDER BY id');
$perms = db_all('SELECT * FROM permissions ORDER BY group_name, perm_key');
if (is_post()) {
    require_csrf();
    if (($_POST['action'] ?? '') === 'create_role') {
        [$c, $errors] = validate($_POST, ['role_key' => 'required|string|min:3|max:50', 'name' => 'required|string|min:3|max:100', 'description' => 'string|max:255']);
        if (!$errors && !preg_match('/^[a-z][a-z0-9_]+$/', $c['role_key'])) {
            $errors['role_key'] = 'Use lower-case letters, digits and underscores.';
        }
        if (!$errors && db_value('SELECT 1 FROM roles WHERE role_key = ?', [$c['role_key']])) {
            $errors['role_key'] = 'This key already exists.';
        }
        if ($errors) {
            flash('error', implode(' ', $errors));
        } else {
            $id = db_insert('INSERT INTO roles (role_key, name, description, is_system) VALUES (?, ?, ?, 0)', [$c['role_key'], $c['name'], $c['description']]);
            audit_log('role.create', 'role', $id, ['role_key' => $c['role_key']]);
            flash('success', 'Role created. Tick its permissions below.');
        }
        redirect('/dashboard/roles.php');
    }
    $matrix = is_array($_POST['matrix'] ?? null) ? $_POST['matrix'] : [];
    $permIds = array_map('intval', array_column($perms, 'id'));
    $before = [];
    foreach (db_all('SELECT r.role_key, p.perm_key FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id') as $row) {
        $before[$row['role_key']][] = $row['perm_key'];
    }
    db_transaction(function () use ($roles, $matrix, $permIds) {
        foreach ($roles as $role) {
            $selected = array_values(array_intersect(clean_id_list($matrix[$role['id']] ?? []), $permIds));
            if ($role['role_key'] === 'super_admin') {
                $selected = array_unique(array_merge($selected, array_map('intval', db_column("SELECT id FROM permissions WHERE perm_key IN ('role.manage','scope.all_facilities','dashboard.access')"))));
            }
            db_run('DELETE FROM role_permissions WHERE role_id = ?', [(int) $role['id']]);
            foreach ($selected as $pid) {
                db_run('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [(int) $role['id'], $pid]);
            }
        }
    });
    $after = [];
    foreach (db_all('SELECT r.role_key, p.perm_key FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id') as $row) {
        $after[$row['role_key']][] = $row['perm_key'];
    }
    $changes = [];
    foreach ($roles as $role) {
        $k = $role['role_key'];
        $added = array_values(array_diff($after[$k] ?? [], $before[$k] ?? []));
        $removed = array_values(array_diff($before[$k] ?? [], $after[$k] ?? []));
        if ($added || $removed) {
            $changes[$k] = ['added' => $added, 'removed' => $removed];
        }
    }
    audit_log('role.update', 'role', null, $changes);
    flash('success', $changes ? 'Permissions saved.' : 'No changes.');
    redirect('/dashboard/roles.php');
}
$granted = [];
foreach (db_all('SELECT role_id, permission_id FROM role_permissions') as $rp) {
    $granted[(int) $rp['role_id']][(int) $rp['permission_id']] = true;
}
$pageTitle = 'Roles and permissions';
$activeNav = 'roles';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<p class="text-muted small">Pages and API endpoints check permissions, never role names, so changes here take effect on the next request. Facility scope (a Facility Admin or clinician seeing only their own facility) is enforced separately; only roles with <code>scope.all_facilities</code> see every facility.</p>
<form method="post"><?= csrf_field() ?>
<div class="card mb-3"><div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>Permission</th><?php foreach ($roles as $r): ?><th class="text-center"><?= e($r['name']) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php $group = null; foreach ($perms as $p): if ($p['group_name'] !== $group): $group = $p['group_name']; ?>
        <tr class="table-light"><td colspan="<?= count($roles) + 1 ?>" class="small fw-bold text-uppercase"><?= e($group) ?></td></tr><?php endif; ?>
        <tr><td><code><?= e($p['perm_key']) ?></code><div class="small text-muted"><?= e((string) $p['description']) ?></div></td>
        <?php foreach ($roles as $r): $locked = $r['role_key'] === 'super_admin' && in_array($p['perm_key'], ['role.manage', 'scope.all_facilities', 'dashboard.access'], true); ?>
            <td class="text-center"><input class="form-check-input" type="checkbox" name="matrix[<?= (int) $r['id'] ?>][]" value="<?= (int) $p['id'] ?>" aria-label="<?= e($r['name'] . ' ' . $p['perm_key']) ?>" <?= isset($granted[(int) $r['id']][(int) $p['id']]) ? 'checked' : '' ?> <?= $locked ? 'checked disabled' : '' ?>></td>
        <?php endforeach; ?></tr>
    <?php endforeach; ?>
</tbody></table></div></div>
<button class="btn btn-primary" data-confirm="Save the permission changes for every role?">Save permissions</button>
</form>
<div class="card mt-4" style="max-width:640px"><div class="card-header">Add a role</div><div class="card-body">
    <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="create_role">
        <div class="col-md-4"><input class="form-control" name="role_key" placeholder="key, e.g. campus_nurse"></div>
        <div class="col-md-4"><input class="form-control" name="name" placeholder="Name"></div>
        <div class="col-md-4"><button class="btn btn-outline-primary w-100">Create role</button></div>
        <div class="col-12"><input class="form-control" name="description" placeholder="Description (optional)"></div>
    </form></div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
