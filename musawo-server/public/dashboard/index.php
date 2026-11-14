<?php
/**
 * Dashboard home: role-aware KPI cards and charts. All numbers respect the user's scope.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$user = require_login();

$p = [];
$scope = case_scope_where($p);
$activeCases = (int) db_value("SELECT COUNT(*) FROM emergency_cases c WHERE c.status IN ('pending','assigned','en_route','patient_arrived','in_treatment')" . $scope, $p);
$unassigned = (int) db_value("SELECT COUNT(*) FROM emergency_cases c WHERE c.status = 'unassigned_alert'" . $scope, $p);
$avgResponse = db_value("SELECT AVG(TIMESTAMPDIFF(SECOND, c.created_at, c.assigned_at)) FROM emergency_cases c WHERE c.assigned_at IS NOT NULL AND c.created_at >= NOW() - INTERVAL 30 DAY" . $scope, $p);

$dp = [];
$availableDoctors = (int) db_value(
    "SELECT COUNT(*) FROM doctor_profiles d JOIN availability_status a ON a.doctor_id = d.user_id
     WHERE d.verification_status = 'verified' AND a.status IN ('available','on_call')" . scope_where('d.facility_id', $dp),
    $dp
);
$pendingVerifications = null;
if (can('doctor.verify')) {
    $vp = [];
    $pendingVerifications = (int) db_value("SELECT COUNT(*) FROM doctor_profiles d WHERE d.verification_status = 'pending_verification'" . scope_where('d.facility_id', $vp), $vp);
}

// Charts: last 30 days
$days = [];
for ($i = 29; $i >= 0; $i--) {
    $days[date('Y-m-d', strtotime("-$i day"))] = ['count' => 0, 'response' => null];
}
foreach (db_all(
    "SELECT DATE(c.created_at) AS d, COUNT(*) AS n, AVG(TIMESTAMPDIFF(SECOND, c.created_at, c.assigned_at)) AS r
     FROM emergency_cases c WHERE c.created_at >= CURDATE() - INTERVAL 29 DAY" . $scope . ' GROUP BY DATE(c.created_at)', $p) as $row) {
    if (isset($days[$row['d']])) {
        $days[$row['d']] = ['count' => (int) $row['n'], 'response' => $row['r'] !== null ? round((float) $row['r']) : null];
    }
}
$bySeverity = ['critical' => 0, 'urgent' => 0, 'moderate' => 0, 'low' => 0];
foreach (db_all("SELECT c.severity, COUNT(*) AS n FROM emergency_cases c WHERE c.created_at >= CURDATE() - INTERVAL 29 DAY" . $scope . ' GROUP BY c.severity', $p) as $row) {
    $bySeverity[$row['severity']] = (int) $row['n'];
}
$recent = db_all(
    "SELECT c.id, c.case_ref, c.status, c.severity, c.created_at, tc.name AS category_name, f.name AS facility_name
     FROM emergency_cases c JOIN triage_categories tc ON tc.id = c.category_id LEFT JOIN facilities f ON f.id = c.current_facility_id
     WHERE 1 = 1" . $scope . ' ORDER BY c.id DESC LIMIT 8', $p);

$facility = user_facility_id() !== null ? db_one('SELECT id, name, status, status_reason FROM facilities WHERE id = ?', [user_facility_id()]) : null;
$doctor = doctor_profile();

$pageTitle = 'Home';
$activeNav = 'home';
$useCharts = true;
$pageScripts = ['home.js'];
$pageData = [
    'labels'   => array_map(function (string $d): string { return date('d M', strtotime($d)); }, array_keys($days)),
    'counts'   => array_column($days, 'count'),
    'response' => array_column($days, 'response'),
    'severity' => array_values($bySeverity),
];
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<?php if ($facility !== null && $facility['status'] !== 'approved'): ?>
<div class="alert alert-warning"><strong><?= e($facility['name']) ?> is <?= e($facility['status']) ?>.</strong>
    <?= $facility['status'] === 'pending' ? 'A Musawo administrator will review the registration. The facility appears on the map and receives cases only after approval.' : e((string) $facility['status_reason']) ?></div>
<?php endif; ?>
<?php if ($doctor !== null && $doctor['verification_status'] !== 'verified'): ?>
<div class="alert alert-warning"><strong>Your clinician account is <?= e(humanize($doctor['verification_status'])) ?>.</strong>
    You will receive cases after <?= e($doctor['facility_name']) ?> verifies your licence.<?= $doctor['rejection_reason'] ? ' Reason: ' . e($doctor['rejection_reason']) : '' ?></div>
<?php endif; ?>
<?php if ($unassigned > 0): ?>
<div class="alert alert-danger d-flex justify-content-between align-items-center"><span><i class="bi bi-exclamation-octagon me-2"></i><strong><?= $unassigned ?> emergency case(s) have no clinician.</strong> Act now.</span>
    <a class="btn btn-danger btn-sm" href="<?= e(url('/dashboard/cases/board.php')) ?>">Open the board</a></div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl"><div class="card kpi"><div class="kpi-icon"><i class="bi bi-activity"></i></div><div><div class="kpi-value"><?= $activeCases ?></div><div class="kpi-label">Active cases</div></div></div></div>
    <div class="col-6 col-xl"><div class="card kpi"><div class="kpi-icon"><i class="bi bi-stopwatch"></i></div><div><div class="kpi-value"><?= $avgResponse !== null ? e(human_duration((int) round((float) $avgResponse))) : '-' ?></div><div class="kpi-label">Avg. response time (30 days)</div></div></div></div>
    <div class="col-6 col-xl"><div class="card kpi"><div class="kpi-icon"><i class="bi bi-person-check"></i></div><div><div class="kpi-value"><?= $availableDoctors ?></div><div class="kpi-label">Available clinicians</div></div></div></div>
<?php if ($pendingVerifications !== null): ?>
    <div class="col-6 col-xl"><div class="card kpi"><div class="kpi-icon warn"><i class="bi bi-patch-question"></i></div><div><div class="kpi-value"><?= $pendingVerifications ?></div><div class="kpi-label">Pending verifications</div></div></div></div>
<?php endif; ?>
    <div class="col-6 col-xl"><div class="card kpi"><div class="kpi-icon <?= $unassigned > 0 ? 'danger' : '' ?>"><i class="bi bi-exclamation-triangle"></i></div><div><div class="kpi-value"><?= $unassigned ?></div><div class="kpi-label">Unassigned alerts</div></div></div></div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-8"><div class="card"><div class="card-header">Cases per day (last 30 days)</div><div class="card-body"><canvas id="chart-cases" height="110"></canvas></div></div></div>
    <div class="col-lg-4"><div class="card h-100"><div class="card-header">Cases by severity (last 30 days)</div><div class="card-body"><canvas id="chart-severity" height="220"></canvas></div></div></div>
    <div class="col-12"><div class="card"><div class="card-header">Response time trend (seconds from report to acceptance)</div><div class="card-body"><canvas id="chart-response" height="70"></canvas></div></div></div>
</div>

<div class="card"><div class="card-header d-flex justify-content-between"><span>Latest cases</span><a href="<?= e(url('/dashboard/cases/board.php')) ?>">Live board</a></div>
    <div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Case</th><th>Category</th><th>Severity</th><th>Status</th><th>Facility</th><th>Reported</th></tr></thead>
        <tbody>
<?php foreach ($recent as $row): ?>
            <tr><td><a href="<?= e(url('/dashboard/cases/view.php', ['id' => $row['id']])) ?>"><?= e($row['case_ref']) ?></a></td>
                <td><?= e($row['category_name']) ?></td><td><?= severity_badge($row['severity']) ?></td><td><?= case_status_badge($row['status']) ?></td>
                <td><?= e($row['facility_name'] ?? '-') ?></td><td><?= e(fmt_dt($row['created_at'])) ?></td></tr>
<?php endforeach; ?>
<?php if (!$recent): ?><tr><td colspan="6" class="text-center text-muted py-4">No cases yet.</td></tr><?php endif; ?>
        </tbody></table></div>
</div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
