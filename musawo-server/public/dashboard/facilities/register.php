<?php
/**
 * Public facility registration. Creates the facility (status pending) and its first Facility Admin.
 * The Super Admin approves or rejects it; only approved facilities appear on the map or receive cases.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$services = active_services();
$errors = [];
$done = false;
if (is_post()) {
    require_csrf();
    $limit = rate_limit_hit('facility_register:' . client_ip(), 5, 3600);
    if (!$limit['allowed']) {
        $errors['form'] = 'Too many registrations from this network. Try again later.';
    } else {
        [$facility, $errors] = validate($_POST, facility_rules());
        [$admin, $adminErrors] = validate($_POST, [
            'admin_name'     => 'required|string|min:3|max:150',
            'admin_email'    => 'required|email|max:190',
            'admin_phone'    => 'required|phone',
            'admin_password' => 'required|password',
            'admin_password_confirm' => 'required|same:admin_password',
        ], ['admin_name' => 'Your name', 'admin_email' => 'Your email', 'admin_phone' => 'Your phone', 'admin_password' => 'Password', 'admin_password_confirm' => 'Password confirmation']);
        $errors = array_merge($errors, $adminErrors);
        $hourRows = [];
        if (empty($facility['is_24_7'])) {
            [$hourRows, $hoursError] = facility_hours_from_input($_POST['hours'] ?? []);
            if ($hoursError !== null) {
                $errors['hours'] = $hoursError;
            }
        }
        if (!$errors) {
            $result = register_facility($facility, $admin, $_POST['services'] ?? [], $hourRows);
            if ($result['ok']) {
                $done = true; // Super Admins see it in the approval queue (sidebar badge).
            } else {
                $errors = $result['errors'];
            }
        }
    }
}
$selectedServices = clean_id_list($_POST['services'] ?? []);
$pageTitle = 'Register a facility';
$bare = true;
if (!$done) {
    $heroBanner = [
        'variant' => 'facility',
        'icon' => 'bi-hospital',
        'eyebrow' => 'For hospitals and clinics',
        'title' => 'Register your facility on Musawo',
        'text' => 'Once approved, your facility appears on the student map and starts receiving emergency cases that match its services and opening hours.',
        'steps' => [['bi-1-circle', 'Register'], ['bi-2-circle', 'Admin approval'], ['bi-3-circle', 'On the map']],
    ];
}
$useMap = true;
$pageScripts = ['map-picker.js'];
$pageData = ['center' => default_map_center()];
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<?php if ($done): ?>
<div class="card auth-card"><div class="card-body p-4 text-center">
    <i class="bi bi-hourglass-split display-5 text-success"></i>
    <h1 class="h4 my-3">Registration received</h1>
    <p>Thank you. A Musawo administrator will review the facility. You will get an email when it is approved. Until then you can sign in to the dashboard to see the status.</p>
    <a class="btn btn-primary" href="<?= e(url('/dashboard/login.php')) ?>">Go to sign in</a>
</div></div>
<?php else: ?>
<div class="card"><div class="card-body p-3 p-md-4">
    <?php if (isset($errors['form'])): ?><div class="alert alert-danger"><?= e($errors['form']) ?></div><?php elseif ($errors): ?><div class="alert alert-danger">Please correct the highlighted fields.</div><?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <h2 class="h6 text-uppercase text-muted mt-3">Facility</h2>
        <div class="row g-3">
            <div class="col-md-8"><label class="form-label" for="name">Facility name</label><input class="form-control" id="name" name="name" value="<?= e(old($_POST, 'name')) ?>" required><?= field_error($errors, 'name') ?></div>
            <div class="col-md-4"><label class="form-label" for="type">Type</label>
                <select class="form-select" id="type" name="type"><?php foreach (FACILITY_TYPES as $t): ?><option value="<?= e($t) ?>" <?= old($_POST, 'type') === $t ? 'selected' : '' ?>><?= e(humanize($t)) ?></option><?php endforeach; ?></select><?= field_error($errors, 'type') ?></div>
            <div class="col-md-4"><label class="form-label" for="licence_number">Licence / registration number</label><input class="form-control" id="licence_number" name="licence_number" value="<?= e(old($_POST, 'licence_number')) ?>"><?= field_error($errors, 'licence_number') ?></div>
            <div class="col-md-4"><label class="form-label" for="district">District</label><input class="form-control" id="district" name="district" value="<?= e(old($_POST, 'district', 'Mbarara')) ?>"><?= field_error($errors, 'district') ?></div>
            <div class="col-md-4"><label class="form-label" for="emergency_phone">Emergency phone</label><input class="form-control" id="emergency_phone" name="emergency_phone" value="<?= e(old($_POST, 'emergency_phone')) ?>" placeholder="+2567..."><?= field_error($errors, 'emergency_phone') ?></div>
            <div class="col-md-8"><label class="form-label" for="address">Address</label><input class="form-control" id="address" name="address" value="<?= e(old($_POST, 'address')) ?>"><?= field_error($errors, 'address') ?></div>
            <div class="col-md-4"><label class="form-label" for="email">Facility email</label><input class="form-control" type="email" id="email" name="email" value="<?= e(old($_POST, 'email')) ?>"><?= field_error($errors, 'email') ?></div>
        </div>
        <h2 class="h6 text-uppercase text-muted mt-4">Location</h2>
        <p class="small text-muted mb-2">Click the map to place the facility, use your current location, or type the coordinates.</p>
        <div id="picker-map" class="map map-sm mb-2"></div>
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-3"><label class="form-label" for="lat">Latitude</label><input class="form-control" id="lat" name="lat" value="<?= e(old($_POST, 'lat')) ?>" inputmode="decimal"><?= field_error($errors, 'lat') ?></div>
            <div class="col-6 col-md-3"><label class="form-label" for="lng">Longitude</label><input class="form-control" id="lng" name="lng" value="<?= e(old($_POST, 'lng')) ?>" inputmode="decimal"><?= field_error($errors, 'lng') ?></div>
            <div class="col-md-3"><button class="btn btn-outline-primary w-100" type="button" id="use-location"><i class="bi bi-crosshair"></i> Use my location</button></div>
        </div>
        <h2 class="h6 text-uppercase text-muted mt-4">Services</h2>
        <div class="row"><?php foreach ($services as $s): ?>
            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="services[]" value="<?= (int) $s['id'] ?>" id="svc<?= (int) $s['id'] ?>" <?= in_array((int) $s['id'], $selectedServices, true) ? 'checked' : '' ?>>
                <label class="form-check-label" for="svc<?= (int) $s['id'] ?>"><?= e($s['name']) ?></label></div></div>
        <?php endforeach; ?></div><?= field_error($errors, 'services') ?>
        <h2 class="h6 text-uppercase text-muted mt-4">Opening hours</h2>
        <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="is_24_7" name="is_24_7" value="1" data-toggle-target="#hours-table" data-toggle-invert <?= !empty($_POST['is_24_7']) ? 'checked' : '' ?>>
            <label class="form-check-label" for="is_24_7">Open 24 hours, 7 days a week</label></div>
        <?php $hoursValues = $_POST['hours'] ?? []; require MUSAWO_ROOT . '/includes/layout/hours_table.php'; ?>
        <?= field_error($errors, 'hours') ?>
        <h2 class="h6 text-uppercase text-muted mt-4">Your Facility Admin account</h2>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="admin_name">Your full name</label><input class="form-control" id="admin_name" name="admin_name" value="<?= e(old($_POST, 'admin_name')) ?>"><?= field_error($errors, 'admin_name') ?></div>
            <div class="col-md-6"><label class="form-label" for="admin_email">Your email (used to sign in)</label><input class="form-control" type="email" id="admin_email" name="admin_email" value="<?= e(old($_POST, 'admin_email')) ?>"><?= field_error($errors, 'admin_email') ?></div>
            <div class="col-md-4"><label class="form-label" for="admin_phone">Your phone</label><input class="form-control" id="admin_phone" name="admin_phone" value="<?= e(old($_POST, 'admin_phone')) ?>"><?= field_error($errors, 'admin_phone') ?></div>
            <div class="col-md-4"><label class="form-label" for="admin_password">Password</label><input class="form-control" type="password" id="admin_password" name="admin_password" autocomplete="new-password"><?= field_error($errors, 'admin_password') ?></div>
            <div class="col-md-4"><label class="form-label" for="admin_password_confirm">Repeat password</label><input class="form-control" type="password" id="admin_password_confirm" name="admin_password_confirm" autocomplete="new-password"><?= field_error($errors, 'admin_password_confirm') ?></div>
        </div>
        <button class="btn btn-primary btn-lg mt-4" type="submit">Submit registration</button>
    </form>
</div></div>
<?php endif; ?>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
