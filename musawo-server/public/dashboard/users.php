<?php
/**
 * User management (Super Admin): search, create staff accounts, change roles, suspend / reactivate,
 * link Facility Admins to a facility, unlock and reset passwords.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_login();
require_permission('user.manage');
$roles = db_all('SELECT id, role_key, name FROM roles ORDER BY id');
$roleIds = array_map('intval', array_column($roles, 'id'));
$facilities = db_all("SELECT id, name FROM facilities ORDER BY name");
$errors = [];

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $targetId = (int) ($_POST['user_id'] ?? 0);
    $target = $targetId > 0 ? db_one('SELECT * FROM users WHERE id = ?', [$targetId]) : null;
    if ($action === 'create') {
        [$c, $errors] = validate($_POST, ['full_name' => 'required|string|min:3|max:150', 'email' => 'required|email|max:190', 'phone' => 'required|phone', 'password' => 'required|password', 'role_key' => 'required|in:super_admin,facility_admin', 'facility_id' => 'int']);
        if (!$errors) {
            $errors = account_uniqueness_errors($c['email'], $c['phone']);
        }
        if (!$errors && $c['role_key'] === 'facility_admin' && !db_value('SELECT 1 FROM facilities WHERE id = ?', [(int) $c['facility_id']])) {
            $errors['facility_id'] = 'Choose the facility this admin manages.';
        }
        if (!$errors) {
            $newId = create_user($c['full_name'], $c['email'], $c['phone'], $c['password'], $c['role_key'], 'active', (int) $me['id'], true);
            if ($c['role_key'] === 'facility_admin') {
                db_run('INSERT INTO facility_admins (user_id, facility_id, is_primary) VALUES (?, ?, 0)', [$newId, (int) $c['facility_id']]);
            }
            audit_log('user.create', 'user', $newId, ['role' => $c['role_key'], 'facility_id' => $c['facility_id']]);
            send_verification_email($newId);
            flash('success', 'Account created. The user must change the temporary password at first sign-in (production).');
            redirect('/dashboard/users.php', ['q' => $c['email']]);
        }
    } elseif ($target === null) {
        flash('error', 'User not found.');
        redirect('/dashboard/users.php');
    } elseif ($action === 'roles') {
        if ($targetId === (int) $me['id']) {
            flash('error', 'You cannot change your own roles.');
        } else {
            $selected = array_values(array_intersect(clean_id_list($_POST['roles'] ?? []), $roleIds));
            if (!$selected) {
                flash('error', 'A user needs at least one role.');
            } else {
                $old = user_role_keys($targetId);
                db_transaction(function () use ($targetId, $selected, $me) {
                    db_run('DELETE FROM user_roles WHERE user_id = ?', [$targetId]);
                    foreach ($selected as $rid) {
                        db_run('INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)', [$targetId, $rid, (int) $me['id']]);
                    }
                });
                $facility = (int) ($_POST['facility_id'] ?? 0);
                if ($facility > 0) {
                    db_run('INSERT INTO facility_admins (user_id, facility_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE facility_id = VALUES(facility_id)', [$targetId, $facility]);
                } elseif (!in_array('facility_admin', user_role_keys($targetId), true)) {
                    db_run('DELETE FROM facility_admins WHERE user_id = ?', [$targetId]);
                }
                user_permissions($targetId, true);
                audit_log('role.assign', 'user', $targetId, ['from' => $old, 'to' => user_role_keys($targetId), 'facility_id' => $facility ?: null]);
                flash('success', 'Roles updated.');
            }
        }
    } elseif ($action === 'suspend' || $action === 'activate') {
        if ($targetId === (int) $me['id']) {
            flash('error', 'You cannot suspend your own account.');
        } else {
            db_run('UPDATE users SET status = ? WHERE id = ?', [$action === 'suspend' ? 'suspended' : 'active', $targetId]);
            if ($action === 'suspend') {
                revoke_all_user_tokens($targetId);
                if (doctor_profile($targetId) !== null) {
                    availability_set($targetId, 'off_duty', 'system', (int) $me['id'], 'Account suspended');
                }
            }
            audit_log('user.' . $action, 'user', $targetId);
            flash('success', $action === 'suspend' ? 'Account suspended and signed out everywhere.' : 'Account reactivated.');
        }
    } elseif ($action === 'unlock') {
        db_run('UPDATE users SET locked_until = NULL WHERE id = ?', [$targetId]);
        audit_log('user.unlock', 'user', $targetId);
        flash('success', 'Login lock removed.');
    } elseif ($action === 'reset') {
        mail_password_reset($target, create_password_reset($targetId));
        audit_log('auth.password_reset_requested', 'user', $targetId, ['by_admin' => true]);
        flash('success', 'A password reset link was emailed to ' . $target['email'] . '.');
    }
    redirect('/dashboard/users.php', ['q' => $_POST['q'] ?? '']);
}

$q = trim((string) ($_GET['q'] ?? ''));
$roleFilter = (string) ($_GET['role'] ?? '');
$where = '1 = 1';
$params = [];
if ($q !== '') { $where .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($params, $like, $like, $like); }
if ($roleFilter !== '') { $where .= ' AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND r.role_key = ?)'; $params[] = $roleFilter; }
[$page, $perPage, $offset] = page_params(25);
$total = (int) db_value("SELECT COUNT(*) FROM users u WHERE $where", $params);
$rows = db_all("SELECT u.*, (SELECT GROUP_CONCAT(r.id) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_ids,
    COALESCE((SELECT facility_id FROM facility_admins WHERE user_id = u.id), (SELECT facility_id FROM doctor_profiles WHERE user_id = u.id)) AS facility_id
    FROM users u WHERE $where ORDER BY u.id DESC LIMIT $perPage OFFSET $offset", $params);
$facilityNames = array_column($facilities, 'name', 'id');
$pageTitle = 'Users';
$activeNav = 'users';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="row g-3">
<div class="col-xl-8">
<form class="row g-2 mb-3" method="get">
    <div class="col-sm-6"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search name, email or phone"></div>
    <div class="col-sm-4"><select class="form-select" name="role" data-autosubmit><option value="">All roles</option><?php foreach ($roles as $r): ?><option value="<?= e($r['role_key']) ?>" <?= $roleFilter === $r['role_key'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-2"><button class="btn btn-outline-primary w-100">Search</button></div>
</form>
<?php foreach ($rows as $u): $uRoles = array_map('intval', explode(',', (string) $u['role_ids'])); $locked = $u['locked_until'] !== null && strtotime($u['locked_until']) > time(); ?>
<div class="card mb-2"><div class="card-body py-2">
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <strong><?= e($u['full_name']) ?></strong> <?= state_badge($u['status']) ?> <?= (int) $u['is_demo'] ? badge('DEMO', 'text-bg-light border') : '' ?> <?= $locked ? badge('Locked', 'text-bg-danger') : '' ?>
        <span class="small text-muted"><?= e($u['email']) ?> &middot; <?= e($u['phone']) ?><?= $u['facility_id'] ? ' &middot; ' . e($facilityNames[(int) $u['facility_id']] ?? '') : '' ?> &middot; last seen <?= e(time_ago($u['last_seen_at'])) ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-2">
        <form method="post" class="d-flex flex-wrap gap-2 align-items-center"><?= csrf_field() ?><input type="hidden" name="action" value="roles"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
            <?php foreach ($roles as $r): ?><label class="form-check-label small"><input class="form-check-input" type="checkbox" name="roles[]" value="<?= (int) $r['id'] ?>" <?= in_array((int) $r['id'], $uRoles, true) ? 'checked' : '' ?> <?= (int) $u['id'] === (int) $me['id'] ? 'disabled' : '' ?>> <?= e($r['name']) ?></label><?php endforeach; ?>
            <select class="form-select form-select-sm" name="facility_id" style="width:auto" title="Facility managed (Facility Admin)"><option value="">No facility</option><?php foreach ($facilities as $f): ?><option value="<?= (int) $f['id'] ?>" <?= (int) $u['facility_id'] === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['name']) ?></option><?php endforeach; ?></select>
            <button class="btn btn-sm btn-outline-primary" <?= (int) $u['id'] === (int) $me['id'] ? 'disabled' : '' ?>>Save roles</button></form>
        <?php if ((int) $u['id'] !== (int) $me['id']): ?>
        <form method="post" data-confirm="<?= $u['status'] === 'suspended' ? 'Reactivate this account?' : 'Suspend this account? The user is signed out everywhere.' ?>"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
            <button class="btn btn-sm <?= $u['status'] === 'suspended' ? 'btn-outline-success' : 'btn-outline-danger' ?>" name="action" value="<?= $u['status'] === 'suspended' ? 'activate' : 'suspend' ?>"><?= $u['status'] === 'suspended' ? 'Reactivate' : 'Suspend' ?></button></form>
        <?php endif; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><button class="btn btn-sm btn-outline-secondary" name="action" value="reset">Email reset link</button></form>
        <?php if ($locked): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="btn btn-sm btn-outline-warning" name="action" value="unlock">Unlock</button></form><?php endif; ?>
    </div>
</div></div>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="alert alert-light">No users found.</div><?php endif; ?>
<?= pagination_links(pagination_meta($total, $page, $perPage)) ?>
</div>
<div class="col-xl-4"><div class="card"><div class="card-header">Create a staff account</div><div class="card-body">
    <p class="small text-muted">Students and clinicians sign up themselves. Use this for administrators.</p>
    <form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="create">
        <div class="mb-2"><label class="form-label small" for="cu_name">Full name</label><input class="form-control" id="cu_name" name="full_name" value="<?= e(old($_POST, 'full_name')) ?>"><?= field_error($errors, 'full_name') ?></div>
        <div class="mb-2"><label class="form-label small" for="cu_email">Email</label><input class="form-control" id="cu_email" name="email" value="<?= e(old($_POST, 'email')) ?>"><?= field_error($errors, 'email') ?></div>
        <div class="mb-2"><label class="form-label small" for="cu_phone">Phone</label><input class="form-control" id="cu_phone" name="phone" value="<?= e(old($_POST, 'phone')) ?>"><?= field_error($errors, 'phone') ?></div>
        <div class="mb-2"><label class="form-label small" for="cu_pw">Temporary password</label><input class="form-control" id="cu_pw" name="password" type="text" value="<?= e(old($_POST, 'password', 'Musawo-' . random_int(100000, 999999))) ?>"><?= field_error($errors, 'password') ?></div>
        <div class="mb-2"><label class="form-label small" for="cu_role">Role</label><select class="form-select" id="cu_role" name="role_key"><option value="facility_admin">Facility Admin</option><option value="super_admin">Super Admin</option></select></div>
        <div class="mb-3"><label class="form-label small" for="cu_fac">Facility (Facility Admin)</label><select class="form-select" id="cu_fac" name="facility_id"><option value="">-</option><?php foreach ($facilities as $f): ?><option value="<?= (int) $f['id'] ?>"><?= e($f['name']) ?></option><?php endforeach; ?></select><?= field_error($errors, 'facility_id') ?></div>
        <button class="btn btn-primary w-100">Create account</button>
    </form>
</div></div></div>
</div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
