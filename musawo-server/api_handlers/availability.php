<?php
/**
 * API handlers: a clinician's own availability and weekly shifts.
 * Only verified clinicians can use these endpoints.
 */

/** GET /doctor/availability */
function api_availability_get(array $params): void
{
    require_permission('availability.update_own');
    $profile = require_verified_doctor();
    $userId = current_user_id();
    $facility = db_one('SELECT id, name, emergency_unit_open, beds_available, ambulance_available FROM facilities WHERE id = ?', [(int) $profile['facility_id']]);
    $data = availability_public($userId);
    $data['facility'] = [
        'id'                  => (int) $facility['id'],
        'name'                => $facility['name'],
        'emergency_unit_open' => (int) $facility['emergency_unit_open'] === 1,
        'beds_available'      => $facility['beds_available'] !== null ? (int) $facility['beds_available'] : null,
        'ambulance_available' => (int) $facility['ambulance_available'] === 1,
    ];
    json_ok($data);
}

/** PUT /doctor/availability {"status": "available" | "on_call" | "off_duty"} */
function api_availability_set(array $params): void
{
    require_permission('availability.update_own');
    require_verified_doctor();
    $userId = current_user_id();
    [$clean, $errors] = validate(request_data(), ['status' => 'required|in:' . implode(',', AVAILABILITY_MANUAL_STATUSES)]);
    if ($errors) {
        json_validation_error($errors);
    }
    $activeCase = db_value(
        'SELECT case_ref FROM emergency_cases WHERE assigned_doctor_id = ? AND status IN (\'assigned\', \'en_route\', \'patient_arrived\', \'in_treatment\') LIMIT 1',
        [$userId]
    );
    if ($activeCase !== null) {
        json_error('has_active_case', 'You are handling case ' . $activeCase . '. Close it before changing your availability.', 409);
    }
    availability_set($userId, $clean['status'], 'manual', $userId);
    json_ok(availability_public($userId));
}

/** GET /doctor/shifts */
function api_shifts_get(array $params): void
{
    require_permission('availability.update_own');
    require_verified_doctor();
    json_ok(['shifts' => doctor_shifts_get(current_user_id())]);
}

/** PUT /doctor/shifts {"shifts": [{"weekday": 1, "starts_at": "08:00", "ends_at": "17:00", "is_active": true}, ...]} (replaces the schedule) */
function api_shifts_set(array $params): void
{
    require_permission('availability.update_own');
    require_verified_doctor();
    [$clean, $error] = doctor_shifts_validate(request_data()['shifts'] ?? null);
    if ($error !== null) {
        json_validation_error(['shifts' => $error]);
    }
    doctor_shifts_replace(current_user_id(), $clean);
    json_ok(['shifts' => doctor_shifts_get(current_user_id())]);
}
