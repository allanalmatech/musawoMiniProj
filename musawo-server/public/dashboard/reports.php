<?php
/**
 * Reports with filters (date range, facility, severity, status) and CSV export.
 * Facility Admins see only their facility (report.view_facility); Super Admins everything (report.view_all).
 * The CSV contains no free-text descriptions or student identities (data minimisation).
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_any_permission(['report.view_all', 'report.view_facility']);
$global = can('report.view_all') && has_global_scope();

$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-d', strtotime('-29 days'));
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d');
if ($from > $to) { [$from, $to] = [$to, $from]; }
$severity = in_array($_GET['severity'] ?? '', TRIAGE_SEVERITIES, true) ? $_GET['severity'] : '';
$statuses = ['pending', 'assigned', 'en_route', 'patient_arrived', 'in_treatment', 'closed', 'cancelled', 'unassigned_alert'];
$status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
$facilityId = (int) ($_GET['facility_id'] ?? 0);

$where = 'c.created_at >= ? AND c.created_at < ? + INTERVAL 1 DAY';
$params = [$from . ' 00:00:00', $to];
if (!$global) {
    $own = user_facility_id() ?? 0;
    $where .= ' AND (c.current_facility_id = ? OR EXISTS (SELECT 1 FROM case_assignments x WHERE x.case_id = c.id AND x.facility_id = ?))';
    array_push($params, $own, $own);
} elseif ($facilityId > 0) {
    $where .= ' AND c.current_facility_id = ?';
    $params[] = $facilityId;
}
if ($severity !== '') { $where .= ' AND c.severity = ?'; $params[] = $severity; }
if ($status !== '') { $where .= ' AND c.status = ?'; $params[] = $status; }

$select = "SELECT c.id, c.case_ref, c.created_at, c.assigned_at, c.closed_at, c.cancelled_at, c.status, c.severity, c.triage_score, c.patient_type, c.escalation_round,
                  tc.name AS category, s.name AS service, f.name AS facility, d.cadre AS clinician_cadre,
                  TIMESTAMPDIFF(SECOND, c.created_at, c.assigned_at) AS response_seconds
           FROM emergency_cases c JOIN triage_categories tc ON tc.id = c.category_id JOIN services s ON s.id = c.required_service_id
           LEFT JOIN facilities f ON f.id = c.current_facility_id LEFT JOIN doctor_profiles d ON d.user_id = c.assigned_doctor_id
           WHERE $where";

if (($_GET['export'] ?? '') === 'csv') {
    audit_log('report.export', 'report', null, ['from' => $from, 'to' => $to, 'severity' => $severity, 'status' => $status, 'facility_id' => $global ? $facilityId : user_facility_id()]);
    session_write_close();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="musawo-cases-' . $from . '-to-' . $to . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it correctly
    fputcsv($out, ['Case ref', 'Reported', 'Category', 'Severity', 'Triage score', 'Required service', 'Patient', 'Status', 'Facility', 'Clinician cadre', 'Escalation rounds', 'Accepted', 'Response (s)', 'Closed', 'Cancelled']);
    $stmt = db_run($select . ' ORDER BY c.created_at', $params);
    while ($r = $stmt->fetch()) {
        $row = [$r['case_ref'], $r['created_at'], $r['category'], $r['severity'], $r['triage_score'], $r['service'], $r['patient_type'], $r['status'], $r['facility'], $r['clinician_cadre'],
            $r['escalation_round'], $r['assigned_at'], $r['response_seconds'], $r['closed_at'], $r['cancelled_at']];
        // Neutralise spreadsheet formula injection
        fputcsv($out, array_map(function ($v) { $v = (string) $v; return $v !== '' && strpos('=+-@', $v[0]) !== false && !is_numeric($v) ? "'" . $v : $v; }, $row));
    }
    fclose($out);
    exit;
}

$summary = db_one("SELECT COUNT(*) AS total, SUM(c.status = 'closed') AS closed, SUM(c.status = 'unassigned_alert') AS unassigned, SUM(c.status = 'cancelled') AS cancelled,
    AVG(TIMESTAMPDIFF(SECOND, c.created_at, c.assigned_at)) AS avg_response, SUM(c.escalation_round > 1) AS escalated FROM emergency_cases c WHERE $where", $params);
$bySeverity = db_all("SELECT c.severity, COUNT(*) AS n, AVG(TIMESTAMPDIFF(SECOND, c.created_at, c.assigned_at)) AS r FROM emergency_cases c WHERE $where GROUP BY c.severity ORDER BY FIELD(c.severity,'critical','urgent','moderate','low')", $params);
$byCategory = db_all("SELECT tc.name, COUNT(*) AS n FROM emergency_cases c JOIN triage_categories tc ON tc.id = c.category_id WHERE $where GROUP BY tc.id ORDER BY n DESC", $params);
$byFacility = $global ? db_all("SELECT COALESCE(f.name, '(none)') AS name, COUNT(*) AS n, AVG(TIMESTAMPDIFF(SECOND, c.created_at, c.assigned_at)) AS r FROM emergency_cases c LEFT JOIN facilities f ON f.id = c.current_facility_id WHERE $where GROUP BY f.id ORDER BY n DESC", $params) : [];
[$page, $perPage, $offset] = page_params(25);
$rows = db_all($select . " ORDER BY c.created_at DESC LIMIT $perPage OFFSET $offset", $params);
$facilities = $global ? db_all('SELECT id, name FROM facilities ORDER BY name') : [];
$pageTitle = 'Reports';
$activeNav = 'reports';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<form class="card card-body mb-3" method="get"><div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <?php if ($global): ?><div class="col-md-3"><label class="form-label small" for="facility_id">Facility</label><select class="form-select" id="facility_id" name="facility_id"><option value="">All facilities</option>
        <?php foreach ($facilities as $f): ?><option value="<?= (int) $f['id'] ?>" <?= $facilityId === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div class="col-6 col-md-2"><label class="form-label small" for="severity">Severity</label><select class="form-select" id="severity" name="severity"><option value="">All</option>
        <?php foreach (array_reverse(TRIAGE_SEVERITIES) as $s): ?><option value="<?= $s ?>" <?= $severity === $s ? 'selected' : '' ?>><?= humanize($s) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="status">Status</label><select class="form-select" id="status" name="status"><option value="">All</option>
        <?php foreach ($statuses as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= humanize($s) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><button class="btn btn-primary w-100">Apply</button></div>
</div></form>
<div class="d-flex justify-content-end mb-2"><a class="btn btn-outline-primary" href="?<?= e(http_build_query(array_merge($_GET, ['from' => $from, 'to' => $to, 'export' => 'csv']))) ?>"><i class="bi bi-filetype-csv"></i> Export CSV</a></div>
<div class="row g-3 mb-3">
    <?php foreach ([['Total cases', (int) $summary['total']], ['Closed', (int) $summary['closed']], ['Escalated', (int) $summary['escalated']], ['Unassigned alerts', (int) $summary['unassigned']], ['Cancelled', (int) $summary['cancelled']],
        ['Avg. response', $summary['avg_response'] !== null ? human_duration((int) round((float) $summary['avg_response'])) : '-']] as [$l, $v]): ?>
    <div class="col-6 col-md-4 col-xl-2"><div class="card p-3"><div class="kpi-value"><?= e((string) $v) ?></div><div class="kpi-label"><?= e($l) ?></div></div></div>
    <?php endforeach; ?>
</div>
<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="card h-100"><div class="card-header">By severity</div><table class="table table-sm mb-0"><thead><tr><th>Severity</th><th>Cases</th><th>Avg. response</th></tr></thead><tbody>
        <?php foreach ($bySeverity as $r): ?><tr><td><?= severity_badge($r['severity']) ?></td><td><?= (int) $r['n'] ?></td><td><?= $r['r'] !== null ? e(human_duration((int) $r['r'])) : '-' ?></td></tr><?php endforeach; ?></tbody></table></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-header">By category</div><table class="table table-sm mb-0"><tbody>
        <?php foreach ($byCategory as $r): ?><tr><td><?= e($r['name']) ?></td><td class="text-end"><?= (int) $r['n'] ?></td></tr><?php endforeach; ?></tbody></table></div></div>
    <?php if ($global): ?><div class="col-md-4"><div class="card h-100"><div class="card-header">By facility</div><table class="table table-sm mb-0"><thead><tr><th>Facility</th><th>Cases</th><th>Avg. response</th></tr></thead><tbody>
        <?php foreach ($byFacility as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= (int) $r['n'] ?></td><td><?= $r['r'] !== null ? e(human_duration((int) $r['r'])) : '-' ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
</div>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0">
    <thead><tr><th>Case</th><th>Reported</th><th>Category</th><th>Severity</th><th>Status</th><th>Facility</th><th>Rounds</th><th>Response</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><a href="<?= e(url('/dashboard/cases/view.php', ['id' => $r['id']])) ?>"><?= e($r['case_ref']) ?></a></td><td class="small"><?= e(fmt_dt($r['created_at'])) ?></td><td><?= e($r['category']) ?></td>
        <td><?= severity_badge($r['severity']) ?></td><td><?= case_status_badge($r['status']) ?></td><td><?= e($r['facility'] ?? '-') ?></td><td><?= (int) $r['escalation_round'] ?></td><td><?= $r['response_seconds'] !== null ? e(human_duration((int) $r['response_seconds'])) : '-' ?></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">No cases in this period.</td></tr><?php endif; ?>
</tbody></table></div><div class="card-footer bg-white"><?= pagination_links(pagination_meta((int) $summary['total'], $page, $perPage)) ?></div></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
