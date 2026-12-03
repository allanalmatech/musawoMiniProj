<?php
/**
 * Clinician sign-up from the dashboard (the app has the same form). The account starts as
 * pending_verification and receives no cases until the Facility Admin verifies it.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

if (current_user() !== null) {
    redirect('/dashboard/index.php');
}
$facilities = db_all("SELECT id, name, district FROM facilities WHERE status = 'approved' ORDER BY name");
$services = active_services();
$errors = [];
$done = false;
if (is_post()) {
    require_csrf();
    $limit = rate_limit_hit('register:' . client_ip(), 10, 3600);
    if (!$limit['allowed']) {
        $errors['form'] = 'Too many accounts were created from this network. Try again later.';
    } else {
        [$clean, $errors] = validate($_POST, doctor_registration_rules() + ['password_confirm' => 'required|same:password'], ['password_confirm' => 'Password confirmation', 'specialty_service_id' => 'Specialty', 'facility_id' => 'Facility']);
        if (!$errors) {
            $result = register_doctor($clean, $_FILES['licence_document'] ?? null);
            if ($result['ok']) {
                $user = db_one('SELECT * FROM users WHERE id = ?', [$result['user_id']]);
                login_session($user);
                flash('success', 'Your account was created. It is waiting for verification by your facility.');
                redirect('/dashboard/index.php');
            }
            $errors = $result['errors'];
        }
    }
}
$pageTitle = 'Clinician sign-up';
$bare = true;
$heroBanner = [
    'variant' => 'clinician',
    'icon' => 'bi-person-badge',
    'eyebrow' => 'For clinicians',
    'title' => 'Sign up as a clinician',
    'text' => 'Your facility verifies your practising licence. After that, set yourself available and accept emergency cases from your phone or this dashboard.',
    'steps' => [['bi-shield-check', 'Licence verified'], ['bi-toggle-on', 'Set availability'], ['bi-bell', 'Get case alerts']],
];
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="card" style="max-width:760px;margin:0 auto"><div class="card-body p-3 p-md-4">
    <h2 class="h5 mb-3">Your details</h2>
    <?php if (isset($errors['form'])): ?><div class="alert alert-danger"><?= e($errors['form']) ?></div><?php elseif ($errors): ?><div class="alert alert-danger">Please correct the highlighted fields.</div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" value="<?= e(old($_POST, 'full_name')) ?>"><?= field_error($errors, 'full_name') ?></div>
            <div class="col-md-6"><label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" value="<?= e(old($_POST, 'email')) ?>"><?= field_error($errors, 'email') ?></div>
            <div class="col-md-6"><label class="form-label" for="phone">Phone</label><input class="form-control" id="phone" name="phone" value="<?= e(old($_POST, 'phone')) ?>" placeholder="+2567..."><?= field_error($errors, 'phone') ?></div>
            <div class="col-md-6"><label class="form-label" for="facility_id">Facility</label><select class="form-select" id="facility_id" name="facility_id"><option value="">Choose your facility</option>
                <?php foreach ($facilities as $f): ?><option value="<?= (int) $f['id'] ?>" <?= (int) old($_POST, 'facility_id') === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['name'] . ' (' . $f['district'] . ')') ?></option><?php endforeach; ?></select><?= field_error($errors, 'facility_id') ?></div>
            <div class="col-md-4"><label class="form-label" for="cadre">Cadre</label><select class="form-select" id="cadre" name="cadre">
                <?php foreach (DOCTOR_CADRES as $c): ?><option value="<?= $c ?>" <?= old($_POST, 'cadre') === $c ? 'selected' : '' ?>><?= e(humanize($c)) ?> (<?= e(cadre_council($c)) ?>)</option><?php endforeach; ?></select><?= field_error($errors, 'cadre') ?></div>
            <div class="col-md-4"><label class="form-label" for="specialty_service_id">Specialty</label><select class="form-select" id="specialty_service_id" name="specialty_service_id">
                <?php foreach ($services as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) old($_POST, 'specialty_service_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select><?= field_error($errors, 'specialty_service_id') ?></div>
            <div class="col-md-4"><label class="form-label" for="licence_number">Practising licence number</label><input class="form-control" id="licence_number" name="licence_number" value="<?= e(old($_POST, 'licence_number')) ?>"><?= field_error($errors, 'licence_number') ?></div>
            <div class="col-12"><label class="form-label" for="licence_document">Licence document (optional, PDF, JPG or PNG, max 5 MB)</label><input class="form-control" type="file" id="licence_document" name="licence_document" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"><?= field_error($errors, 'licence_document') ?></div>
            <div class="col-md-6"><label class="form-label" for="password">Password</label><input class="form-control" type="password" id="password" name="password" autocomplete="new-password"><?= field_error($errors, 'password') ?></div>
            <div class="col-md-6"><label class="form-label" for="password_confirm">Repeat password</label><input class="form-control" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password"><?= field_error($errors, 'password_confirm') ?></div>
        </div>
        <button class="btn btn-primary btn-lg mt-4" type="submit">Create account</button>
        <a class="btn btn-link mt-4" href="<?= e(url('/dashboard/login.php')) ?>">I already have an account</a>
    </form>
</div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
