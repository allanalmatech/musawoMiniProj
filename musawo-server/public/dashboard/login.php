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
$authSplit = true;
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="card auth-card">
    <div class="card-body p-4">
        <h1 class="h4 mb-1">Sign in to the dashboard</h1>
        <p class="text-muted mb-4">For facility admins, clinicians and Musawo administrators.</p>
        <?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="email">Email</label>
                <input class="form-control form-control-lg" type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
            </div>
            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-baseline">
                    <label class="form-label fw-semibold" for="password">Password</label>
                    <a class="small fw-semibold text-decoration-none" href="<?= e(url('/dashboard/forgot-password.php')) ?>">Forgot password?</a>
                </div>
                <input class="form-control form-control-lg" type="password" id="password" name="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary btn-lg w-100 mt-2" type="submit">Sign in</button>
        </form>
    </div>
</div>
<div class="auth-links">
    <a class="auth-link-tile" href="<?= e(url('/dashboard/facilities/register.php')) ?>"><i class="bi bi-hospital"></i><span>Register a<br>health facility</span></a>
    <a class="auth-link-tile" href="<?= e(url('/dashboard/doctors/register.php')) ?>"><i class="bi bi-person-badge"></i><span>Sign up as<br>a clinician</span></a>
</div>
<p class="text-muted small mt-4 mb-0"><i class="bi bi-phone"></i> Students report emergencies from the Musawo mobile app.</p>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
