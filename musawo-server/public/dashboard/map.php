<?php
/**
 * Maps: all approved facilities with live availability (marker colours as in the app) and,
 * for users who can see cases, a live map of active cases linked to their facility.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_permission('facility.view');
$canCases = can_any(['case.view_all', 'case.view_facility', 'case.view_assigned']);
$facilities = facilities_map_data(null, null);
if (has_global_scope()) {
    foreach (db_all("SELECT id, name, type, lat, lng, status FROM facilities WHERE status <> 'approved'") as $f) {
        $facilities[] = ['id' => (int) $f['id'], 'name' => $f['name'], 'type' => $f['type'], 'lat' => (float) $f['lat'], 'lng' => (float) $f['lng'], 'marker' => 'grey', 'status' => $f['status'],
            'available_doctors' => 0, 'on_call_doctors' => 0, 'is_open' => false, 'emergency_phone' => '', 'services' => []];
    }
}
foreach ($facilities as &$f) {
    $f['url'] = url('/dashboard/facilities/view.php', ['id' => $f['id']]);
    $f['can_open'] = can_access_facility($f['id']) && can_any(['facility.update', 'facility.approve', 'doctor.view']);
}
unset($f);
$pageTitle = 'Map';
$activeNav = 'map';
$useMap = true;
$pageScripts = ['map.js'];
$pageData = ['facilities' => $facilities, 'center' => default_map_center(), 'casesFeed' => $canCases ? url('/dashboard/cases/feed.php', ['map' => 1]) : null, 'sse' => $canCases ? url('/dashboard/sse.php') : null];
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="d-flex flex-wrap gap-3 small mb-2 align-items-center">
    <span><span class="legend-dot" style="background:#16a34a"></span>2+ available</span>
    <span><span class="legend-dot" style="background:#f59e0b"></span>1 available or on call only</span>
    <span><span class="legend-dot" style="background:#94a3b8"></span>Closed / nobody available<?= has_global_scope() ? ' / not approved' : '' ?></span>
<?php if ($canCases): ?>
    <span><span class="legend-dot" style="background:#dc2626"></span>Active case</span>
    <div class="form-check form-switch ms-auto mb-0"><input class="form-check-input" type="checkbox" id="show-cases" checked><label class="form-check-label" for="show-cases">Show live cases</label></div>
<?php endif; ?>
</div>
<div id="map" class="map" style="height:calc(100vh - 200px);min-height:420px"></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
