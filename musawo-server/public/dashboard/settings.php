<?php
/**
 * System settings (Super Admin): timeouts, escalation rounds, emergency numbers, SMS and AI switches,
 * maintenance mode, data retention, triage thresholds. Values saved here override .env.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_login();
require_permission('settings.manage');
$defaults = setting_defaults();
$groups = [
    'Routing and escalation' => ['escalation_timeout_seconds', 'critical_escalation_timeout_seconds', 'max_escalation_rounds', 'critical_hospital_preference_km', 'search_radius_km'],
    'Availability and alerts' => ['availability_timeout_hours', 'sms_fallback_delay_seconds', 'sms_enabled', 'ai_triage_enabled'],
    'Numbers shown to students' => ['campus_emergency_number', 'national_emergency_number', 'musawo_sms_number'],
    'Triage thresholds' => ['triage_critical_min_score', 'triage_urgent_min_score', 'triage_moderate_min_score'],
    'System and privacy' => ['maintenance_mode', 'data_retention_days', 'privacy_notice_version'],
];
$limits = [
    'escalation_timeout_seconds' => [15, 900], 'critical_escalation_timeout_seconds' => [15, 600], 'max_escalation_rounds' => [1, 10], 'critical_hospital_preference_km' => [0, 50],
    'search_radius_km' => [1, 500], 'availability_timeout_hours' => [1, 48], 'sms_fallback_delay_seconds' => [5, 600], 'triage_critical_min_score' => [1, 100],
    'triage_urgent_min_score' => [1, 100], 'triage_moderate_min_score' => [1, 100], 'data_retention_days' => [30, 3650],
];
$errors = [];
if (is_post()) {
    require_csrf();
    $values = [];
    foreach ($groups as $keys) {
        foreach ($keys as $key) {
            $type = $defaults[$key][1];
            $raw = $_POST[$key] ?? null;
            if ($type === 'bool') {
                $values[$key] = !empty($raw) && $raw !== '0';
            } elseif ($type === 'int') {
                if (filter_var($raw, FILTER_VALIDATE_INT) === false || $raw < $limits[$key][0] || $raw > $limits[$key][1]) {
                    $errors[$key] = 'Enter a whole number from ' . $limits[$key][0] . ' to ' . $limits[$key][1] . '.';
                } else {
                    $values[$key] = (int) $raw;
                }
            } else {
                $raw = trim((string) $raw);
                if (in_array($key, ['campus_emergency_number', 'musawo_sms_number'], true) && $raw !== '') {
                    $phone = normalize_phone($raw);
                    if ($phone === null && !preg_match('/^\d{3,8}$/', $raw)) {
                        $errors[$key] = 'Enter a phone number such as +256772123456 or a short code.';
                    } else {
                        $raw = $phone ?? $raw;
                    }
                } elseif ($key === 'national_emergency_number' && $raw !== '' && !preg_match('/^\+?\d{3,15}$/', $raw)) {
                    $errors[$key] = 'Enter digits only, for example 112.';
                }
                $values[$key] = mb_substr($raw, 0, 50);
            }
        }
    }
    if (!$errors && !($values['triage_critical_min_score'] > $values['triage_urgent_min_score'] && $values['triage_urgent_min_score'] > $values['triage_moderate_min_score'])) {
        $errors['triage_critical_min_score'] = 'Thresholds must go down: critical > urgent > moderate.';
    }
    if (!$errors) {
        $changed = [];
        foreach ($values as $key => $value) {
            if (setting($key) !== $value) {
                $changed[$key] = ['from' => setting($key), 'to' => $value];
                setting_set($key, $value, (int) $me['id']);
            }
        }
        audit_log('settings.update', 'settings', null, $changed);
        flash('success', $changed ? count($changed) . ' setting(s) saved.' : 'Nothing changed.');
        redirect('/dashboard/settings.php');
    }
}
$status = [
    'Push (FCM)' => fcm_configured(), 'SMS (Africa\'s Talking)' => sms_configured(), 'Email (SMTP)' => mail_configured(),
    'AI endpoint' => (string) env('AI_API_URL', '') !== '' && (string) env('AI_API_KEY', '') !== '',
];
$cronLog = storage_path('logs/cron.log');
$pageTitle = 'Settings';
$activeNav = 'settings';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="card mb-3"><div class="card-header">Service configuration (from .env)</div><div class="card-body d-flex flex-wrap gap-3">
    <?php foreach ($status as $label => $ok): ?><span><i class="bi <?= $ok ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?>"></i> <?= e($label) ?></span><?php endforeach; ?>
    <span class="small text-muted ms-auto">Environment: <?= e(app_env()) ?><?= is_file($cronLog) ? ' &middot; last cron output ' . e(time_ago(date('Y-m-d H:i:s', (int) filemtime($cronLog)))) : '' ?></span>
</div></div>
<?php if ($errors): ?><div class="alert alert-danger">Please correct the highlighted settings.</div><?php endif; ?>
<form method="post" novalidate><?= csrf_field() ?>
<div class="row g-3">
<?php foreach ($groups as $title => $keys): ?>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><?= e($title) ?></div><div class="card-body">
    <?php foreach ($keys as $key): [$def, $type, $desc] = $defaults[$key]; $value = is_post() && isset($_POST[$key]) ? $_POST[$key] : setting($key); ?>
        <div class="mb-3">
        <?php if ($type === 'bool'): ?>
            <div class="form-check form-switch"><input type="hidden" name="<?= e($key) ?>" value="0"><input class="form-check-input" type="checkbox" role="switch" id="<?= e($key) ?>" name="<?= e($key) ?>" value="1" <?= $value && $value !== '0' ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="<?= e($key) ?>"><?= e(humanize($key)) ?></label></div>
        <?php else: ?>
            <label class="form-label fw-semibold" for="<?= e($key) ?>"><?= e(humanize($key)) ?></label>
            <input class="form-control" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e((string) $value) ?>" <?= $type === 'int' ? 'type="number" min="' . $limits[$key][0] . '" max="' . $limits[$key][1] . '"' : '' ?>>
        <?php endif; ?>
            <div class="form-text"><?= e($desc) ?></div><?= field_error($errors, $key) ?>
        </div>
    <?php endforeach; ?>
    </div></div></div>
<?php endforeach; ?>
</div>
<button class="btn btn-primary btn-lg mt-3">Save settings</button>
</form>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
