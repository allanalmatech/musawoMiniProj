<?php
/**
 * Landing page for the email-verification link.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$userId = consume_email_verification((string) ($_GET['token'] ?? ''));
if ($userId !== null) {
    audit_log('user.email_verified', 'user', $userId, [], $userId);
}
$pageTitle = 'Email confirmation';
$bare = true;
$authSplit = true;
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="card auth-card"><div class="card-body p-4 text-center">
<?php if ($userId !== null): ?>
    <i class="bi bi-check-circle text-success display-4"></i>
    <h1 class="h4 my-3">Email confirmed</h1>
    <p>Thank you. Your email address is now confirmed. You can return to the Musawo app or sign in to the dashboard.</p>
<?php else: ?>
    <i class="bi bi-exclamation-circle text-warning display-4"></i>
    <h1 class="h4 my-3">Link not valid</h1>
    <p>This confirmation link is invalid, already used or expired. Your account still works. You can ask for a new link from your profile.</p>
<?php endif; ?>
    <a class="btn btn-primary" href="<?= e(url('/dashboard/login.php')) ?>">Go to sign in</a>
</div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
