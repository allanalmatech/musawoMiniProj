<?php
/** Haversine distance (PHP and SQL) and facility ranking, including the critical hospital preference. */
$kmPhp = haversine_km(-0.6152, 30.6582, -0.5853, 30.6079);
$kmSql = (float) db_value('SELECT ' . haversine_sql('lat', 'lng') . ' FROM facilities WHERE id = 4', haversine_params(-0.6152, 30.6582));
t(abs($kmPhp - 6.51) < 0.02, 'MUST campus to Kihumuro ≈ 6.51 km (' . round($kmPhp, 3) . ')');
t(abs($kmPhp - $kmSql) < 0.001, 'SQL Haversine matches PHP');
t(haversine_km(0, 0, 0, 0) === 0.0 && abs(haversine_km(0, 0, 0, 1) - 111.195) < 0.01, 'one degree of longitude at the equator ≈ 111.2 km');

make_routing_predictable();
$ids = function (array $rows): array {
    return array_map(function ($r) { return (int) $r['id']; }, $rows);
};
$trauma = (int) service_id_by_key('trauma');
$maternity = (int) service_id_by_key('maternity');
$dental = (int) service_id_by_key('dental');
$general = (int) service_id_by_key('general');

t($ids(routing_candidates(-0.6152, 30.6582, $trauma, 'urgent')) === [1, 4], 'trauma near campus: F1 then F4, nearest first');
t($ids(routing_candidates(-0.6050, 30.6735, $maternity, 'urgent')) === [2, 1], 'maternity near Kakoba: the nearer health centre first');
t($ids(routing_candidates(-0.6050, 30.6735, $maternity, 'critical')) === [1, 2], 'critical: hospital within 3 km beats the nearer health centre');
setting_set('critical_hospital_preference_km', 1);
t($ids(routing_candidates(-0.6050, 30.6735, $maternity, 'critical')) === [2, 1], 'preference distance is configurable (1 km: no preference)');
setting_set('critical_hospital_preference_km', 3);

t($ids(routing_candidates(-0.6152, 30.6582, $dental, 'urgent')) === [3], 'only facilities offering the service');
t($ids(routing_candidates(-0.6152, 30.6582, $trauma, 'urgent', [1])) === [4], 'already-tried facilities are excluded');
db_run('DELETE FROM facility_services WHERE service_id = ?', [$dental]);
t($ids(routing_candidates(-0.6152, 30.6582, $dental, 'urgent')) === [1, 2, 3, 4], 'nobody offers the service: fall back to general');

db_run("UPDATE availability_status SET status = 'off_duty' WHERE doctor_id = 9");
t(!in_array(2, $ids(routing_candidates(-0.6152, 30.6582, $general, 'urgent')), true), 'facility with no available or on-call clinician is skipped');
db_run("UPDATE facilities SET emergency_unit_open = 0 WHERE id = 1");
t(!in_array(1, $ids(routing_candidates(-0.6152, 30.6582, $general, 'urgent')), true), 'closed emergency unit is skipped');
db_run("UPDATE facilities SET emergency_unit_open = 1, status = 'suspended' WHERE id = 1");
t(!in_array(1, $ids(routing_candidates(-0.6152, 30.6582, $general, 'urgent')), true), 'non-approved facility is skipped');
db_run("UPDATE facilities SET status = 'approved' WHERE id = 1");

// Opening hours (not 24/7)
$f3 = ['id' => 3, 'is_24_7' => 0];
t(facility_is_open($f3, strtotime('2026-11-11 10:00')) && !facility_is_open($f3, strtotime('2026-11-11 19:00')), 'weekday hours respected');
t(!facility_is_open($f3, strtotime('2026-11-15 10:00')), 'closed on Sunday');
db_run("UPDATE facility_hours SET opens_at = '20:00', closes_at = '06:00' WHERE facility_id = 2 AND weekday = 5");
$f2 = ['id' => 2, 'is_24_7' => 0];
t(facility_is_open($f2, strtotime('2026-11-13 23:00')) && facility_is_open($f2, strtotime('2026-11-14 05:00')) && !facility_is_open($f2, strtotime('2026-11-13 12:00')), 'overnight opening hours');

// Unverified, suspended clinicians are never eligible
$eligible = function (int $f): array {
    return array_map(function ($d) { return (int) $d['doctor_id']; }, routing_eligible_doctors($f));
};
db_run("UPDATE availability_status SET status = 'available' WHERE doctor_id = 14");
t(!in_array(14, $eligible(1), true), 'pending clinician is never eligible even when available');
db_run("UPDATE doctor_profiles SET verification_status = 'suspended' WHERE user_id = 7");
t(!in_array(7, $eligible(1), true), 'suspended clinician is not eligible');
t($eligible(1) === [6, 8], 'available clinicians first, then on call');

// Map markers
make_routing_predictable();
$byId = [];
foreach (facilities_map_data(-0.6152, 30.6582) as $f) {
    $byId[$f['id']] = $f;
}
t($byId[1]['marker'] === 'amber' && $byId[2]['marker'] === 'amber' && $byId[3]['marker'] === 'amber', 'one available or on-call only -> amber');
db_run("UPDATE doctor_profiles SET verification_status = 'verified' WHERE user_id = 7");
$byId = [];
foreach (facilities_map_data(-0.6152, 30.6582) as $f) {
    $byId[$f['id']] = $f;
}
t($byId[1]['marker'] === 'green' && $byId[1]['available_doctors'] === 2, 'two available -> green');
t(strpos(json_encode($byId), 'DEMO Dr') === false && strpos(json_encode($byId), '+2567000000') === false, 'map data has no clinician names or personal phones');
