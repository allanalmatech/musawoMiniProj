<?php
/**
 * My profile: own details, password change (forced in production for flagged accounts), email confirmation.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$user = require_login();
$userId = (int) $user['id'];
$forced = must_change_password_enforced($user);
$errors = [];

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'details' && !$forced) {
        [$clean, $errors] = validate($_POST, ['full_name' => 'required|string|min:3|max:150', 'phone' => 'required|phone']);
        if (!$errors && phone_taken($clean['phone'], $userId)) {
            $errors['phone'] = 'This phone number is already registered.';
        }
        if (!$errors) {
            db_run('UPDATE users SET full_name = ?, phone = ? WHERE id = ?', [$clean['full_name'], $clean['phone'], $userId]);
            audit_log('user.update_own', 'user', $userId);
            flash('success', 'Your details were saved.');
            redirect('/dashboard/profile.php');
        }
    } elseif ($action === 'password') {
        [$clean, $errors] = validate($_POST, [
            'current_password' => 'required|string|max:128',
            'new_password'     => 'required|password',
            'new_password_confirm' => 'required|same:new_password',
        ], ['new_password_confirm' => 'Password confirmation']);
        if (!$errors && !password_verify($clean['current_password'], $user['password_hash'])) {
            $errors['current_password'] = 'The current password is not correct.';
        }
        if (!$errors && $clean['current_password'] === $clean['new_password']) {
            $errors['new_password'] = 'Choose a password that is different from the current one.';
        }
        if (!$errors) {
            change_password($userId, $clean['new_password']);
            session_regenerate_id(true);
            flash('success', 'Your password was changed.');
            redirect($forced ? '/dashboard/index.php' : '/dashboard/profile.php');
        }
    } elseif ($action === 'resend_verification') {
        send_verification_email($userId);
        flash('info', 'A confirmation link was sent to ' . $user['email'] . '.');
        redirect('/dashboard/profile.php');
    }
}
$doctor = doctor_profile($userId);
$pageTitle = 'My profile';
$activeNav = 'profile';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<?php if ($forced): ?>
<div class="alert alert-warning"><strong>Change your password to continue.</strong> This account still uses a temporary or demo password.</div>
<?php endif; ?>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card"><div class="card-header">My details</div><div class="card-body">
            <form method="post" novalidate>
                <?= csrf_field() ?><input type="hidden" name="action" value="details">
                <div class="mb-3"><label class="form-label" for="full_name">Full name</label>
                    <input class="form-control" id="full_name" name="full_name" value="<?= e(old($_POST, 'full_name', $user['full_name'])) ?>" <?= $forced ? 'disabled' : '' ?>><?= field_error($errors, 'full_name') ?></div>
                <div class="mb-3"><label class="form-label" for="phone">Phone</label>
                    <input class="form-control" id="phone" name="phone" value="<?= e(old($_POST, 'phone', $user['phone'])) ?>" <?= $forced ? 'disabled' : '' ?>><?= field_error($errors, 'phone') ?></div>
                <div class="mb-3"><label class="form-label">Email</label>
                    <input class="form-control" value="<?= e($user['email']) ?>" disabled>
                    <div class="form-text"><?= $user['email_verified_at'] !== null ? 'Confirmed.' : 'Not confirmed yet.' ?></div></div>
                <button class="btn btn-primary" type="submit" <?= $forced ? 'disabled' : '' ?>>Save details</button>
            </form>
            <?php if ($user['email_verified_at'] === null && !$forced): ?>
            <form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="action" value="resend_verification">
                <button class="btn btn-link p-0" type="submit">Send me a new email confirmation link</button></form>
            <?php endif; ?>
        </div></div>
        <?php if ($doctor !== null): ?>
        <div class="card mt-3"><div class="card-header">Clinician profile</div><div class="card-body">
            <dl class="row mb-0">
                <dt class="col-5">Facility</dt><dd class="col-7"><?= e($doctor['facility_name']) ?></dd>
                <dt class="col-5">Cadre</dt><dd class="col-7"><?= e(humanize($doctor['cadre'])) ?></dd>
                <dt class="col-5">Specialty</dt><dd class="col-7"><?= e($doctor['specialty_name']) ?></dd>
                <dt class="col-5">Licence</dt><dd class="col-7"><?= e($doctor['licence_number']) ?> (<?= e($doctor['licensing_council']) ?>)</dd>
                <dt class="col-5">Verification</dt><dd class="col-7"><?= state_badge($doctor['verification_status']) ?>
                    <?php if ($doctor['rejection_reason']): ?><div class="small text-muted mt-1"><?= e($doctor['rejection_reason']) ?></div><?php endif; ?></dd>
            </dl>
        </div></div>
        <?php endif; ?>
    </div>
    <div class="col-lg-6">
        <div class="card"><div class="card-header">Change password</div><div class="card-body">
            <form method="post" novalidate>
                <?= csrf_field() ?><input type="hidden" name="action" value="password">
                <div class="mb-3"><label class="form-label" for="current_password">Current password</label>
                    <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password"><?= field_error($errors, 'current_password') ?></div>
                <div class="mb-3"><label class="form-label" for="new_password">New password</label>
                    <input class="form-control" type="password" id="new_password" name="new_password" autocomplete="new-password">
                    <div class="form-text">At least 8 characters, with a letter and a number.</div><?= field_error($errors, 'new_password') ?></div>
                <div class="mb-3"><label class="form-label" for="new_password_confirm">Repeat the new password</label>
                    <input class="form-control" type="password" id="new_password_confirm" name="new_password_confirm" autocomplete="new-password"><?= field_error($errors, 'new_password_confirm') ?></div>
                <button class="btn btn-primary" type="submit">Change password</button>
            </form>
        </div></div>
    </div>
</div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
