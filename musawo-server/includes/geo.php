<?php
/**
 * Musawo - geographic helpers (Haversine distance in PHP and in SQL).
 */

const GEO_EARTH_RADIUS_KM = 6371.0088;

/** Great-circle distance in kilometres between two points. */
function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return GEO_EARTH_RADIUS_KM * 2 * asin(min(1.0, sqrt($a)));
}

/**
 * SQL expression for the distance in km from a point to the given columns.
 * It contains three positional placeholders; bind them with haversine_params().
 *
 *   $sql = 'SELECT f.*, ' . haversine_sql('f.lat', 'f.lng') . ' AS distance_km FROM facilities f ORDER BY distance_km';
 *   db_all($sql, haversine_params($lat, $lng));
 *
 * Column names are written into the SQL, so pass only hard-coded identifiers.
 */
function haversine_sql(string $latColumn, string $lngColumn): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $latColumn) || !preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $lngColumn)) {
        throw new InvalidArgumentException('haversine_sql() expects plain column names.');
    }
    return '(' . GEO_EARTH_RADIUS_KM . ' * 2 * ASIN(LEAST(1, SQRT('
        . 'POWER(SIN(RADIANS(' . $latColumn . ' - ?) / 2), 2) + '
        . 'COS(RADIANS(?)) * COS(RADIANS(' . $latColumn . ')) * '
        . 'POWER(SIN(RADIANS(' . $lngColumn . ' - ?) / 2), 2)))))';
}

/** Parameters for one haversine_sql() expression, in placeholder order. */
function haversine_params(float $lat, float $lng): array
{
    return [(string) $lat, (string) $lat, (string) $lng];
}

function valid_lat_lng($lat, $lng): bool
{
    return is_numeric($lat) && is_numeric($lng)
        && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
}

/**
 * Bounding box around a point, used as an index-friendly pre-filter before the
 * exact Haversine calculation. Returns [minLat, maxLat, minLng, maxLng].
 */
function bounding_box(float $lat, float $lng, float $radiusKm): array
{
    $latDelta = rad2deg($radiusKm / GEO_EARTH_RADIUS_KM);
    $cosLat = max(0.01, cos(deg2rad($lat)));
    $lngDelta = rad2deg($radiusKm / (GEO_EARTH_RADIUS_KM * $cosLat));
    return [
        max(-90.0, $lat - $latDelta),
        min(90.0, $lat + $latDelta),
        max(-180.0, $lng - $lngDelta),
        min(180.0, $lng + $lngDelta),
    ];
}

/** "350 m" or "2.4 km". */
function format_distance(?float $km): string
{
    if ($km === null) {
        return '-';
    }
    return $km < 1 ? round($km * 1000 / 10) * 10 . ' m' : number_format($km, 1) . ' km';
}

/** Default map centre: MUST Mbarara campus. */
function default_map_center(): array
{
    return ['lat' => -0.6152, 'lng' => 30.6582];
}
