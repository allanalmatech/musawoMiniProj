<?php
/**
 * Musawo - data for the live dashboard (case board, SSE stream, live map).
 * Every query applies case_scope_where(), so users only receive cases they may see.
 */

/** Cases for the board, grouped into Pending / Assigned / In progress / Closed today. */
function board_data(): array
{
    $params = [];
    $scope = case_scope_where($params);
    $rows = db_all(
        "SELECT c.id, c.case_ref, c.status, c.severity, c.patient_type, c.escalation_round, c.round_started_at, c.created_at, c.assigned_at, c.closed_at,
                c.current_facility_id, c.assigned_doctor_id, tc.name AS category_name, f.name AS facility_name, u.full_name AS doctor_name
         FROM emergency_cases c
         JOIN triage_categories tc ON tc.id = c.category_id
         LEFT JOIN facilities f ON f.id = c.current_facility_id
         LEFT JOIN users u ON u.id = c.assigned_doctor_id
         WHERE (c.status IN ('pending','unassigned_alert','assigned','en_route','patient_arrived','in_treatment')
                OR (c.status IN ('closed','cancelled') AND COALESCE(c.closed_at, c.cancelled_at) >= CURDATE()))" . $scope . "
         ORDER BY FIELD(c.severity,'critical','urgent','moderate','low'), c.id DESC
         LIMIT 300",
        $params
    );
    $userId = current_user_id();
    $waitingForMe = [];
    if (is_verified_doctor($userId)) {
        $waitingForMe = array_flip(array_map('intval', db_column(
            "SELECT a.case_id FROM case_assignments a JOIN emergency_cases c ON c.id = a.case_id
             WHERE a.doctor_id = ? AND a.response = 'pending' AND c.status = 'pending' AND a.round = c.escalation_round",
            [$userId]
        )));
    }
    $columns = ['pending' => [], 'assigned' => [], 'in_progress' => [], 'closed' => []];
    foreach ($rows as $r) {
        $column = in_array($r['status'], ['pending', 'unassigned_alert'], true) ? 'pending'
            : ($r['status'] === 'assigned' ? 'assigned'
            : (in_array($r['status'], ['en_route', 'patient_arrived', 'in_treatment'], true) ? 'in_progress' : 'closed'));
        $deadline = null;
        if ($r['status'] === 'pending' && $r['round_started_at'] !== null) {
            $deadline = date('c', strtotime($r['round_started_at']) + routing_timeout_seconds($r['severity']));
        }
        $columns[$column][] = [
            'id'             => (int) $r['id'],
            'ref'            => $r['case_ref'],
            'status'         => $r['status'],
            'severity'       => $r['severity'],
            'category'       => $r['category_name'],
            'patient_type'   => $r['patient_type'],
            'round'          => (int) $r['escalation_round'],
            'facility'       => $r['facility_name'],
            'doctor'         => $r['doctor_name'],
            'created_at'     => date('c', strtotime($r['created_at'])),
            'deadline'       => $deadline,
            'awaiting_me'    => isset($waitingForMe[(int) $r['id']]),
            'url'            => url('/dashboard/cases/view.php', ['id' => $r['id']]),
        ];
    }
    return ['columns' => $columns, 'version' => board_version(), 'server_time' => date('c')];
}

/**
 * A short fingerprint of everything on the board. When it changes, clients reload
 * the board. Built from the newest case event and case update in scope.
 */
function board_version(): string
{
    $params = [];
    $scope = case_scope_where($params);
    $row = db_one(
        "SELECT MAX(c.updated_at) AS u, COUNT(*) AS n, (SELECT MAX(e.id) FROM case_events e WHERE e.case_id IN
            (SELECT c2.id FROM emergency_cases c2 WHERE c2.created_at >= CURDATE() - INTERVAL 2 DAY OR c2.status NOT IN ('closed','cancelled'))) AS ev
         FROM emergency_cases c WHERE (c.status NOT IN ('closed','cancelled') OR COALESCE(c.closed_at, c.cancelled_at) >= CURDATE())" . $scope,
        $params
    );
    return substr(sha1(($row['u'] ?? '') . '|' . ($row['n'] ?? 0) . '|' . ($row['ev'] ?? 0) . '|' . date('Y-m-d')), 0, 16);
}

/** Active cases with their facility, for the live map. Only coordinates and labels, no free text. */
function live_map_cases(): array
{
    $params = [];
    $scope = case_scope_where($params);
    return array_map(function (array $r): array {
        return [
            'id' => (int) $r['id'], 'ref' => $r['case_ref'], 'status' => $r['status'], 'severity' => $r['severity'], 'category' => $r['category_name'],
            'lat' => (float) $r['lat'], 'lng' => (float) $r['lng'],
            'facility' => $r['facility_id'] === null ? null : ['id' => (int) $r['facility_id'], 'name' => $r['facility_name'], 'lat' => (float) $r['flat'], 'lng' => (float) $r['flng']],
            'url' => url('/dashboard/cases/view.php', ['id' => $r['id']]),
        ];
    }, db_all(
        "SELECT c.id, c.case_ref, c.status, c.severity, c.lat, c.lng, tc.name AS category_name, f.id AS facility_id, f.name AS facility_name, f.lat AS flat, f.lng AS flng
         FROM emergency_cases c JOIN triage_categories tc ON tc.id = c.category_id LEFT JOIN facilities f ON f.id = c.current_facility_id
         WHERE c.status IN ('pending','unassigned_alert','assigned','en_route','patient_arrived','in_treatment')" . $scope . ' ORDER BY c.id DESC LIMIT 300',
        $params
    ));
}
