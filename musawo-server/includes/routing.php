<?php
/**
 * Musawo - case routing, acceptance and escalation.
 *
 * Life of a case:
 *   pending -> assigned -> en_route / patient_arrived -> in_treatment -> closed
 *   pending -> cancelled          (student cancels before a doctor accepts)
 *   pending -> unassigned_alert   (no facility left or MAX_ESCALATION_ROUNDS reached)
 *
 * Routing (routing_advance):
 *   1. candidate facilities: approved, emergency unit open, open now (or 24/7),
 *      offering the required service (general as fallback), with at least one
 *      verified doctor who is available or on_call
 *   2. ranked by Haversine distance (SQL). For critical cases a hospital within
 *      CRITICAL_HOSPITAL_PREFERENCE_KM is preferred over a nearer clinic
 *   3. every eligible doctor at the top facility is notified at once; the
 *      first to accept wins (case_accept is atomic)
 *   4. no acceptance within the timeout, or every notified doctor declined:
 *      the case moves to the next facility
 *
 * Every function that changes a case does its database work in one
 * transaction and sends notifications only after the commit.
 * Every status change is recorded in case_events.
 */

const CASE_ACTIVE_STATUSES = ['assigned', 'en_route', 'patient_arrived', 'in_treatment'];
/** Allowed doctor-driven transitions: from => [to, ...]. */
const CASE_TRANSITIONS = [
    'assigned'        => ['en_route', 'patient_arrived', 'in_treatment', 'closed'],
    'en_route'        => ['patient_arrived', 'in_treatment', 'closed'],
    'patient_arrived' => ['in_treatment', 'closed'],
    'in_treatment'    => ['closed'],
];

// ---------------------------------------------------------------------------
// Facilities: opening hours and candidates
// ---------------------------------------------------------------------------

/** Opening hours of a facility as [weekday => row]. Cached per request. */
function facility_hours_map(int $facilityId): array
{
    static $cache = [];
    if (!isset($cache[$facilityId])) {
        $cache[$facilityId] = [];
        foreach (db_all('SELECT weekday, is_closed, opens_at, closes_at FROM facility_hours WHERE facility_id = ?', [$facilityId]) as $row) {
            $cache[$facilityId][(int) $row['weekday']] = $row;
        }
    }
    return $cache[$facilityId];
}

/**
 * Is the facility open at $now? 24/7 facilities always are. Otherwise the
 * weekday rows decide; a closing time earlier than the opening time means the
 * facility stays open past midnight. A facility with no hours on record is
 * treated as closed.
 */
function facility_is_open(array $facility, ?int $now = null): bool
{
    if ((int) $facility['is_24_7'] === 1) {
        return true;
    }
    $now = $now ?? time();
    $hours = facility_hours_map((int) $facility['id']);
    $time = date('H:i:s', $now);
    $today = (int) date('N', $now);
    $yesterday = $today === 1 ? 7 : $today - 1;

    $row = $hours[$today] ?? null;
    if ($row !== null && (int) $row['is_closed'] === 0 && $row['opens_at'] !== null && $row['closes_at'] !== null) {
        if ($row['closes_at'] > $row['opens_at']) {
            if ($time >= $row['opens_at'] && $time < $row['closes_at']) {
                return true;
            }
        } elseif ($time >= $row['opens_at']) {
            return true; // overnight opening, before midnight
        }
    }
    $row = $hours[$yesterday] ?? null;
    if ($row !== null && (int) $row['is_closed'] === 0 && $row['opens_at'] !== null && $row['closes_at'] !== null
        && $row['closes_at'] <= $row['opens_at'] && $time < $row['closes_at']) {
        return true; // overnight opening that started yesterday
    }
    return false;
}

function service_id_by_key(string $key): ?int
{
    $id = db_value('SELECT id FROM services WHERE service_key = ?', [$key]);
    return $id === null ? null : (int) $id;
}

/**
 * Facilities that can take a case now, best first.
 * Falls back to the 'general' service when nobody offers $serviceId.
 * Each row: id, name, type, lat, lng, emergency_phone, is_24_7, distance_km, eligible_doctors, matched_service_id.
 */
function routing_candidates(float $lat, float $lng, int $serviceId, string $severity, array $excludeFacilityIds = []): array
{
    $radiusKm = max(1, (int) setting('search_radius_km', 50));
    $exclude = array_values(array_unique(array_map('intval', $excludeFacilityIds)));

    $find = function (int $service) use ($lat, $lng, $radiusKm, $exclude): array {
        $sql = 'SELECT f.id, f.name, f.type, f.lat, f.lng, f.emergency_phone, f.is_24_7, '
            . haversine_sql('f.lat', 'f.lng') . ' AS distance_km,
                (SELECT COUNT(*)
                   FROM doctor_profiles d
                   JOIN users u ON u.id = d.user_id
                   JOIN availability_status a ON a.doctor_id = d.user_id
                  WHERE d.facility_id = f.id
                    AND d.verification_status = \'verified\'
                    AND u.status = \'active\'
                    AND a.status IN (\'available\', \'on_call\')) AS eligible_doctors
            FROM facilities f
            WHERE f.status = \'approved\'
              AND f.emergency_unit_open = 1
              AND EXISTS (SELECT 1 FROM facility_services fs WHERE fs.facility_id = f.id AND fs.service_id = ?)';
        $params = haversine_params($lat, $lng);
        $params[] = $service;
        if ($exclude) {
            $sql .= ' AND f.id NOT IN (' . db_placeholders($exclude) . ')';
            $params = array_merge($params, $exclude);
        }
        $sql .= ' HAVING eligible_doctors > 0 AND distance_km <= ? ORDER BY distance_km';
        $params[] = $radiusKm;

        $open = [];
        foreach (db_all($sql, $params) as $row) {
            if (facility_is_open($row)) {
                $row['distance_km'] = round((float) $row['distance_km'], 2);
                $row['matched_service_id'] = $service;
                $open[] = $row;
            }
        }
        return $open;
    };

    $candidates = $find($serviceId);
    if (!$candidates) {
        $general = service_id_by_key('general');
        if ($general !== null && $general !== $serviceId) {
            $candidates = $find($general);
        }
    }
    return routing_rank($candidates, $severity);
}

/**
 * Order candidates by distance. For critical cases a hospital within
 * CRITICAL_HOSPITAL_PREFERENCE_KM of the patient goes ahead of any nearer
 * clinic or health centre.
 */
function routing_rank(array $candidates, string $severity): array
{
    $preferKm = (float) setting('critical_hospital_preference_km', 3);
    usort($candidates, function (array $a, array $b) use ($severity, $preferKm): int {
        if ($severity === 'critical') {
            $aPreferred = ($a['type'] === 'hospital' && $a['distance_km'] <= $preferKm) ? 0 : 1;
            $bPreferred = ($b['type'] === 'hospital' && $b['distance_km'] <= $preferKm) ? 0 : 1;
            if ($aPreferred !== $bPreferred) {
                return $aPreferred <=> $bPreferred;
            }
        }
        return $a['distance_km'] <=> $b['distance_km'];
    });
    return $candidates;
}

/**
 * Doctors at a facility who can be alerted: verified, account active,
 * available or on_call, not already handling a case. Available first.
 */
function routing_eligible_doctors(int $facilityId): array
{
    return db_all(
        'SELECT d.user_id AS doctor_id, d.cadre, a.status, u.full_name
         FROM doctor_profiles d
         JOIN users u ON u.id = d.user_id
         JOIN availability_status a ON a.doctor_id = d.user_id
         WHERE d.facility_id = ?
           AND d.verification_status = \'verified\'
           AND u.status = \'active\'
           AND a.status IN (\'available\', \'on_call\')
           AND NOT EXISTS (SELECT 1 FROM emergency_cases c
                            WHERE c.assigned_doctor_id = d.user_id
                              AND c.status IN (\'assigned\', \'en_route\', \'patient_arrived\', \'in_treatment\'))
         ORDER BY FIELD(a.status, \'available\', \'on_call\'), d.user_id',
        [$facilityId]
    );
}

/** Seconds a round may wait for an acceptance. */
function routing_timeout_seconds(string $severity): int
{
    return $severity === 'critical'
        ? max(15, (int) setting('critical_escalation_timeout_seconds', 60))
        : max(15, (int) setting('escalation_timeout_seconds', 90));
}

// ---------------------------------------------------------------------------
// Case helpers
// ---------------------------------------------------------------------------

/** A case with its category, service and facility names, or null. */
function case_find(int $caseId): ?array
{
    return db_one(
        'SELECT c.*, tc.name AS category_name, tc.category_key, s.service_key AS required_service_key,
                s.name AS required_service_name, f.name AS facility_name, f.emergency_phone AS facility_phone,
                f.lat AS facility_lat, f.lng AS facility_lng, f.type AS facility_type, f.address AS facility_address
         FROM emergency_cases c
         JOIN triage_categories tc ON tc.id = c.category_id
         JOIN services s ON s.id = c.required_service_id
         LEFT JOIN facilities f ON f.id = c.current_facility_id
         WHERE c.id = ?',
        [$caseId]
    );
}

/** Append one entry to the case timeline. */
function case_event(int $caseId, string $eventType, ?string $fromStatus, ?string $toStatus, string $actorType = 'system', ?int $actorUserId = null, ?int $facilityId = null, ?string $note = null, array $meta = []): void
{
    db_run(
        'INSERT INTO case_events (case_id, event_type, from_status, to_status, actor_type, actor_user_id, facility_id, note, meta)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$caseId, $eventType, $fromStatus, $toStatus, $actorType, $actorUserId, $facilityId, $note, $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null]
    );
}

/** Timeline of a case, oldest first. */
function case_events_list(int $caseId): array
{
    return db_all(
        'SELECT e.id, e.event_type, e.from_status, e.to_status, e.actor_type, e.actor_user_id, e.facility_id,
                e.note, e.meta, e.created_at, f.name AS facility_name
         FROM case_events e LEFT JOIN facilities f ON f.id = e.facility_id
         WHERE e.case_id = ? ORDER BY e.id',
        [$caseId]
    );
}

/** Send the notifications collected during a transaction: [[userId, type, title, body, data, channels], ...]. */
function routing_send_outbox(array $outbox): void
{
    foreach ($outbox as $item) {
        try {
            notify($item[0], $item[1], $item[2], $item[3], $item[4] ?? [], $item[5] ?? ['push']);
        } catch (Throwable $ex) {
            app_log('error', 'Notification failed: ' . $ex->getMessage(), ['type' => $item[1], 'user_id' => $item[0]]);
        }
    }
}

/** Common payload attached to every case notification. */
function case_notification_data(array $case, array $extra = []): array
{
    return array_merge([
        'case_id'  => (int) $case['id'],
        'case_ref' => $case['case_ref'],
        'severity' => $case['severity'],
        'status'   => $case['status'],
    ], $extra);
}

// ---------------------------------------------------------------------------
// Creating a case
// ---------------------------------------------------------------------------

/**
 * Create an emergency case for a student, triage it and route it.
 *
 * $input (already validated): category_id, answers, description, patient_type,
 * lat, lng, location_source, location_accuracy_m.
 *
 * Success: ['ok' => true, 'case' => case_find() row, 'triage' => triage_evaluate() result]
 * Failure: ['ok' => false, 'errors' => [field => message]]
 */
function case_create(int $studentId, array $input): array
{
    $triage = triage_evaluate((int) ($input['category_id'] ?? 0), $input['answers'] ?? []);
    if (!$triage['ok']) {
        return $triage;
    }
    $description = isset($input['description']) ? trim((string) $input['description']) : '';
    $description = $description === '' ? null : mb_substr($description, 0, 2000);
    $patientType = ($input['patient_type'] ?? 'self') === 'other' ? 'other' : 'self';
    $source = ($input['location_source'] ?? 'gps') === 'manual' ? 'manual' : 'gps';
    $accuracy = isset($input['location_accuracy_m']) && is_numeric($input['location_accuracy_m']) ? max(0, (int) $input['location_accuracy_m']) : null;

    $caseId = db_transaction(function () use ($studentId, $input, $triage, $description, $patientType, $source, $accuracy) {
        $caseId = db_insert(
            'INSERT INTO emergency_cases
                (case_ref, student_id, patient_type, category_id, description, lat, lng, location_source, location_accuracy_m,
                 severity, triage_score, required_service_id, triage_explanation, status, escalation_round)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)',
            [
                generate_case_ref(), $studentId, $patientType, $triage['category_id'], $description,
                (string) $input['lat'], (string) $input['lng'], $source, $accuracy,
                $triage['severity'], $triage['score'], $triage['required_service_id'],
                json_encode($triage['explanation'], JSON_UNESCAPED_UNICODE), 'pending',
            ]
        );
        triage_save_answers($caseId, $triage['answers']);
        case_event($caseId, 'created', null, 'pending', 'student', $studentId, null, null, [
            'severity' => $triage['severity'], 'score' => $triage['score'], 'category' => $triage['category_key'],
            'required_service' => $triage['required_service_key'], 'patient_type' => $patientType,
        ]);
        return $caseId;
    });

    audit_log('case.create', 'case', $caseId, ['severity' => $triage['severity'], 'category' => $triage['category_key']], $studentId);

    // Alert doctors first; the optional AI call (up to 5 s) must never delay them.
    routing_advance($caseId, 0, 'initial');

    if ($description !== null && ai_triage_enabled()) {
        $categories = array_map(function (array $c): array {
            return ['key' => $c['category_key'], 'name' => $c['name']];
        }, db_all('SELECT category_key, name FROM triage_categories WHERE is_active = 1 ORDER BY sort_order'));
        $suggestion = ai_triage_suggest($description, $categories);
        if ($suggestion !== null) {
            $suggestion['agrees_with_rules'] = $suggestion['severity'] === $triage['severity'] && $suggestion['category_key'] === $triage['category_key'];
            db_run('UPDATE emergency_cases SET ai_suggestion = ? WHERE id = ?', [json_encode($suggestion, JSON_UNESCAPED_UNICODE), $caseId]);
        }
    }

    return ['ok' => true, 'case' => case_find($caseId), 'triage' => $triage];
}

// ---------------------------------------------------------------------------
// Routing and escalation
// ---------------------------------------------------------------------------

/**
 * Move a pending case to the next facility, or raise the unassigned alert.
 *
 * $expectedRound is the round the caller saw. If another process already
 * advanced the case (cron and the student's status poll can run at the same
 * moment), nothing happens. The case row is locked for the duration.
 *
 * $reason: 'initial', 'timeout' or 'all_declined'.
 * Returns ['advanced' => bool, 'status' => string|null, 'facility_id' => int|null, 'round' => int|null].
 */
function routing_advance(int $caseId, int $expectedRound, string $reason): array
{
    $outbox = [];
    $result = db_transaction(function () use ($caseId, $expectedRound, $reason, &$outbox) {
        $case = db_one('SELECT * FROM emergency_cases WHERE id = ? FOR UPDATE', [$caseId]);
        if ($case === null || $case['status'] !== 'pending' || (int) $case['escalation_round'] !== $expectedRound) {
            return ['advanced' => false, 'status' => $case['status'] ?? null, 'facility_id' => null, 'round' => null];
        }
        $category = db_one('SELECT name, category_key FROM triage_categories WHERE id = ?', [(int) $case['category_id']]);
        $previousFacilityId = $case['current_facility_id'] !== null ? (int) $case['current_facility_id'] : null;
        $previousFacilityName = $previousFacilityId !== null ? (string) db_value('SELECT name FROM facilities WHERE id = ?', [$previousFacilityId]) : null;

        // Close the alerts of the round that just ended.
        db_run(
            'UPDATE case_assignments SET response = \'expired\', responded_at = NOW() WHERE case_id = ? AND response = \'pending\'',
            [$caseId]
        );

        $maxRounds = max(1, (int) setting('max_escalation_rounds', 4));
        $tried = array_map('intval', db_column('SELECT DISTINCT facility_id FROM case_assignments WHERE case_id = ?', [$caseId]));

        $next = null;
        $doctors = [];
        if ($expectedRound < $maxRounds) {
            foreach (routing_candidates((float) $case['lat'], (float) $case['lng'], (int) $case['required_service_id'], $case['severity'], $tried) as $candidate) {
                $doctors = routing_eligible_doctors((int) $candidate['id']);
                if ($doctors) {
                    $next = $candidate;
                    break;
                }
            }
        }

        if ($next === null) {
            // Nobody left to ask: raise the alarm.
            $why = $expectedRound >= $maxRounds ? 'max_rounds_reached' : 'no_facility_available';
            db_run('UPDATE emergency_cases SET status = \'unassigned_alert\', current_facility_id = NULL, round_started_at = NULL WHERE id = ?', [$caseId]);
            case_event($caseId, 'unassigned_alert', 'pending', 'unassigned_alert', 'system', null, $previousFacilityId, null, [
                'reason' => $why, 'rounds' => $expectedRound, 'trigger' => $reason,
            ]);
            $case['status'] = 'unassigned_alert';

            $numbers = emergency_numbers();
            $numberText = implode(', ', array_map(function (array $n): string {
                return $n['label'] . ' ' . $n['number'];
            }, $numbers));
            $outbox[] = [
                (int) $case['student_id'], 'unassigned_alert', 'Call for help now',
                'We could not reach a doctor for case ' . $case['case_ref'] . '. ' . ($numberText !== '' ? 'Call now: ' . $numberText . '. ' : 'Call the nearest health facility now. ')
                . 'Administrators have been alerted.',
                case_notification_data($case, ['emergency_numbers' => $numbers]),
                ['push', 'sms'],
            ];

            $adminIds = users_with_permission('scope.all_facilities');
            $radiusKm = max(1, (int) setting('search_radius_km', 50));
            $nearbyAdmins = db_column(
                'SELECT fa.user_id
                 FROM facility_admins fa
                 JOIN facilities f ON f.id = fa.facility_id AND f.status = \'approved\'
                 JOIN users u ON u.id = fa.user_id AND u.status = \'active\'
                 WHERE ' . haversine_sql('f.lat', 'f.lng') . ' <= ?',
                array_merge(haversine_params((float) $case['lat'], (float) $case['lng']), [$radiusKm])
            );
            foreach (array_unique(array_merge($adminIds, array_map('intval', $nearbyAdmins))) as $adminId) {
                $outbox[] = [
                    $adminId, 'unassigned_alert', 'Unassigned emergency ' . $case['case_ref'],
                    ucfirst($case['severity']) . ' case (' . $category['name'] . ') has no doctor after ' . $expectedRound
                    . ' round(s). Open the case board and reassign it or contact the student now.',
                    case_notification_data($case, ['category' => $category['name'], 'url' => full_url('/dashboard/cases/view.php', ['id' => $caseId]), 'url_text' => 'Open the case']),
                    ['push', 'sms', 'email'],
                ];
            }
            return ['advanced' => true, 'status' => 'unassigned_alert', 'facility_id' => null, 'round' => $expectedRound];
        }

        // Alert every eligible doctor at the chosen facility.
        $round = $expectedRound + 1;
        $facilityId = (int) $next['id'];
        foreach ($doctors as $doctor) {
            db_run(
                'INSERT INTO case_assignments (case_id, facility_id, doctor_id, round, response) VALUES (?, ?, ?, ?, \'pending\')',
                [$caseId, $facilityId, (int) $doctor['doctor_id'], $round]
            );
        }
        db_run(
            'UPDATE emergency_cases SET escalation_round = ?, current_facility_id = ?, round_started_at = NOW() WHERE id = ?',
            [$round, $facilityId, $caseId]
        );
        case_event($caseId, $round === 1 ? 'routed' : 'escalated', 'pending', 'pending', 'system', null, $facilityId, null, [
            'round' => $round, 'reason' => $reason, 'distance_km' => $next['distance_km'], 'doctors_notified' => count($doctors),
            'facility' => $next['name'], 'previous_facility_id' => $previousFacilityId,
            'service_fallback' => (int) $next['matched_service_id'] !== (int) $case['required_service_id'],
        ]);

        $timeout = routing_timeout_seconds($case['severity']);
        $distance = format_distance((float) $next['distance_km']);
        foreach ($doctors as $doctor) {
            $outbox[] = [
                (int) $doctor['doctor_id'], 'case_new',
                'New ' . $case['severity'] . ' emergency: ' . $category['name'],
                'Case ' . $case['case_ref'] . ', patient about ' . $distance . ' from ' . $next['name']
                . '. Open Musawo to accept or decline within ' . $timeout . ' seconds.',
                case_notification_data($case, [
                    'category' => $category['name'], 'category_key' => $category['category_key'],
                    'patient_type' => $case['patient_type'], 'distance_km' => $next['distance_km'],
                    'facility_id' => $facilityId, 'round' => $round, 'timeout_seconds' => $timeout,
                    'expires_at' => date('Y-m-d H:i:s', time() + $timeout),
                ]),
                ['push'],
            ];
        }
        if ($round > 1) {
            $outbox[] = [
                (int) $case['student_id'], 'case_escalated', 'Still finding you help',
                ($previousFacilityName !== null ? 'No one at ' . $previousFacilityName . ' could take your case. ' : '')
                . 'We are now contacting ' . $next['name'] . ' (' . $distance . ' away).',
                case_notification_data($case, ['facility_id' => $facilityId, 'facility_name' => $next['name'], 'round' => $round, 'sms_fallback' => false]),
                ['push'],
            ];
        }
        return ['advanced' => true, 'status' => 'pending', 'facility_id' => $facilityId, 'round' => $round];
    });

    routing_send_outbox($outbox);
    return $result;
}

/**
 * Escalate one case if its round has timed out. Safe to call often and from
 * several places at once (cron every minute, the student's 5-second status
 * poll). Also sends the due "not opened in 30 s" SMS for this case.
 * Returns true when the case moved.
 */
function routing_check_escalation(int $caseId): bool
{
    $case = db_one('SELECT id, status, severity, escalation_round, round_started_at FROM emergency_cases WHERE id = ?', [$caseId]);
    if ($case === null || $case['status'] !== 'pending') {
        return false;
    }
    $round = (int) $case['escalation_round'];
    if ($round === 0) {
        return routing_advance($caseId, 0, 'initial')['advanced']; // routing was interrupted: start it
    }
    notify_sms_fallback_due($caseId);
    $deadline = $case['round_started_at'] !== null ? strtotime($case['round_started_at']) + routing_timeout_seconds($case['severity']) : 0;
    if ($deadline <= time()) {
        return routing_advance($caseId, $round, 'timeout')['advanced'];
    }
    return false;
}

/** Cron: check every pending case. Returns the number of cases that moved. */
function routing_tick(): int
{
    $moved = 0;
    foreach (db_column('SELECT id FROM emergency_cases WHERE status = \'pending\' ORDER BY FIELD(severity, \'critical\', \'urgent\', \'moderate\', \'low\'), id') as $caseId) {
        try {
            if (routing_check_escalation((int) $caseId)) {
                $moved++;
            }
        } catch (Throwable $ex) {
            app_log('error', 'Escalation check failed: ' . $ex->getMessage(), ['case_id' => $caseId]);
        }
    }
    return $moved;
}

// ---------------------------------------------------------------------------
// Doctor actions
// ---------------------------------------------------------------------------

/**
 * A doctor accepts a case. Atomic: when two doctors accept at the same
 * moment exactly one wins, because the case is claimed with
 * UPDATE ... WHERE status = 'pending' and the affected-row count is checked
 * inside the transaction.
 *
 * Success: ['ok' => true, 'case' => row]
 * Failure: ['ok' => false, 'error' => 'not_verified' | 'not_notified' | 'has_active_case' | 'already_taken', 'message' => string]
 */
function case_accept(int $caseId, int $doctorId): array
{
    if (!is_verified_doctor($doctorId)) {
        return ['ok' => false, 'error' => 'not_verified', 'message' => 'Only verified clinicians can accept cases.'];
    }
    $outbox = [];
    $freedCases = [];
    $result = db_transaction(function () use ($caseId, $doctorId, &$outbox, &$freedCases) {
        // Serialise everything this doctor does (two devices, two cases).
        db_one('SELECT doctor_id FROM availability_status WHERE doctor_id = ? FOR UPDATE', [$doctorId]);

        $assignment = db_one(
            'SELECT a.id, a.round, a.facility_id
             FROM case_assignments a
             JOIN emergency_cases c ON c.id = a.case_id
             WHERE a.case_id = ? AND a.doctor_id = ? AND a.response = \'pending\' AND a.round = c.escalation_round',
            [$caseId, $doctorId]
        );
        if ($assignment === null) {
            $status = db_value('SELECT status FROM emergency_cases WHERE id = ?', [$caseId]);
            if ($status === 'pending' || $status === null) {
                return ['ok' => false, 'error' => 'not_notified', 'message' => 'This case is not waiting for your answer.'];
            }
            return ['ok' => false, 'error' => 'already_taken', 'message' => 'This case is no longer available.'];
        }
        $busyWith = db_value(
            'SELECT case_ref FROM emergency_cases WHERE assigned_doctor_id = ? AND status IN (\'assigned\', \'en_route\', \'patient_arrived\', \'in_treatment\') LIMIT 1',
            [$doctorId]
        );
        if ($busyWith !== null) {
            return ['ok' => false, 'error' => 'has_active_case', 'message' => 'Close case ' . $busyWith . ' before accepting another one.'];
        }

        // The atomic claim.
        $claimed = db_exec(
            'UPDATE emergency_cases
             SET status = \'assigned\', assigned_doctor_id = ?, assigned_at = NOW(), current_facility_id = ?
             WHERE id = ? AND status = \'pending\' AND escalation_round = ?',
            [$doctorId, (int) $assignment['facility_id'], $caseId, (int) $assignment['round']]
        );
        if ($claimed !== 1) {
            return ['ok' => false, 'error' => 'already_taken', 'message' => 'This case is no longer available. Another clinician may have accepted it first.'];
        }

        $others = array_map('intval', db_column(
            'SELECT doctor_id FROM case_assignments WHERE case_id = ? AND response = \'pending\' AND doctor_id <> ?',
            [$caseId, $doctorId]
        ));
        db_run('UPDATE case_assignments SET response = \'accepted\', responded_at = NOW() WHERE id = ?', [(int) $assignment['id']]);
        db_run('UPDATE case_assignments SET response = \'expired\', responded_at = NOW() WHERE case_id = ? AND response = \'pending\'', [$caseId]);

        // This doctor can no longer take the other cases they were alerted about.
        $freedCases = db_all(
            'SELECT a.case_id, a.round FROM case_assignments a WHERE a.doctor_id = ? AND a.response = \'pending\' AND a.case_id <> ?',
            [$doctorId, $caseId]
        );
        db_run(
            'UPDATE case_assignments SET response = \'declined\', responded_at = NOW(), decline_reason = \'Accepted another case\'
             WHERE doctor_id = ? AND response = \'pending\' AND case_id <> ?',
            [$doctorId, $caseId]
        );

        availability_on_case_accept($doctorId);
        case_event($caseId, 'accepted', 'pending', 'assigned', 'doctor', $doctorId, (int) $assignment['facility_id'], null, ['round' => (int) $assignment['round']]);

        $case = case_find($caseId);
        $cadre = humanize((string) db_value('SELECT cadre FROM doctor_profiles WHERE user_id = ?', [$doctorId]));
        $outbox[] = [
            (int) $case['student_id'], 'case_assigned', 'Help confirmed at ' . $case['facility_name'],
            'A ' . strtolower($cadre) . ' at ' . $case['facility_name'] . ' has accepted your case ' . $case['case_ref']
            . '. Facility emergency line: ' . $case['facility_phone'] . '.',
            case_notification_data($case, [
                'facility_id' => (int) $case['current_facility_id'], 'facility_name' => $case['facility_name'], 'facility_phone' => $case['facility_phone'],
            ]),
            ['push'],
        ];
        foreach ($others as $otherDoctorId) {
            $outbox[] = [
                $otherDoctorId, 'case_status_update', 'Case ' . $case['case_ref'] . ' was taken',
                'A colleague accepted this case. No action is needed from you.',
                case_notification_data($case, ['taken' => true, 'sms_fallback' => false]),
                ['push'],
            ];
        }
        return ['ok' => true, 'case' => $case];
    });

    if ($result['ok']) {
        notifications_mark_case_read($doctorId, $caseId);
        audit_log('case.accept', 'case', $caseId, [], $doctorId, (int) $result['case']['current_facility_id']);
        routing_send_outbox($outbox);
        foreach ($freedCases as $freed) {
            routing_advance_if_all_declined((int) $freed['case_id'], (int) $freed['round']);
        }
    }
    return $result;
}

/** Move a case on at once when nobody in the current round is left to answer. */
function routing_advance_if_all_declined(int $caseId, int $round): bool
{
    $waiting = db_value(
        'SELECT COUNT(*) FROM case_assignments a JOIN emergency_cases c ON c.id = a.case_id
         WHERE a.case_id = ? AND a.round = ? AND a.response = \'pending\' AND c.status = \'pending\' AND c.escalation_round = ?',
        [$caseId, $round, $round]
    );
    $stillCurrent = db_value('SELECT 1 FROM emergency_cases WHERE id = ? AND status = \'pending\' AND escalation_round = ?', [$caseId, $round]);
    if ($stillCurrent && (int) $waiting === 0) {
        return routing_advance($caseId, $round, 'all_declined')['advanced'];
    }
    return false;
}

/**
 * A doctor declines a case (optional reason). When every doctor alerted at
 * that facility has declined, the case moves on immediately.
 *
 * Returns ['ok' => bool, 'error' => ?string, 'message' => ?string, 'escalated' => bool].
 */
function case_decline(int $caseId, int $doctorId, ?string $reason = null): array
{
    $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null;
    $assignment = db_one(
        'SELECT a.id, a.round, a.facility_id
         FROM case_assignments a JOIN emergency_cases c ON c.id = a.case_id
         WHERE a.case_id = ? AND a.doctor_id = ? AND a.response = \'pending\' AND c.status = \'pending\' AND a.round = c.escalation_round',
        [$caseId, $doctorId]
    );
    if ($assignment === null) {
        return ['ok' => false, 'error' => 'not_notified', 'message' => 'This case is not waiting for your answer.', 'escalated' => false];
    }
    $declined = db_exec(
        'UPDATE case_assignments SET response = \'declined\', responded_at = NOW(), decline_reason = ? WHERE id = ? AND response = \'pending\'',
        [$reason, (int) $assignment['id']]
    );
    if ($declined !== 1) {
        return ['ok' => false, 'error' => 'not_notified', 'message' => 'This case is not waiting for your answer.', 'escalated' => false];
    }
    case_event($caseId, 'declined', 'pending', 'pending', 'doctor', $doctorId, (int) $assignment['facility_id'], $reason, ['round' => (int) $assignment['round']]);
    notifications_mark_case_read($doctorId, $caseId);
    audit_log('case.decline', 'case', $caseId, ['reason' => $reason], $doctorId, (int) $assignment['facility_id']);

    $escalated = routing_advance_if_all_declined($caseId, (int) $assignment['round']);
    return ['ok' => true, 'error' => null, 'message' => null, 'escalated' => $escalated];
}

/**
 * The assigned doctor moves the case forward:
 * en_route, patient_arrived, in_treatment or closed (with optional notes).
 * Closing the case returns the doctor to their previous availability.
 *
 * Returns ['ok' => true, 'case' => row] or ['ok' => false, 'error' => 'not_assigned' | 'invalid_transition', 'message' => string].
 */
function case_update_status(int $caseId, int $doctorId, string $newStatus, ?string $notes = null): array
{
    $notes = $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 5000) : null;
    $outbox = [];
    $result = db_transaction(function () use ($caseId, $doctorId, $newStatus, $notes, &$outbox) {
        $case = db_one('SELECT * FROM emergency_cases WHERE id = ? FOR UPDATE', [$caseId]);
        if ($case === null || $case['assigned_doctor_id'] === null || (int) $case['assigned_doctor_id'] !== $doctorId) {
            return ['ok' => false, 'error' => 'not_assigned', 'message' => 'You are not the clinician assigned to this case.'];
        }
        $old = $case['status'];
        if (!in_array($newStatus, CASE_TRANSITIONS[$old] ?? [], true)) {
            return ['ok' => false, 'error' => 'invalid_transition', 'message' => 'A case that is "' . humanize($old) . '" cannot be changed to "' . humanize($newStatus) . '".'];
        }
        if ($newStatus === 'closed') {
            db_run('UPDATE emergency_cases SET status = \'closed\', closed_at = NOW(), closing_notes = ? WHERE id = ?', [$notes, $caseId]);
        } else {
            db_run('UPDATE emergency_cases SET status = ? WHERE id = ?', [$newStatus, $caseId]);
        }
        case_event($caseId, 'status_changed', $old, $newStatus, 'doctor', $doctorId, $case['current_facility_id'] !== null ? (int) $case['current_facility_id'] : null, $notes);
        if ($newStatus === 'closed') {
            availability_on_case_close($doctorId);
        }

        $fresh = case_find($caseId);
        $messages = [
            'en_route'        => ['Help is on the way', 'The team at ' . $fresh['facility_name'] . ' is on the way for case ' . $fresh['case_ref'] . '.'],
            'patient_arrived' => ['Arrival recorded', $fresh['facility_name'] . ' has recorded that the patient arrived.'],
            'in_treatment'    => ['Treatment started', 'The patient is now being treated at ' . $fresh['facility_name'] . '.'],
            'closed'          => ['Case closed', 'Case ' . $fresh['case_ref'] . ' has been closed by ' . $fresh['facility_name'] . '. We wish you a quick recovery.'],
        ];
        $outbox[] = [
            (int) $fresh['student_id'], 'case_status_update', $messages[$newStatus][0], $messages[$newStatus][1],
            case_notification_data($fresh, ['facility_name' => $fresh['facility_name'], 'sms_fallback' => false]),
            ['push'],
        ];
        return ['ok' => true, 'case' => $fresh];
    });

    if ($result['ok']) {
        audit_log('case.status', 'case', $caseId, ['status' => $newStatus], $doctorId, $result['case']['current_facility_id'] !== null ? (int) $result['case']['current_facility_id'] : null);
        routing_send_outbox($outbox);
    }
    return $result;
}

// ---------------------------------------------------------------------------
// Student and admin actions
// ---------------------------------------------------------------------------

/**
 * The student cancels their case. Possible only before a doctor has accepted
 * it (pending) or while it sits in the unassigned alert.
 *
 * Returns ['ok' => bool, 'error' => ?string, 'message' => ?string].
 */
function case_cancel(int $caseId, int $studentId, ?string $reason = null): array
{
    $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null;
    $outbox = [];
    $result = db_transaction(function () use ($caseId, $studentId, $reason, &$outbox) {
        $case = db_one('SELECT * FROM emergency_cases WHERE id = ? AND student_id = ? FOR UPDATE', [$caseId, $studentId]);
        if ($case === null) {
            return ['ok' => false, 'error' => 'not_found', 'message' => 'The case was not found.'];
        }
        if (!in_array($case['status'], ['pending', 'unassigned_alert'], true)) {
            return ['ok' => false, 'error' => 'cannot_cancel', 'message' => 'A clinician has already accepted this case, so it can no longer be cancelled. Call the facility instead.'];
        }
        $waitingDoctors = array_map('intval', db_column('SELECT doctor_id FROM case_assignments WHERE case_id = ? AND response = \'pending\'', [$caseId]));
        db_run('UPDATE emergency_cases SET status = \'cancelled\', cancelled_at = NOW(), cancel_reason = ?, round_started_at = NULL WHERE id = ?', [$reason, $caseId]);
        db_run('UPDATE case_assignments SET response = \'expired\', responded_at = NOW() WHERE case_id = ? AND response = \'pending\'', [$caseId]);
        case_event($caseId, 'cancelled', $case['status'], 'cancelled', 'student', $studentId, $case['current_facility_id'] !== null ? (int) $case['current_facility_id'] : null, $reason);
        $case['status'] = 'cancelled';
        foreach ($waitingDoctors as $doctorId) {
            $outbox[] = [
                $doctorId, 'case_cancelled', 'Case ' . $case['case_ref'] . ' was cancelled',
                'The student cancelled this emergency report. No action is needed.',
                case_notification_data($case, ['sms_fallback' => false]),
                ['push'],
            ];
        }
        return ['ok' => true, 'error' => null, 'message' => null];
    });
    if ($result['ok']) {
        audit_log('case.cancel', 'case', $caseId, ['reason' => $reason], $studentId);
        routing_send_outbox($outbox);
    }
    return $result;
}

/**
 * An administrator sends a case to a chosen facility. Works for cases that are
 * pending, in the unassigned alert, or assigned but not yet in treatment. The
 * case goes back to pending and the eligible doctors there are alerted.
 * The caller has already checked the permission (case.reassign) and scope.
 *
 * Returns ['ok' => bool, 'error' => ?string, 'message' => ?string].
 */
function case_reassign(int $caseId, int $targetFacilityId, int $adminId, ?string $note = null): array
{
    $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null;
    $outbox = [];
    $result = db_transaction(function () use ($caseId, $targetFacilityId, $adminId, $note, &$outbox) {
        $case = db_one('SELECT * FROM emergency_cases WHERE id = ? FOR UPDATE', [$caseId]);
        if ($case === null) {
            return ['ok' => false, 'error' => 'not_found', 'message' => 'The case was not found.'];
        }
        if (!in_array($case['status'], ['pending', 'unassigned_alert', 'assigned', 'en_route'], true)) {
            return ['ok' => false, 'error' => 'cannot_reassign', 'message' => 'A case that is "' . humanize($case['status']) . '" cannot be reassigned.'];
        }
        $facility = db_one('SELECT id, name, lat, lng FROM facilities WHERE id = ? AND status = \'approved\'', [$targetFacilityId]);
        if ($facility === null) {
            return ['ok' => false, 'error' => 'invalid_facility', 'message' => 'Choose an approved facility.'];
        }
        $previousDoctor = $case['assigned_doctor_id'] !== null ? (int) $case['assigned_doctor_id'] : null;
        $doctors = array_values(array_filter(routing_eligible_doctors($targetFacilityId), function (array $d) use ($previousDoctor): bool {
            return (int) $d['doctor_id'] !== $previousDoctor;
        }));
        if (!$doctors) {
            return ['ok' => false, 'error' => 'no_available_doctors', 'message' => $facility['name'] . ' has no available clinician right now.'];
        }

        $oldStatus = $case['status'];
        $round = (int) $case['escalation_round'] + 1;
        db_run('UPDATE case_assignments SET response = \'expired\', responded_at = NOW() WHERE case_id = ? AND response = \'pending\'', [$caseId]);
        db_run(
            'UPDATE emergency_cases
             SET status = \'pending\', assigned_doctor_id = NULL, assigned_at = NULL, current_facility_id = ?,
                 escalation_round = ?, round_started_at = NOW()
             WHERE id = ?',
            [$targetFacilityId, $round, $caseId]
        );
        foreach ($doctors as $doctor) {
            db_run(
                'INSERT INTO case_assignments (case_id, facility_id, doctor_id, round, response) VALUES (?, ?, ?, ?, \'pending\')',
                [$caseId, $targetFacilityId, (int) $doctor['doctor_id'], $round]
            );
        }
        case_event($caseId, 'reassigned', $oldStatus, 'pending', 'admin', $adminId, $targetFacilityId, $note, [
            'round' => $round, 'previous_doctor_id' => $previousDoctor, 'previous_facility_id' => $case['current_facility_id'],
            'doctors_notified' => count($doctors), 'facility' => $facility['name'],
        ]);
        if ($previousDoctor !== null) {
            availability_on_case_close($previousDoctor);
        }

        $case['status'] = 'pending';
        $category = db_one('SELECT name, category_key FROM triage_categories WHERE id = ?', [(int) $case['category_id']]);
        $distanceKm = round(haversine_km((float) $case['lat'], (float) $case['lng'], (float) $facility['lat'], (float) $facility['lng']), 2);
        $timeout = routing_timeout_seconds($case['severity']);
        foreach ($doctors as $doctor) {
            $outbox[] = [
                (int) $doctor['doctor_id'], 'case_new',
                'New ' . $case['severity'] . ' emergency: ' . $category['name'],
                'Case ' . $case['case_ref'] . ' was assigned to ' . $facility['name'] . ' by an administrator. Open Musawo to accept or decline within ' . $timeout . ' seconds.',
                case_notification_data($case, [
                    'category' => $category['name'], 'category_key' => $category['category_key'], 'patient_type' => $case['patient_type'],
                    'distance_km' => $distanceKm, 'facility_id' => $targetFacilityId, 'round' => $round,
                    'timeout_seconds' => $timeout, 'expires_at' => date('Y-m-d H:i:s', time() + $timeout),
                ]),
                ['push'],
            ];
        }
        if ($previousDoctor !== null) {
            $outbox[] = [
                $previousDoctor, 'case_status_update', 'Case ' . $case['case_ref'] . ' was reassigned',
                'An administrator moved this case to ' . $facility['name'] . '. You are no longer assigned to it.',
                case_notification_data($case, ['sms_fallback' => false]),
                ['push'],
            ];
        }
        $outbox[] = [
            (int) $case['student_id'], 'case_status_update', 'Your case was sent to ' . $facility['name'],
            'An administrator is arranging help for case ' . $case['case_ref'] . ' at ' . $facility['name'] . '. Keep this screen open.',
            case_notification_data($case, ['facility_id' => $targetFacilityId, 'facility_name' => $facility['name'], 'sms_fallback' => false]),
            ['push'],
        ];
        return ['ok' => true, 'error' => null, 'message' => null];
    });
    if ($result['ok']) {
        audit_log('case.reassign', 'case', $caseId, ['facility_id' => $targetFacilityId, 'note' => $note], $adminId, $targetFacilityId);
        routing_send_outbox($outbox);
    }
    return $result;
}

// ---------------------------------------------------------------------------
// Public map data (counts only, never doctor names)
// ---------------------------------------------------------------------------

/**
 * Approved facilities for the map, nearest first, with the number of
 * available and on-call clinicians and a marker colour:
 *   green  two or more available
 *   amber  one available, or on-call only
 *   grey   closed, emergency unit closed, or nobody available
 *
 * $serviceKey filters by a service. $radiusKm limits the distance (null = no limit).
 */
function facilities_map_data(?float $lat, ?float $lng, ?string $serviceKey = null, ?float $radiusKm = null): array
{
    $center = default_map_center();
    $lat = $lat ?? $center['lat'];
    $lng = $lng ?? $center['lng'];

    $sql = 'SELECT f.id, f.name, f.type, f.district, f.address, f.lat, f.lng, f.emergency_phone, f.is_24_7,
                   f.emergency_unit_open, f.beds_available, f.ambulance_available, '
        . haversine_sql('f.lat', 'f.lng') . ' AS distance_km,
                   (SELECT COUNT(*) FROM doctor_profiles d
                      JOIN users u ON u.id = d.user_id
                      JOIN availability_status a ON a.doctor_id = d.user_id
                     WHERE d.facility_id = f.id AND d.verification_status = \'verified\' AND u.status = \'active\' AND a.status = \'available\') AS available_doctors,
                   (SELECT COUNT(*) FROM doctor_profiles d
                      JOIN users u ON u.id = d.user_id
                      JOIN availability_status a ON a.doctor_id = d.user_id
                     WHERE d.facility_id = f.id AND d.verification_status = \'verified\' AND u.status = \'active\' AND a.status = \'on_call\') AS on_call_doctors
            FROM facilities f
            WHERE f.status = \'approved\'';
    $params = haversine_params($lat, $lng);
    if ($serviceKey !== null && $serviceKey !== '') {
        $sql .= ' AND EXISTS (SELECT 1 FROM facility_services fs JOIN services s ON s.id = fs.service_id WHERE fs.facility_id = f.id AND s.service_key = ?)';
        $params[] = $serviceKey;
    }
    if ($radiusKm !== null && $radiusKm > 0) {
        $sql .= ' HAVING distance_km <= ?';
        $params[] = (string) $radiusKm;
    }
    $sql .= ' ORDER BY distance_km';
    $rows = db_all($sql, $params);
    if (!$rows) {
        return [];
    }

    $ids = array_map(function (array $r): int {
        return (int) $r['id'];
    }, $rows);
    $services = [];
    foreach (db_all(
        'SELECT fs.facility_id, s.service_key, s.name FROM facility_services fs JOIN services s ON s.id = fs.service_id
         WHERE fs.facility_id IN (' . db_placeholders($ids) . ') ORDER BY s.sort_order',
        $ids
    ) as $s) {
        $services[(int) $s['facility_id']][] = ['key' => $s['service_key'], 'name' => $s['name']];
    }

    $out = [];
    foreach ($rows as $row) {
        $open = facility_is_open($row);
        $available = (int) $row['available_doctors'];
        $onCall = (int) $row['on_call_doctors'];
        if (!$open || (int) $row['emergency_unit_open'] !== 1 || ($available === 0 && $onCall === 0)) {
            $marker = 'grey';
        } elseif ($available >= 2) {
            $marker = 'green';
        } else {
            $marker = 'amber';
        }
        $out[] = [
            'id'                  => (int) $row['id'],
            'name'                => $row['name'],
            'type'                => $row['type'],
            'district'            => $row['district'],
            'address'             => $row['address'],
            'lat'                 => (float) $row['lat'],
            'lng'                 => (float) $row['lng'],
            'emergency_phone'     => $row['emergency_phone'],
            'is_24_7'             => (int) $row['is_24_7'] === 1,
            'is_open'             => $open,
            'emergency_unit_open' => (int) $row['emergency_unit_open'] === 1,
            'beds_available'      => $row['beds_available'] !== null ? (int) $row['beds_available'] : null,
            'ambulance_available' => (int) $row['ambulance_available'] === 1,
            'distance_km'         => round((float) $row['distance_km'], 2),
            'available_doctors'   => $available,
            'on_call_doctors'     => $onCall,
            'marker'              => $marker,
            'services'            => $services[(int) $row['id']] ?? [],
        ];
    }
    return $out;
}

// ---------------------------------------------------------------------------
// Case representation for the API and the dashboard
// ---------------------------------------------------------------------------

/**
 * A case as returned to a client. $case comes from case_find(), $access from
 * case_access(). Personal health data (description, answers) and the
 * student's identity are included only when $access['description'] allows it.
 * Students never receive the clinician's name, phone or location.
 */
function case_public(array $case, array $access): array
{
    $caseId = (int) $case['id'];
    $explanation = json_decode((string) $case['triage_explanation'], true) ?: [];
    $out = [
        'id'               => $caseId,
        'case_ref'         => $case['case_ref'],
        'status'           => $case['status'],
        'severity'         => $case['severity'],
        'triage_score'     => (int) $case['triage_score'],
        'category'         => ['id' => (int) $case['category_id'], 'key' => $case['category_key'], 'name' => $case['category_name']],
        'required_service' => ['key' => $case['required_service_key'], 'name' => $case['required_service_name']],
        'triage_summary'   => $explanation['summary'] ?? [],
        'patient_type'     => $case['patient_type'],
        'lat'              => (float) $case['lat'],
        'lng'              => (float) $case['lng'],
        'location_source'  => $case['location_source'],
        'escalation_round' => (int) $case['escalation_round'],
        'assigned'         => $case['assigned_doctor_id'] !== null,
        'facility'         => $case['current_facility_id'] === null ? null : [
            'id'              => (int) $case['current_facility_id'],
            'name'            => $case['facility_name'],
            'type'            => $case['facility_type'],
            'emergency_phone' => $case['facility_phone'],
            'address'         => $case['facility_address'],
            'lat'             => (float) $case['facility_lat'],
            'lng'             => (float) $case['facility_lng'],
            'distance_km'     => round(haversine_km((float) $case['lat'], (float) $case['lng'], (float) $case['facility_lat'], (float) $case['facility_lng']), 2),
        ],
        'created_at'       => $case['created_at'],
        'assigned_at'      => $case['assigned_at'],
        'closed_at'        => $case['closed_at'],
        'cancelled_at'     => $case['cancelled_at'],
        'can_cancel'       => in_array($case['status'], ['pending', 'unassigned_alert'], true),
    ];

    if ($access['description']) {
        $out['description'] = $case['description'];
        $out['answers'] = array_map(function (array $a): array {
            return ['question' => $a['question_text'], 'answer' => (int) $a['answer'] === 1];
        }, triage_case_answers($caseId));
    }

    if ($access['as'] === 'student') {
        $out['emergency_numbers'] = emergency_numbers();
        $out['show_call_buttons'] = $case['severity'] === 'critical' || $case['status'] === 'unassigned_alert';
        $out['assigned_clinician'] = $case['assigned_doctor_id'] === null ? null : [
            'cadre' => db_value('SELECT cadre FROM doctor_profiles WHERE user_id = ?', [(int) $case['assigned_doctor_id']]),
        ];
        return $out;
    }

    // Clinicians and administrators
    $out['cancel_reason'] = $case['cancel_reason'];
    if ($access['description']) {
        $student = db_one(
            'SELECT u.full_name, u.phone, sp.emergency_contact_name, sp.emergency_contact_phone
             FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = ?',
            [(int) $case['student_id']]
        );
        $out['student'] = $student;
        $out['closing_notes'] = $case['closing_notes'];
        $out['ai_suggestion'] = $case['ai_suggestion'] !== null ? json_decode((string) $case['ai_suggestion'], true) : null;
        $out['triage_explanation'] = $explanation;
    }
    if ($access['as'] === 'doctor') {
        $userId = current_user_id();
        $mine = db_one('SELECT response, round, notified_at FROM case_assignments WHERE case_id = ? AND doctor_id = ? ORDER BY round DESC LIMIT 1', [$caseId, $userId]);
        $waiting = $mine !== null && $mine['response'] === 'pending' && $case['status'] === 'pending' && (int) $mine['round'] === (int) $case['escalation_round'];
        $out['my_response'] = $mine['response'] ?? null;
        $out['awaiting_my_response'] = $waiting;
        $out['respond_by'] = $waiting && $case['round_started_at'] !== null
            ? date('Y-m-d H:i:s', strtotime($case['round_started_at']) + routing_timeout_seconds($case['severity'])) : null;
        $out['is_mine'] = $case['assigned_doctor_id'] !== null && (int) $case['assigned_doctor_id'] === $userId;
        $out['next_statuses'] = $out['is_mine'] ? (CASE_TRANSITIONS[$case['status']] ?? []) : [];
    }
    return $out;
}

/** Compact timeline for clients: what happened and when, without internal details. */
function case_timeline(int $caseId): array
{
    return array_map(function (array $e): array {
        return [
            'event'      => $e['event_type'],
            'from'       => $e['from_status'],
            'to'         => $e['to_status'],
            'facility'   => $e['facility_name'],
            'created_at' => $e['created_at'],
        ];
    }, case_events_list($caseId));
}
