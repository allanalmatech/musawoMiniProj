<?php
/**
 * Availability.
 *   Clinicians: one-click status, weekly shifts, heartbeat (POST action=heartbeat from app.js).
 *   Admins (availability.view): live availability of the clinicians in scope.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_login();
require_any_permission(['availability.update_own', 'availability.view']);
$meId = (int) $me['id'];
$isDoctor = can('availability.update_own') && is_verified_doctor($meId);
$wantsJson = strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'heartbeat') {
        if ($isDoctor) {
            availability_heartbeat($meId);
        }
        json_ok(['ok' => true, 'availability' => $isDoctor ? availability_public($meId) : null]);
    }
    if (!$isDoctor) {
        abort_page(403, 'Verification required', 'Only verified clinicians can change availability.');
    }
    if ($action === 'status') {
        $status = (string) ($_POST['status'] ?? '');
        $active = db_value("SELECT case_ref FROM emergency_cases WHERE assigned_doctor_id = ? AND status IN ('assigned','en_route','patient_arrived','in_treatment') LIMIT 1", [$meId]);
        if (!in_array($status, AVAILABILITY_MANUAL_STATUSES, true)) {
            flash('error', 'Choose a valid status.');
        } elseif ($active !== null) {
            flash('error', 'You are handling case ' . $active . '. Close it before changing your availability.');
        } else {
            availability_set($meId, $status, 'manual', $meId);
            flash('success', 'You are now ' . humanize($status) . '.');
        }
    } elseif ($action === 'shifts') {
        $submitted = [];
        foreach ((array) ($_POST['shifts'] ?? []) as $row) {
            if (is_array($row) && !empty($row['weekday']) && ($row['starts_at'] ?? '') !== '' && ($row['ends_at'] ?? '') !== '') {
                $submitted[] = ['weekday' => $row['weekday'], 'starts_at' => $row['starts_at'], 'ends_at' => $row['ends_at'], 'is_active' => !empty($row['is_active'])];
            }
        }
        [$clean, $error] = doctor_shifts_validate($submitted);
        if ($error !== null) {
            flash('error', $error);
        } else {
            doctor_shifts_replace($meId, $clean);
            flash('success', 'Your weekly shifts were saved.');
        }
    }
    redirect('/dashboard/availability.php');
}

$overview = [];
if (can('availability.view')) {
    $p = [];
    $overview = db_all(
        "SELECT u.id, u.full_name, d.cadre, f.name AS facility_name, a.status, a.source, a.last_heartbeat_at, a.updated_at
         FROM doctor_profiles d JOIN users u ON u.id = d.user_id JOIN facilities f ON f.id = d.facility_id LEFT JOIN availability_status a ON a.doctor_id = d.user_id
         WHERE d.verification_status = 'verified' AND u.status = 'active'" . scope_where('d.facility_id', $p) . "
         ORDER BY FIELD(a.status,'available','on_call','busy','unknown','off_duty'), f.name, u.full_name", $p);
}
$mine = $isDoctor ? availability_public($meId) : null;
$shifts = $isDoctor ? doctor_shifts_get($meId) : [];
$pageTitle = $isDoctor ? 'My availability' : 'Availability';
$activeNav = 'availability';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<?php if (can('availability.update_own') && !$isDoctor): ?>
<div class="alert alert-warning">Your clinician account is not verified yet. You can set your availability after your facility verifies you.</div>
<?php endif; ?>
<?php if ($isDoctor): ?>
<div class="card mb-3"><div class="card-header d-flex justify-content-between flex-wrap"><span>My status: <?= availability_badge($mine['status']) ?></span>
    <span class="small text-muted"><?= $mine['expires_at'] ? 'Expires to Unknown at ' . e(fmt_dt($mine['expires_at'], 'H:i')) . ' without activity' : '' ?></span></div>
    <div class="card-body">
        <?php if ($mine['status'] === 'unknown'): ?><div class="alert alert-warning">Your status became Unknown because Musawo did not hear from you for <?= (int) $mine['timeout_hours'] ?> hours. Confirm your availability below.</div><?php endif; ?>
        <?php if ($mine['status'] === 'busy'): ?><div class="alert alert-info">You are busy with a case. Your status returns automatically when you close it.</div><?php endif; ?>
        <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="status">
            <?php foreach (['available' => ['success', 'bi-check-circle', 'Available'], 'on_call' => ['info', 'bi-telephone', 'On call'], 'off_duty' => ['secondary', 'bi-moon', 'Off duty']] as $key => [$color, $icon, $label]): ?>
            <div class="col-sm-4"><button class="btn btn-<?= $mine['status'] === $key ? '' : 'outline-' ?><?= $color ?> w-100 status-btn" name="status" value="<?= $key ?>" <?= $mine['status'] === 'busy' ? 'disabled' : '' ?>><i class="bi <?= $icon ?> me-1"></i><?= $label ?></button></div>
            <?php endforeach; ?>
        </form>
        <p class="small text-muted mt-2 mb-0">Available and On call clinicians receive emergency alerts (Available first). Keep this page or the app open: it confirms you are still there every 10 minutes.</p>
    </div></div>
<div class="card mb-3"><div class="card-header">Weekly shifts (optional)</div><div class="card-body">
    <p class="small text-muted">At the start of a shift you become Available and at the end Off duty, unless you changed your status yourself during that shift. An end time earlier than the start time means an overnight shift.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="shifts">
        <div class="table-responsive"><table class="table table-sm align-middle" style="max-width:640px"><thead><tr><th>Day</th><th>Starts</th><th>Ends</th><th>Active</th></tr></thead><tbody>
        <?php $rows = array_merge($shifts, array_fill(0, max(2, 7 - count($shifts)), ['weekday' => '', 'starts_at' => '', 'ends_at' => '', 'is_active' => true]));
        foreach ($rows as $i => $s): ?>
            <tr><td><select class="form-select form-select-sm" name="shifts[<?= $i ?>][weekday]"><option value="">-</option><?php foreach (weekday_names() as $d => $n): ?><option value="<?= $d ?>" <?= (string) $s['weekday'] === (string) $d ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></td>
                <td><input class="form-control form-control-sm" type="time" name="shifts[<?= $i ?>][starts_at]" value="<?= e($s['starts_at']) ?>"></td>
                <td><input class="form-control form-control-sm" type="time" name="shifts[<?= $i ?>][ends_at]" value="<?= e($s['ends_at']) ?>"></td>
                <td><input class="form-check-input" type="checkbox" name="shifts[<?= $i ?>][is_active]" value="1" <?= $s['is_active'] ? 'checked' : '' ?>></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <button class="btn btn-primary">Save shifts</button>
    </form>
</div></div>
<?php endif; ?>
<?php if (can('availability.view')): ?>
<div class="card"><div class="card-header">Clinician availability<?= has_global_scope() ? '' : ' at my facility' ?></div><div class="table-responsive"><table class="table table-sm table-hover mb-0">
    <thead><tr><th>Clinician</th><th>Cadre</th><?php if (has_global_scope()): ?><th>Facility</th><?php endif; ?><th>Status</th><th>Set by</th><th>Last heartbeat</th></tr></thead><tbody>
<?php foreach ($overview as $o): ?>
    <tr><td><?= can('doctor.view') ? '<a href="' . e(url('/dashboard/doctors/view.php', ['id' => $o['id']])) . '">' . e($o['full_name']) . '</a>' : e($o['full_name']) ?></td><td><?= e(humanize($o['cadre'])) ?></td>
        <?php if (has_global_scope()): ?><td><?= e($o['facility_name']) ?></td><?php endif; ?><td><?= availability_badge($o['status'] ?? 'off_duty') ?></td><td class="small"><?= e(humanize((string) $o['source'])) ?></td><td class="small"><?= e(time_ago($o['last_heartbeat_at'])) ?></td></tr>
<?php endforeach; ?>
<?php if (!$overview): ?><tr><td colspan="6" class="text-center text-muted py-3">No verified clinicians.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
