<?php
/**
 * API handlers: emergency cases (student side, plus shared case detail).
 */

/** Load a case or answer 404. */
function api_case_or_404(int $caseId): array
{
    $case = case_find($caseId);
    if ($case === null) {
        json_error('not_found', 'The case was not found.', 404);
    }
    return $case;
}

/** POST /cases (report an emergency; returns triage + matched facility) */
function api_case_create(array $params): void
{
    require_permission('case.create');
    $userId = current_user_id();
    $data = request_data();
    [$clean, $errors] = validate($data, [
        'category_id'         => 'required|int',
        'answers'             => 'required|array',
        'description'         => 'string|max:2000',
        'patient_type'        => 'in:self,other',
        'lat'                 => 'required|lat',
        'lng'                 => 'required|lng',
        'location_source'     => 'in:gps,manual',
        'location_accuracy_m' => 'numeric|min:0|max:100000',
    ]);
    if ($errors) {
        json_validation_error($errors);
    }
    rate_limit_case_create($userId);

    $result = case_create($userId, $clean);
    if (!$result['ok']) {
        json_validation_error($result['errors']);
    }
    $case = $result['case'];
    $view = case_public($case, case_access($case));
    $view['triage'] = [
        'severity'         => $result['triage']['severity'],
        'score'            => $result['triage']['score'],
        'required_service' => $result['triage']['required_service_key'],
        'explanation'      => $result['triage']['explanation']['summary'],
    ];
    json_ok($view, 201);
}

/** GET /cases/mine */
function api_cases_mine(array $params): void
{
    require_permission('case.view_own');
    $userId = current_user_id();
    [$page, $perPage, $offset] = page_params();
    $total = (int) db_value('SELECT COUNT(*) FROM emergency_cases WHERE student_id = ?', [$userId]);
    $rows = db_all(
        'SELECT c.id, c.case_ref, c.status, c.severity, c.created_at, c.closed_at, tc.name AS category_name, f.name AS facility_name
         FROM emergency_cases c
         JOIN triage_categories tc ON tc.id = c.category_id
         LEFT JOIN facilities f ON f.id = c.current_facility_id
         WHERE c.student_id = ? ORDER BY c.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset,
        [$userId]
    );
    json_paginated(array_map(function (array $r): array {
        return [
            'id' => (int) $r['id'], 'case_ref' => $r['case_ref'], 'status' => $r['status'], 'severity' => $r['severity'],
            'category' => $r['category_name'], 'facility' => $r['facility_name'], 'created_at' => $r['created_at'], 'closed_at' => $r['closed_at'],
            'is_open' => !in_array($r['status'], ['closed', 'cancelled'], true),
        ];
    }, $rows), $total, $page, $perPage);
}

/** GET /cases/{id} (the reporting student, a notified or assigned clinician, or an administrator in scope) */
function api_case_get(array $params): void
{
    $case = api_case_or_404((int) $params['id']);
    $access = require_case_access($case);
    if ($access['as'] !== 'student') {
        audit_log('case.view_detail', 'case', (int) $case['id'], ['as' => $access['as'], 'description' => $access['description']], null,
            $case['current_facility_id'] !== null ? (int) $case['current_facility_id'] : null);
        notifications_mark_case_read(current_user_id(), (int) $case['id']);
    }
    $view = case_public($case, $access);
    $view['timeline'] = case_timeline((int) $case['id']);
    json_ok($view);
}

/** POST /cases/{id}/cancel */
function api_case_cancel(array $params): void
{
    require_permission('case.cancel_own');
    $reason = request_data()['reason'] ?? null;
    $result = case_cancel((int) $params['id'], current_user_id(), is_string($reason) ? $reason : null);
    if (!$result['ok']) {
        json_error($result['error'], $result['message'], $result['error'] === 'not_found' ? 404 : 409);
    }
    $case = case_find((int) $params['id']);
    json_ok(case_public($case, case_access($case)));
}

/**
 * GET /cases/{id}/status
 * Lightweight poll used by the tracking screen every 5 seconds. It also runs
 * the escalation check, so a case still moves on if cron is late.
 */
function api_case_status(array $params): void
{
    $caseId = (int) $params['id'];
    $case = db_one('SELECT id, student_id, assigned_doctor_id, current_facility_id, status FROM emergency_cases WHERE id = ?', [$caseId]);
    if ($case === null) {
        json_error('not_found', 'The case was not found.', 404);
    }
    $access = require_case_access($case);
    if ($case['status'] === 'pending') {
        try {
            routing_check_escalation($caseId);
        } catch (Throwable $ex) {
            app_log('error', 'Escalation check from poll failed: ' . $ex->getMessage(), ['case_id' => $caseId]);
        }
    }
    $fresh = case_find($caseId);
    $view = case_public($fresh, ['view' => true, 'description' => false, 'as' => $access['as']]);
    unset($view['triage_summary']);
    $view['timeline'] = case_timeline($caseId);
    $view['server_time'] = now();
    json_ok($view);
}
