<?php
/**
 * API handlers: a clinician's cases (incoming alerts, active case, history)
 * and the accept / decline / status actions.
 */

/** Short case row for the clinician's lists. No free text, no student identity. */
function api_doctor_case_row(array $r): array
{
    return [
        'id'           => (int) $r['id'],
        'case_ref'     => $r['case_ref'],
        'status'       => $r['status'],
        'severity'     => $r['severity'],
        'category'     => $r['category_name'],
        'patient_type' => $r['patient_type'],
        'lat'          => (float) $r['lat'],
        'lng'          => (float) $r['lng'],
        'distance_km'  => round(haversine_km((float) $r['lat'], (float) $r['lng'], (float) $r['facility_lat'], (float) $r['facility_lng']), 2),
        'my_response'  => $r['response'] ?? null,
        'respond_by'   => (($r['response'] ?? null) === 'pending' && $r['status'] === 'pending' && $r['round_started_at'] !== null)
            ? date('Y-m-d H:i:s', strtotime($r['round_started_at']) + routing_timeout_seconds($r['severity'])) : null,
        'created_at'   => $r['created_at'],
        'assigned_at'  => $r['assigned_at'],
        'closed_at'    => $r['closed_at'],
    ];
}

/** GET /doctor/cases?status=incoming|active|history (no status: all three groups) */
function api_doctor_cases(array $params): void
{
    require_permission('case.accept');
    $profile = require_verified_doctor();
    $userId = current_user_id();
    $facilityId = (int) $profile['facility_id'];
    $status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
    if (!in_array($status, ['', 'incoming', 'active', 'history'], true)) {
        json_validation_error(['status' => 'Use incoming, active or history.']);
    }
    $select = 'SELECT c.id, c.case_ref, c.status, c.severity, c.patient_type, c.lat, c.lng, c.round_started_at, c.created_at, c.assigned_at, c.closed_at,
                      tc.name AS category_name, f.lat AS facility_lat, f.lng AS facility_lng';
    $from = ' FROM emergency_cases c JOIN triage_categories tc ON tc.id = c.category_id JOIN facilities f ON f.id = ?';

    $incoming = function () use ($select, $from, $userId, $facilityId): array {
        return array_map('api_doctor_case_row', db_all(
            $select . ', a.response' . $from . '
             JOIN case_assignments a ON a.case_id = c.id AND a.doctor_id = ? AND a.response = \'pending\' AND a.round = c.escalation_round
             WHERE c.status = \'pending\'
             ORDER BY FIELD(c.severity, \'critical\', \'urgent\', \'moderate\', \'low\'), c.id',
            [$facilityId, $userId]
        ));
    };
    $active = function () use ($select, $from, $userId, $facilityId): array {
        return array_map('api_doctor_case_row', db_all(
            $select . ', \'accepted\' AS response' . $from . '
             WHERE c.assigned_doctor_id = ? AND c.status IN (\'assigned\', \'en_route\', \'patient_arrived\', \'in_treatment\') ORDER BY c.id DESC',
            [$facilityId, $userId]
        ));
    };
    $history = function (int $limit, int $offset) use ($select, $from, $userId, $facilityId): array {
        return array_map('api_doctor_case_row', db_all(
            $select . ', \'accepted\' AS response' . $from . '
             WHERE c.assigned_doctor_id = ? AND c.status = \'closed\' ORDER BY c.closed_at DESC, c.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
            [$facilityId, $userId]
        ));
    };
    $historyTotal = (int) db_value('SELECT COUNT(*) FROM emergency_cases WHERE assigned_doctor_id = ? AND status = \'closed\'', [$userId]);
    [$page, $perPage, $offset] = page_params();

    if ($status === 'incoming') {
        $items = $incoming();
        json_paginated(array_slice($items, $offset, $perPage), count($items), $page, $perPage);
    }
    if ($status === 'active') {
        $items = $active();
        json_paginated(array_slice($items, $offset, $perPage), count($items), $page, $perPage);
    }
    if ($status === 'history') {
        json_paginated($history($perPage, $offset), $historyTotal, $page, $perPage);
    }
    json_ok([
        'incoming' => $incoming(),
        'active'   => $active(),
        'history'  => ['items' => $history($perPage, $offset), 'pagination' => pagination_meta($historyTotal, $page, $perPage)],
    ]);
}

/** POST /doctor/cases/{id}/accept */
function api_doctor_accept(array $params): void
{
    require_permission('case.accept');
    require_verified_doctor();
    $result = case_accept((int) $params['id'], current_user_id());
    if (!$result['ok']) {
        json_error($result['error'], $result['message'], $result['error'] === 'not_notified' ? 404 : 409);
    }
    $view = case_public($result['case'], case_access($result['case']));
    $view['timeline'] = case_timeline((int) $result['case']['id']);
    json_ok($view);
}

/** POST /doctor/cases/{id}/decline {"reason": "optional"} */
function api_doctor_decline(array $params): void
{
    require_permission('case.accept');
    require_verified_doctor();
    $reason = request_data()['reason'] ?? null;
    $result = case_decline((int) $params['id'], current_user_id(), is_string($reason) ? $reason : null);
    if (!$result['ok']) {
        json_error($result['error'], $result['message'], 404);
    }
    json_ok(['declined' => true, 'escalated' => $result['escalated']]);
}

/** POST /doctor/cases/{id}/status {"status": "en_route" | "patient_arrived" | "in_treatment" | "closed", "notes": "optional"} */
function api_doctor_case_status(array $params): void
{
    require_permission('case.update_status');
    require_verified_doctor();
    [$clean, $errors] = validate(request_data(), [
        'status' => 'required|in:en_route,patient_arrived,in_treatment,closed',
        'notes'  => 'string|max:5000',
    ]);
    if ($errors) {
        json_validation_error($errors);
    }
    $result = case_update_status((int) $params['id'], current_user_id(), $clean['status'], $clean['notes']);
    if (!$result['ok']) {
        json_error($result['error'], $result['message'], $result['error'] === 'not_assigned' ? 404 : 409);
    }
    $view = case_public($result['case'], case_access($result['case']));
    $view['timeline'] = case_timeline((int) $result['case']['id']);
    json_ok($view);
}
