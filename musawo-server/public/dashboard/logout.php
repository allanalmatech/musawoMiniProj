<?php
/**
 * Dashboard sign-out. POST with a CSRF token (the menu form); a plain GET shows a confirm button.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

if (is_post()) {
    require_csrf();
    logout_session();
    redirect('/dashboard/login.php');
}
if (current_user() === null) {
    redirect('/dashboard/login.php');
}
$pageTitle = 'Sign out';
$bare = true;
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="card auth-card"><div class="card-body p-4 text-center">
    <p>Do you want to sign out of Musawo?</p>
    <form method="post"><?= csrf_field() ?><button class="btn btn-primary" type="submit">Sign out</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('/dashboard/index.php')) ?>">Cancel</a></form>
</div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
