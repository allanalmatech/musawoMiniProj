<?php
/**
 * Request a password-reset link by email. The answer is the same whether or not the email exists.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$sent = false;
$error = null;
if (is_post()) {
    require_csrf();
    [$clean, $errors] = validate($_POST, ['email' => 'required|email']);
    if ($errors) {
        $error = $errors['email'];
    } else {
        $limit = rate_limit_hit('forgot:' . sha1(client_ip() . '|' . $clean['email']), 3, 900);
        if ($limit['allowed']) {
            $user = db_one('SELECT * FROM users WHERE email = ? AND status <> \'suspended\'', [$clean['email']]);
            if ($user !== null) {
                mail_password_reset($user, create_password_reset((int) $user['id']));
                audit_log('auth.password_reset_requested', 'user', (int) $user['id'], ['channel' => 'dashboard'], (int) $user['id']);
            }
        }
        $sent = true;
    }
}
$pageTitle = 'Forgot password';
$bare = true;
$authSplit = true;
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="card auth-card"><div class="card-body p-4">
    <h1 class="h4 mb-3">Reset your password</h1>
<?php if ($sent): ?>
    <div class="alert alert-success">If that email address is registered, a reset link has been sent to it. The link works for 60 minutes.</div>
    <a class="btn btn-outline-primary w-100" href="<?= e(url('/dashboard/login.php')) ?>">Back to sign in</a>
<?php else: ?>
    <?php if ($error !== null): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <p class="text-muted">Enter the email address of your account and we will send you a link to choose a new password.</p>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label" for="email">Email</label>
            <input class="form-control form-control-lg" type="email" id="email" name="email" required autofocus></div>
        <button class="btn btn-primary btn-lg w-100" type="submit">Send reset link</button>
    </form>
    <div class="mt-3 text-center"><a href="<?= e(url('/dashboard/login.php')) ?>">Back to sign in</a></div>
<?php endif; ?>
</div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
