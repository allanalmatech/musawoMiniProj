<?php
/**
 * Dashboard sign-in (session auth). Lockout, rate limit and generic errors are handled by attempt_login().
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

if (current_user() !== null) {
    redirect('/dashboard/index.php');
}
$error = null;
$email = '';
if (is_post()) {
    require_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    $result = attempt_login($email, (string) ($_POST['password'] ?? ''), 'dashboard');
    if ($result['ok']) {
        login_session($result['user']);
        if (!can('dashboard.access')) {
            logout_session();
            session_boot();
            $error = 'This account is for the Musawo mobile app. Sign in with the app instead.';
        } else {
            header('Location: ' . intended_url(), true, 302);
            exit;
        }
    } else {
        $error = $result['message'];
    }
}
if (isset($_GET['suspended'])) {
    $error = 'This account has been suspended. Contact your administrator.';
}
$pageTitle = 'Sign in';
$bare = true;
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="card auth-card">
    <div class="card-body p-4">
        <h1 class="h4 mb-3">Sign in to the dashboard</h1>
        <?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control form-control-lg" type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input class="form-control form-control-lg" type="password" id="password" name="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary btn-lg w-100" type="submit">Sign in</button>
        </form>
        <div class="mt-3 text-center"><a href="<?= e(url('/dashboard/forgot-password.php')) ?>">Forgot your password?</a></div>
    </div>
</div>
<div class="auth-card mt-3 text-center small">
    <a href="<?= e(url('/dashboard/facilities/register.php')) ?>">Register a health facility</a> &middot;
    <a href="<?= e(url('/dashboard/doctors/register.php')) ?>">Sign up as a clinician</a>
    <div class="text-muted mt-2">Students use the Musawo mobile app.</div>
</div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
