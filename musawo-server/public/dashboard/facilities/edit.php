<?php
/**
 * Edit a facility's profile, services, hours and live capacity. Facility Admins can edit only their own facility.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
require_login();
require_permission('facility.update');
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
require_facility_access($id);
$f = db_one('SELECT * FROM facilities WHERE id = ?', [$id]);
if ($f === null) {
    abort_page(404, 'Not found', 'The facility was not found.');
}
$services = active_services();
$errors = [];
if (is_post()) {
    require_csrf();
    $section = (string) ($_POST['section'] ?? '');
    if ($section === 'capacity') {
        [$c, $errors] = validate($_POST, ['emergency_unit_open' => 'bool', 'beds_available' => 'int|min:0|max:5000', 'ambulance_available' => 'bool']);
        if (!$errors) {
            facility_update_capacity($id, $c['emergency_unit_open'], $c['beds_available'], $c['ambulance_available']);
            audit_log('facility.capacity', 'facility', $id, $c, null, $id);
            flash('success', 'Capacity updated.');
            redirect('/dashboard/facilities/view.php', ['id' => $id]);
        }
    } else {
        $rules = facility_rules();
        [$c, $errors] = validate($_POST, $rules);
        if (!$errors && db_value('SELECT 1 FROM facilities WHERE licence_number = ? AND id <> ?', [$c['licence_number'], $id])) {
            $errors['licence_number'] = 'Another facility uses this licence number.';
        }
        if (!clean_id_list($_POST['services'] ?? [])) {
            $errors['services'] = 'Choose at least one service.';
        }
        $hourRows = [];
        if (!$errors && !$c['is_24_7']) {
            [$hourRows, $hoursError] = facility_hours_from_input($_POST['hours'] ?? []);
            if ($hoursError !== null) {
                $errors['hours'] = $hoursError;
            }
        }
        if (!$errors) {
            db_transaction(function () use ($id, $c, $hourRows) {
                db_run('UPDATE facilities SET name = ?, type = ?, licence_number = ?, district = ?, address = ?, lat = ?, lng = ?, emergency_phone = ?, email = ?, is_24_7 = ? WHERE id = ?',
                    [$c['name'], $c['type'], $c['licence_number'], $c['district'], $c['address'], (string) $c['lat'], (string) $c['lng'], $c['emergency_phone'], $c['email'], $c['is_24_7'] ? 1 : 0, $id]);
                facility_save_services($id, $_POST['services'] ?? []);
                facility_save_hours($id, $c['is_24_7'] ? [] : $hourRows);
            });
            audit_log('facility.update', 'facility', $id, ['name' => $c['name']], null, $id);
            flash('success', 'Facility profile saved.');
            redirect('/dashboard/facilities/view.php', ['id' => $id]);
        }
    }
}
$values = is_post() && ($_POST['section'] ?? '') === 'profile' ? $_POST : $f;
$selected = is_post() && ($_POST['section'] ?? '') === 'profile' ? clean_id_list($_POST['services'] ?? []) : array_map('intval', db_column('SELECT service_id FROM facility_services WHERE facility_id = ?', [$id]));
$hoursValues = $_POST['hours'] ?? [];
if (!$hoursValues) {
    foreach (facility_hours_map($id) as $d => $h) {
        $hoursValues[$d] = ['closed' => (int) $h['is_closed'], 'opens' => (string) $h['opens_at'], 'closes' => (string) $h['closes_at']];
    }
}
$pageTitle = 'Edit ' . $f['name'];
$activeNav = 'facilities';
$useMap = true;
$pageScripts = ['map-picker.js'];
$pageData = ['center' => ['lat' => (float) $f['lat'], 'lng' => (float) $f['lng']]];
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="card mb-3"><div class="card-header">Capacity now (shown to students and used for routing)</div><div class="card-body">
    <form method="post" class="row g-3 align-items-end" novalidate>
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="section" value="capacity">
        <div class="col-sm-4"><div class="form-check form-switch"><input type="hidden" name="emergency_unit_open" value="0"><input class="form-check-input" type="checkbox" role="switch" id="euo" name="emergency_unit_open" value="1" <?= (int) $f['emergency_unit_open'] ? 'checked' : '' ?>><label class="form-check-label" for="euo">Emergency unit open</label></div></div>
        <div class="col-sm-3"><label class="form-label" for="beds">Beds available</label><input class="form-control" id="beds" name="beds_available" type="number" min="0" value="<?= e((string) $f['beds_available']) ?>"><?= field_error($errors, 'beds_available') ?></div>
        <div class="col-sm-3"><div class="form-check form-switch"><input type="hidden" name="ambulance_available" value="0"><input class="form-check-input" type="checkbox" role="switch" id="amb" name="ambulance_available" value="1" <?= (int) $f['ambulance_available'] ? 'checked' : '' ?>><label class="form-check-label" for="amb">Ambulance available</label></div></div>
        <div class="col-sm-2"><button class="btn btn-primary w-100">Update</button></div>
    </form>
</div></div>
<div class="card"><div class="card-header">Profile</div><div class="card-body">
    <?php if ($errors && ($_POST['section'] ?? '') === 'profile'): ?><div class="alert alert-danger">Please correct the highlighted fields.</div><?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="section" value="profile">
        <div class="row g-3">
            <div class="col-md-8"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" value="<?= e(old($values, 'name')) ?>"><?= field_error($errors, 'name') ?></div>
            <div class="col-md-4"><label class="form-label" for="type">Type</label><select class="form-select" id="type" name="type"><?php foreach (FACILITY_TYPES as $t): ?><option value="<?= $t ?>" <?= old($values, 'type') === $t ? 'selected' : '' ?>><?= humanize($t) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4"><label class="form-label" for="licence_number">Licence number</label><input class="form-control" id="licence_number" name="licence_number" value="<?= e(old($values, 'licence_number')) ?>"><?= field_error($errors, 'licence_number') ?></div>
            <div class="col-md-4"><label class="form-label" for="district">District</label><input class="form-control" id="district" name="district" value="<?= e(old($values, 'district')) ?>"><?= field_error($errors, 'district') ?></div>
            <div class="col-md-4"><label class="form-label" for="emergency_phone">Emergency phone</label><input class="form-control" id="emergency_phone" name="emergency_phone" value="<?= e(old($values, 'emergency_phone')) ?>"><?= field_error($errors, 'emergency_phone') ?></div>
            <div class="col-md-8"><label class="form-label" for="address">Address</label><input class="form-control" id="address" name="address" value="<?= e(old($values, 'address')) ?>"><?= field_error($errors, 'address') ?></div>
            <div class="col-md-4"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" value="<?= e(old($values, 'email')) ?>"><?= field_error($errors, 'email') ?></div>
        </div>
        <div id="picker-map" class="map map-sm my-3"></div>
        <div class="row g-2 align-items-end mb-3">
            <div class="col-6 col-md-3"><label class="form-label" for="lat">Latitude</label><input class="form-control" id="lat" name="lat" value="<?= e(old($values, 'lat')) ?>"><?= field_error($errors, 'lat') ?></div>
            <div class="col-6 col-md-3"><label class="form-label" for="lng">Longitude</label><input class="form-control" id="lng" name="lng" value="<?= e(old($values, 'lng')) ?>"><?= field_error($errors, 'lng') ?></div>
            <div class="col-md-3"><button class="btn btn-outline-primary w-100" type="button" id="use-location"><i class="bi bi-crosshair"></i> Use my location</button></div>
        </div>
        <h2 class="h6 text-uppercase text-muted">Services</h2>
        <div class="row mb-2"><?php foreach ($services as $s): ?><div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="services[]" value="<?= (int) $s['id'] ?>" id="s<?= (int) $s['id'] ?>" <?= in_array((int) $s['id'], $selected, true) ? 'checked' : '' ?>><label class="form-check-label" for="s<?= (int) $s['id'] ?>"><?= e($s['name']) ?></label></div></div><?php endforeach; ?></div>
        <?= field_error($errors, 'services') ?>
        <h2 class="h6 text-uppercase text-muted mt-3">Opening hours</h2>
        <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="is_24_7" name="is_24_7" value="1" data-toggle-target="#hours-table" data-toggle-invert <?= !empty($values['is_24_7']) ? 'checked' : '' ?>><label class="form-check-label" for="is_24_7">Open 24/7</label></div>
        <?php require MUSAWO_ROOT . '/includes/layout/hours_table.php'; ?>
        <?= field_error($errors, 'hours') ?>
        <div class="mt-3"><button class="btn btn-primary">Save profile</button> <a class="btn btn-outline-secondary" href="<?= e(url('/dashboard/facilities/view.php', ['id' => $id])) ?>">Cancel</a></div>
    </form>
</div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
