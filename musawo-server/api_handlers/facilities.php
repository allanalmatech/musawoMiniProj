<?php
/**
 * API handlers: public facility data for the map. Only facility-level
 * information is exposed: clinician counts, never names, phones or locations.
 */

/** GET /facilities?lat=&lng=&service=&radius_km= */
function api_facilities_list(array $params): void
{
    $lat = $_GET['lat'] ?? null;
    $lng = $_GET['lng'] ?? null;
    if (($lat !== null || $lng !== null) && !valid_lat_lng($lat, $lng)) {
        json_validation_error(['lat' => 'Send both lat and lng as valid coordinates.']);
    }
    $service = isset($_GET['service']) && is_string($_GET['service']) ? trim($_GET['service']) : null;
    if ($service !== null && $service !== '' && service_id_by_key($service) === null) {
        json_validation_error(['service' => 'Unknown service.']);
    }
    $radius = isset($_GET['radius_km']) && is_numeric($_GET['radius_km']) ? min(500.0, max(0.1, (float) $_GET['radius_km'])) : null;

    $all = facilities_map_data($lat !== null ? (float) $lat : null, $lng !== null ? (float) $lng : null, $service, $radius);
    [$page, $perPage, $offset] = page_params(100, 200);
    json_paginated(array_slice($all, $offset, $perPage), count($all), $page, $perPage);
}

/** GET /facilities/{id} */
function api_facility_get(array $params): void
{
    $id = (int) $params['id'];
    $lat = isset($_GET['lat']) && valid_lat_lng($_GET['lat'], $_GET['lng'] ?? null) ? (float) $_GET['lat'] : null;
    $lng = $lat !== null ? (float) $_GET['lng'] : null;
    $facility = null;
    foreach (facilities_map_data($lat, $lng) as $row) {
        if ($row['id'] === $id) {
            $facility = $row;
            break;
        }
    }
    if ($facility === null) {
        json_error('not_found', 'The facility was not found.', 404);
    }
    $names = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    $hours = [];
    foreach (facility_hours_map($id) as $weekday => $row) {
        $hours[] = [
            'weekday'   => $weekday,
            'day'       => $names[$weekday],
            'is_closed' => (int) $row['is_closed'] === 1,
            'opens_at'  => $row['opens_at'] !== null ? substr($row['opens_at'], 0, 5) : null,
            'closes_at' => $row['closes_at'] !== null ? substr($row['closes_at'], 0, 5) : null,
        ];
    }
    usort($hours, function (array $a, array $b): int {
        return $a['weekday'] <=> $b['weekday'];
    });
    $facility['hours'] = $hours;
    json_ok($facility);
}

/** GET /facilities/approved-list?q= (for the doctor sign-up dropdown) */
function api_facilities_approved(array $params): void
{
    $q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
    $where = 'status = \'approved\'';
    $args = [];
    if ($q !== '') {
        $where .= ' AND name LIKE ?';
        $args[] = '%' . addcslashes($q, '%_\\') . '%';
    }
    [$page, $perPage, $offset] = page_params(200, 500);
    $total = (int) db_value('SELECT COUNT(*) FROM facilities WHERE ' . $where, $args);
    $rows = db_all('SELECT id, name, type, district FROM facilities WHERE ' . $where . ' ORDER BY name LIMIT ' . $perPage . ' OFFSET ' . $offset, $args);
    json_paginated(array_map(function (array $r): array {
        return ['id' => (int) $r['id'], 'name' => $r['name'], 'type' => $r['type'], 'district' => $r['district']];
    }, $rows), $total, $page, $perPage);
}

/** GET /services */
function api_services(array $params): void
{
    json_ok(array_map(function (array $s): array {
        return ['id' => (int) $s['id'], 'key' => $s['service_key'], 'name' => $s['name']];
    }, active_services()));
}
