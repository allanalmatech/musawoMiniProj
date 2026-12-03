<?php
/**
 * Choose a new password with the token from the reset email. Used by dashboard and app users.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$valid = check_password_reset($token) !== null;
$done = false;
$errors = [];
if (is_post() && $valid) {
    require_csrf();
    [$clean, $errors] = validate($_POST, ['password' => 'required|password', 'password_confirm' => 'required|same:password'], ['password_confirm' => 'Password confirmation']);
    if (!$errors) {
        $done = consume_password_reset($token, $clean['password']);
        $valid = $done;
    }
}
$pageTitle = 'Choose a new password';
$bare = true;
$authSplit = true;
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="card auth-card"><div class="card-body p-4">
    <h1 class="h4 mb-3">Choose a new password</h1>
<?php if ($done): ?>
    <div class="alert alert-success">Your password has been changed. You can now sign in to the dashboard or the mobile app.</div>
    <a class="btn btn-primary w-100" href="<?= e(url('/dashboard/login.php')) ?>">Sign in</a>
<?php elseif (!$valid): ?>
    <div class="alert alert-danger">This reset link is invalid or has expired.</div>
    <a class="btn btn-outline-primary w-100" href="<?= e(url('/dashboard/forgot-password.php')) ?>">Request a new link</a>
<?php else: ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="mb-3"><label class="form-label" for="password">New password</label>
            <input class="form-control form-control-lg" type="password" id="password" name="password" autocomplete="new-password" required>
            <div class="form-text">At least 8 characters, with a letter and a number.</div><?= field_error($errors, 'password') ?></div>
        <div class="mb-3"><label class="form-label" for="password_confirm">Repeat the new password</label>
            <input class="form-control form-control-lg" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required>
            <?= field_error($errors, 'password_confirm') ?></div>
        <button class="btn btn-primary btn-lg w-100" type="submit">Save new password</button>
    </form>
<?php endif; ?>
</div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
