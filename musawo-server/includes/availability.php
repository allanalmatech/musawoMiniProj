<?php
/**
 * Musawo - doctor availability.
 *
 * Statuses: available, on_call, busy, off_duty, unknown.
 *   - set manually with one tap (app) or one click (dashboard)
 *   - set to busy automatically when a case is accepted, and restored to the
 *     previous status when the case is closed
 *   - optional weekly shifts switch available / off_duty at shift boundaries
 *     unless the doctor changed the status manually during that shift
 *   - available / on_call expire to unknown after AVAILABILITY_TIMEOUT_HOURS
 *     without a heartbeat, with a push asking the doctor to confirm
 * Every change is written to availability_logs.
 */

const AVAILABILITY_STATUSES = ['available', 'on_call', 'busy', 'off_duty', 'unknown'];
/** Statuses a doctor may choose themselves. busy and unknown are set by the system. */
const AVAILABILITY_MANUAL_STATUSES = ['available', 'on_call', 'off_duty'];
/** A shift boundary is applied when cron runs within this many seconds after it. */
const AVAILABILITY_SHIFT_WINDOW_SECONDS = 900;

/** Current availability row of a doctor (a default row when none exists yet). */
function availability_get(int $doctorId): array
{
    $row = db_one('SELECT * FROM availability_status WHERE doctor_id = ?', [$doctorId]);
    return $row ?? [
        'doctor_id' => $doctorId, 'status' => 'off_duty', 'previous_status' => null, 'source' => 'system',
        'manual_override_at' => null, 'last_heartbeat_at' => null, 'expiry_warned_at' => null, 'updated_at' => null,
    ];
}

/**
 * Change a doctor's status and log it.
 *
 * $source: 'manual' (doctor), 'shift' (schedule), 'case' (accept / close), 'system' (expiry).
 * Manual and shift changes count as activity (they refresh the heartbeat).
 * Returns true when the status actually changed.
 */
function availability_set(int $doctorId, string $newStatus, string $source = 'manual', ?int $changedBy = null, ?string $note = null): bool
{
    if (!in_array($newStatus, AVAILABILITY_STATUSES, true)) {
        throw new InvalidArgumentException('Unknown availability status: ' . $newStatus);
    }
    return db_transaction(function () use ($doctorId, $newStatus, $source, $changedBy, $note) {
        $row = db_one('SELECT * FROM availability_status WHERE doctor_id = ? FOR UPDATE', [$doctorId]);
        if ($row === null) {
            db_run('INSERT INTO availability_status (doctor_id, status, source) VALUES (?, ?, ?)', [$doctorId, 'off_duty', 'system']);
            $row = db_one('SELECT * FROM availability_status WHERE doctor_id = ? FOR UPDATE', [$doctorId]);
        }
        $old = $row['status'];
        $activity = in_array($source, ['manual', 'shift'], true);

        if ($old === $newStatus) {
            if ($activity) {
                db_run(
                    'UPDATE availability_status SET last_heartbeat_at = NOW(), expiry_warned_at = NULL'
                    . ($source === 'manual' ? ', manual_override_at = NOW()' : '') . ' WHERE doctor_id = ?',
                    [$doctorId]
                );
            }
            return false;
        }

        // Accepting a case remembers what to go back to; any other change clears it.
        $previous = ($source === 'case' && $newStatus === 'busy') ? $old : null;
        db_run(
            'UPDATE availability_status
             SET status = ?, previous_status = ?, source = ?,
                 manual_override_at = ' . ($source === 'manual' ? 'NOW()' : 'manual_override_at') . ',
                 last_heartbeat_at = ' . ($activity ? 'NOW()' : 'last_heartbeat_at') . ',
                 expiry_warned_at = ' . ($source === 'system' && $newStatus === 'unknown' ? 'NOW()' : 'NULL') . '
             WHERE doctor_id = ?',
            [$newStatus, $previous, $source, $doctorId]
        );
        db_run(
            'INSERT INTO availability_logs (doctor_id, facility_id, old_status, new_status, source, changed_by, note)
             VALUES (?, (SELECT facility_id FROM doctor_profiles WHERE user_id = ?), ?, ?, ?, ?, ?)',
            [$doctorId, $doctorId, $old, $newStatus, $source, $changedBy, $note !== null ? mb_substr($note, 0, 255) : null]
        );
        return true;
    });
}

/** Record that the doctor's app or dashboard is alive. Sent every 10 minutes and on app resume. */
function availability_heartbeat(int $doctorId): void
{
    db_run('UPDATE availability_status SET last_heartbeat_at = NOW(), expiry_warned_at = NULL WHERE doctor_id = ?', [$doctorId]);
    db_run('UPDATE users SET last_seen_at = NOW() WHERE id = ?', [$doctorId]);
}

/** A doctor accepted a case: busy, remembering the status to return to. */
function availability_on_case_accept(int $doctorId): void
{
    availability_set($doctorId, 'busy', 'case', $doctorId, 'Accepted a case');
    db_run('UPDATE availability_status SET last_heartbeat_at = NOW() WHERE doctor_id = ?', [$doctorId]);
}

/**
 * A doctor's case was closed or taken away: return to the status held before
 * the case (available when unknown). Does nothing if the doctor is no longer
 * busy or still has another active case.
 */
function availability_on_case_close(int $doctorId): void
{
    $row = availability_get($doctorId);
    if ($row['status'] !== 'busy') {
        return;
    }
    $stillActive = db_value(
        'SELECT 1 FROM emergency_cases WHERE assigned_doctor_id = ? AND status IN (?, ?, ?, ?) LIMIT 1',
        [$doctorId, 'assigned', 'en_route', 'patient_arrived', 'in_treatment']
    );
    if ($stillActive) {
        return;
    }
    $restore = $row['previous_status'];
    if ($restore === null || $restore === 'busy' || $restore === 'unknown') {
        $restore = 'available';
    }
    availability_set($doctorId, $restore, 'case', $doctorId, 'Case finished');
    db_run('UPDATE availability_status SET last_heartbeat_at = NOW() WHERE doctor_id = ?', [$doctorId]);
}

/** Availability summary for the doctor's own screen. */
function availability_public(int $doctorId): array
{
    $row = availability_get($doctorId);
    $timeoutHours = max(1, (int) setting('availability_timeout_hours', 4));
    $expiresAt = null;
    if (in_array($row['status'], ['available', 'on_call'], true) && $row['last_heartbeat_at'] !== null) {
        $expiresAt = date('Y-m-d H:i:s', strtotime($row['last_heartbeat_at']) + $timeoutHours * 3600);
    }
    return [
        'status'            => $row['status'],
        'source'            => $row['source'],
        'last_heartbeat_at' => $row['last_heartbeat_at'],
        'expires_at'        => $expiresAt,
        'timeout_hours'     => $timeoutHours,
        'updated_at'        => $row['updated_at'],
        'allowed'           => AVAILABILITY_MANUAL_STATUSES,
    ];
}

// ---------------------------------------------------------------------------
// Facility-level availability
// ---------------------------------------------------------------------------

/** Update a facility's emergency capacity fields. */
function facility_update_capacity(int $facilityId, bool $emergencyUnitOpen, ?int $bedsAvailable, bool $ambulanceAvailable): void
{
    db_run(
        'UPDATE facilities SET emergency_unit_open = ?, beds_available = ?, ambulance_available = ?, capacity_updated_at = NOW() WHERE id = ?',
        [$emergencyUnitOpen ? 1 : 0, $bedsAvailable, $ambulanceAvailable ? 1 : 0, $facilityId]
    );
}

// ---------------------------------------------------------------------------
// Weekly shifts
// ---------------------------------------------------------------------------

/** A doctor's weekly shifts. */
function doctor_shifts_get(int $doctorId): array
{
    $rows = db_all('SELECT id, weekday, starts_at, ends_at, is_active FROM doctor_shifts WHERE doctor_id = ? ORDER BY weekday, starts_at', [$doctorId]);
    return array_map(function (array $r): array {
        return [
            'id'        => (int) $r['id'],
            'weekday'   => (int) $r['weekday'],
            'starts_at' => substr((string) $r['starts_at'], 0, 5),
            'ends_at'   => substr((string) $r['ends_at'], 0, 5),
            'is_active' => (int) $r['is_active'] === 1,
        ];
    }, $rows);
}

/**
 * Validate a submitted list of shifts: [['weekday' => 1-7, 'starts_at' => 'HH:MM', 'ends_at' => 'HH:MM', 'is_active' => bool], ...].
 * An end time earlier than the start time means the shift runs past midnight.
 * Returns [cleanShifts, errorMessage|null].
 */
function doctor_shifts_validate($shifts): array
{
    if (!is_array($shifts)) {
        return [[], 'Shifts must be a list.'];
    }
    if (count($shifts) > 21) {
        return [[], 'At most 21 shifts can be saved.'];
    }
    $clean = [];
    foreach (array_values($shifts) as $i => $shift) {
        $n = $i + 1;
        if (!is_array($shift)) {
            return [[], "Shift $n is not valid."];
        }
        $weekday = filter_var($shift['weekday'] ?? null, FILTER_VALIDATE_INT);
        if ($weekday === false || $weekday < 1 || $weekday > 7) {
            return [[], "Shift $n: weekday must be 1 (Monday) to 7 (Sunday)."];
        }
        $times = [];
        foreach (['starts_at', 'ends_at'] as $field) {
            $value = trim((string) ($shift[$field] ?? ''));
            if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $value)) {
                return [[], "Shift $n: " . humanize($field) . ' must be a time such as 08:00.'];
            }
            $times[$field] = substr($value, 0, 5) . ':00';
        }
        if ($times['starts_at'] === $times['ends_at']) {
            return [[], "Shift $n: start and end time cannot be the same."];
        }
        $active = $shift['is_active'] ?? true;
        $clean[] = [
            'weekday'   => (int) $weekday,
            'starts_at' => $times['starts_at'],
            'ends_at'   => $times['ends_at'],
            'is_active' => (is_bool($active) ? $active : filter_var($active, FILTER_VALIDATE_BOOLEAN)) ? 1 : 0,
        ];
    }
    return [$clean, null];
}

/** Replace all shifts of a doctor with a validated list. */
function doctor_shifts_replace(int $doctorId, array $cleanShifts): void
{
    db_transaction(function () use ($doctorId, $cleanShifts) {
        db_run('DELETE FROM doctor_shifts WHERE doctor_id = ?', [$doctorId]);
        foreach ($cleanShifts as $shift) {
            db_run(
                'INSERT INTO doctor_shifts (doctor_id, weekday, starts_at, ends_at, is_active) VALUES (?, ?, ?, ?, ?)',
                [$doctorId, $shift['weekday'], $shift['starts_at'], $shift['ends_at'], $shift['is_active']]
            );
        }
    });
}

/**
 * Start and end timestamps of the occurrences of a weekly shift that are
 * close to $now (the one that started today and the one that started yesterday).
 */
function shift_occurrences(int $weekday, string $startsAt, string $endsAt, int $now): array
{
    $occurrences = [];
    foreach ([0, -1] as $dayOffset) {
        $dayTs = strtotime(($dayOffset === 0 ? 'today' : 'yesterday'), $now);
        if ((int) date('N', $dayTs) !== $weekday) {
            continue;
        }
        $date = date('Y-m-d', $dayTs);
        $start = strtotime($date . ' ' . $startsAt);
        $end = strtotime($date . ' ' . $endsAt);
        if ($end <= $start) {
            $end = strtotime('+1 day', $end); // runs past midnight
        }
        $occurrences[] = [$start, $end];
    }
    return $occurrences;
}

/**
 * Cron: apply shift boundaries.
 *   shift start -> available (if off_duty / unknown)
 *   shift end   -> off_duty  (if available / on_call / unknown)
 * A boundary is applied once, within 15 minutes after it, and never when the
 * doctor set a status manually during that shift. A busy doctor is not
 * interrupted: only the status to return to after the case is adjusted.
 * Returns the number of status changes.
 */
function availability_apply_shifts(?int $now = null): int
{
    $now = $now ?? time();
    $rows = db_all(
        'SELECT s.doctor_id, s.weekday, s.starts_at, s.ends_at, a.status, a.manual_override_at
         FROM doctor_shifts s
         JOIN doctor_profiles d ON d.user_id = s.doctor_id AND d.verification_status = ?
         JOIN users u ON u.id = s.doctor_id AND u.status = ?
         JOIN availability_status a ON a.doctor_id = s.doctor_id
         WHERE s.is_active = 1',
        ['verified', 'active']
    );

    $byDoctor = [];
    foreach ($rows as $row) {
        $byDoctor[(int) $row['doctor_id']][] = $row;
    }

    $changes = 0;
    foreach ($byDoctor as $doctorId => $shifts) {
        $status = $shifts[0]['status'];
        $manualAt = $shifts[0]['manual_override_at'] !== null ? strtotime($shifts[0]['manual_override_at']) : null;
        $inShiftSince = null;   // start of the shift that is running now
        $endedShift = null;     // [start, end] of a shift that ended within the window
        foreach ($shifts as $shift) {
            foreach (shift_occurrences((int) $shift['weekday'], $shift['starts_at'], $shift['ends_at'], $now) as [$start, $end]) {
                if ($start <= $now && $now < $end) {
                    $inShiftSince = $inShiftSince === null ? $start : min($inShiftSince, $start);
                } elseif ($end <= $now && $now - $end <= AVAILABILITY_SHIFT_WINDOW_SECONDS) {
                    $endedShift = [$start, $end];
                }
            }
        }

        if ($inShiftSince !== null) {
            $justStarted = $now - $inShiftSince <= AVAILABILITY_SHIFT_WINDOW_SECONDS;
            $overridden = $manualAt !== null && $manualAt >= $inShiftSince;
            if (!$justStarted || $overridden) {
                continue;
            }
            if ($status === 'busy') {
                db_run('UPDATE availability_status SET previous_status = ? WHERE doctor_id = ? AND status = ?', ['available', $doctorId, 'busy']);
            } elseif (in_array($status, ['off_duty', 'unknown'], true)) {
                $changes += availability_set($doctorId, 'available', 'shift', null, 'Shift started') ? 1 : 0;
            }
            continue;
        }

        if ($endedShift !== null) {
            $overridden = $manualAt !== null && $manualAt >= $endedShift[0];
            if ($overridden) {
                continue;
            }
            if ($status === 'busy') {
                db_run('UPDATE availability_status SET previous_status = ? WHERE doctor_id = ? AND status = ?', ['off_duty', $doctorId, 'busy']);
            } elseif (in_array($status, ['available', 'on_call', 'unknown'], true)) {
                $changes += availability_set($doctorId, 'off_duty', 'shift', null, 'Shift ended') ? 1 : 0;
            }
        }
    }
    return $changes;
}

/**
 * Cron: doctors who are available or on_call but silent for longer than the
 * timeout become unknown and get a push asking them to confirm.
 * Returns the number of doctors expired.
 */
function availability_expire_stale(): int
{
    $hours = max(1, (int) setting('availability_timeout_hours', 4));
    $cutoff = date('Y-m-d H:i:s', time() - $hours * 3600);
    $doctorIds = db_column(
        'SELECT doctor_id FROM availability_status
         WHERE status IN (?, ?) AND (last_heartbeat_at IS NULL OR last_heartbeat_at < ?)',
        ['available', 'on_call', $cutoff]
    );
    $expired = 0;
    foreach ($doctorIds as $doctorId) {
        $doctorId = (int) $doctorId;
        // Re-check inside the change so a heartbeat that just arrived wins.
        $changed = db_transaction(function () use ($doctorId, $cutoff) {
            $row = db_one('SELECT status, last_heartbeat_at FROM availability_status WHERE doctor_id = ? FOR UPDATE', [$doctorId]);
            if ($row === null || !in_array($row['status'], ['available', 'on_call'], true)) {
                return false;
            }
            if ($row['last_heartbeat_at'] !== null && $row['last_heartbeat_at'] >= $cutoff) {
                return false;
            }
            return availability_set($doctorId, 'unknown', 'system', null, 'No activity for ' . (int) setting('availability_timeout_hours', 4) . ' hours');
        });
        if ($changed) {
            $expired++;
            notify(
                $doctorId,
                'availability_expiry_warning',
                'Are you still available?',
                'We have not heard from your app for ' . $hours . ' hours, so your status was set to Unknown and you will not receive cases. Open Musawo and confirm your availability.',
                ['screen' => 'availability'],
                ['push']
            );
        }
    }
    return $expired;
}
