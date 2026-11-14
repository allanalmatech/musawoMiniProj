<?php
/**
 * Musawo - account workflows shared by the API and the dashboard:
 * student and doctor sign-up, facility registration, doctor verification
 * and facility approval.
 */

const DOCTOR_CADRES = ['doctor', 'clinical_officer', 'nurse', 'midwife'];
const FACILITY_TYPES = ['hospital', 'clinic', 'health_centre'];

/** Licensing council for a cadre in Uganda. */
function cadre_council(string $cadre): string
{
    switch ($cadre) {
        case 'doctor':
            return 'UMDPC';
        case 'clinical_officer':
            return 'AHPC';
        default:
            return 'UNMC';
    }
}

function active_services(): array
{
    return db_all('SELECT id, service_key, name FROM services WHERE is_active = 1 ORDER BY sort_order, id');
}

/** Send the email-verification message. Never throws. */
function send_verification_email(int $userId): void
{
    try {
        $user = db_one('SELECT * FROM users WHERE id = ?', [$userId]);
        if ($user !== null && $user['email_verified_at'] === null) {
            mail_email_verification($user, create_email_verification($userId));
        }
    } catch (Throwable $ex) {
        app_log('error', 'Verification email failed: ' . $ex->getMessage(), ['user_id' => $userId]);
    }
}

/** Field errors for an email / phone that is already registered. */
function account_uniqueness_errors(string $email, string $phone, ?int $exceptUserId = null): array
{
    $errors = [];
    if (email_taken($email, $exceptUserId)) {
        $errors['email'] = 'This email address is already registered.';
    }
    if (phone_taken($phone, $exceptUserId)) {
        $errors['phone'] = 'This phone number is already registered.';
    }
    return $errors;
}

// ---------------------------------------------------------------------------
// Students
// ---------------------------------------------------------------------------

/** Validation rules for student sign-up (API). */
function student_registration_rules(): array
{
    return [
        'full_name'               => 'required|string|min:3|max:150',
        'email'                   => 'required|email|max:190',
        'phone'                   => 'required|phone',
        'password'                => 'required|password',
        'student_reg_no'          => 'string|max:40',
        'emergency_contact_name'  => 'string|max:150',
        'emergency_contact_phone' => 'phone',
        'consent'                 => 'required|bool',
    ];
}

/**
 * Create a student account. $clean comes from validate() with the rules above.
 * Returns ['ok' => true, 'user_id' => int] or ['ok' => false, 'errors' => [...]].
 */
function register_student(array $clean): array
{
    $errors = account_uniqueness_errors($clean['email'], $clean['phone']);
    if ($clean['consent'] !== true) {
        $errors['consent'] = 'You must accept the privacy notice to create an account.';
    }
    if (!empty($clean['student_reg_no']) && db_value('SELECT 1 FROM student_profiles WHERE student_reg_no = ?', [$clean['student_reg_no']])) {
        $errors['student_reg_no'] = 'This registration number is already registered.';
    }
    if ($errors) {
        return ['ok' => false, 'errors' => $errors];
    }
    $userId = db_transaction(function () use ($clean) {
        $userId = create_user($clean['full_name'], $clean['email'], $clean['phone'], $clean['password'], 'student');
        db_run(
            'INSERT INTO student_profiles (user_id, student_reg_no, emergency_contact_name, emergency_contact_phone, consent_accepted_at, consent_version)
             VALUES (?, ?, ?, ?, NOW(), ?)',
            [$userId, $clean['student_reg_no'] ?: null, $clean['emergency_contact_name'], $clean['emergency_contact_phone'], (string) setting('privacy_notice_version', '1.0')]
        );
        return $userId;
    });
    audit_log('user.register', 'user', $userId, ['role' => 'student'], $userId);
    send_verification_email($userId);
    return ['ok' => true, 'user_id' => $userId];
}

// ---------------------------------------------------------------------------
// Doctors
// ---------------------------------------------------------------------------

function doctor_registration_rules(): array
{
    return [
        'full_name'            => 'required|string|min:3|max:150',
        'email'                => 'required|email|max:190',
        'phone'                => 'required|phone',
        'password'             => 'required|password',
        'facility_id'          => 'required|int',
        'cadre'                => 'required|in:' . implode(',', DOCTOR_CADRES),
        'specialty_service_id' => 'required|int',
        'licence_number'       => 'required|string|min:3|max:80',
    ];
}

/**
 * Create a doctor account under an approved facility. The account starts as
 * pending_verification and receives no cases until the Facility Admin verifies it.
 * $file is the optional licence document from $_FILES.
 */
function register_doctor(array $clean, ?array $file = null): array
{
    $errors = account_uniqueness_errors($clean['email'], $clean['phone']);
    if (!db_value('SELECT 1 FROM facilities WHERE id = ? AND status = \'approved\'', [$clean['facility_id']])) {
        $errors['facility_id'] = 'Choose an approved facility.';
    }
    if (!db_value('SELECT 1 FROM services WHERE id = ? AND is_active = 1', [$clean['specialty_service_id']])) {
        $errors['specialty_service_id'] = 'Choose a valid specialty.';
    }
    if (db_value('SELECT 1 FROM doctor_profiles WHERE cadre = ? AND licence_number = ?', [$clean['cadre'], $clean['licence_number']])) {
        $errors['licence_number'] = 'This licence number is already registered.';
    }
    if ($errors) {
        return ['ok' => false, 'errors' => $errors];
    }

    $upload = null;
    if (upload_present($file)) {
        $upload = handle_upload($file, doctor_docs_dir());
        if (!$upload['ok']) {
            return ['ok' => false, 'errors' => ['licence_document' => $upload['error']]];
        }
    }

    try {
        $userId = db_transaction(function () use ($clean, $upload) {
            $userId = create_user($clean['full_name'], $clean['email'], $clean['phone'], $clean['password'], 'doctor', 'pending');
            db_run(
                'INSERT INTO doctor_profiles (user_id, facility_id, cadre, specialty_service_id, licence_number, licensing_council, verification_status)
                 VALUES (?, ?, ?, ?, ?, ?, \'pending_verification\')',
                [$userId, $clean['facility_id'], $clean['cadre'], $clean['specialty_service_id'], $clean['licence_number'], cadre_council($clean['cadre'])]
            );
            db_run('INSERT INTO availability_status (doctor_id, status, source) VALUES (?, \'off_duty\', \'system\')', [$userId]);
            if ($upload !== null) {
                db_run(
                    'INSERT INTO doctor_documents (doctor_id, doc_type, original_name, stored_name, mime_type, size_bytes, sha256)
                     VALUES (?, \'practising_licence\', ?, ?, ?, ?, ?)',
                    [$userId, $upload['original_name'], $upload['stored_name'], $upload['mime_type'], $upload['size_bytes'], $upload['sha256']]
                );
            }
            return $userId;
        });
    } catch (Throwable $ex) {
        if ($upload !== null) {
            delete_stored_file(doctor_docs_dir(), $upload['stored_name']);
        }
        throw $ex;
    }
    audit_log('doctor.register', 'doctor', $userId, ['facility_id' => $clean['facility_id'], 'cadre' => $clean['cadre']], $userId, (int) $clean['facility_id']);
    send_verification_email($userId);
    return ['ok' => true, 'user_id' => $userId];
}

/**
 * Verify, reject, suspend or reinstate a doctor. The caller has checked the
 * permission and that the doctor belongs to the caller's facility.
 * $action: 'verify' | 'reject' | 'suspend' | 'reinstate'. A reason is required for reject.
 * Returns ['ok' => bool, 'message' => string].
 */
function doctor_decide(int $doctorUserId, string $action, int $byUserId, ?string $reason = null): array
{
    $profile = doctor_profile($doctorUserId, true);
    if ($profile === null) {
        return ['ok' => false, 'message' => 'The doctor was not found.'];
    }
    $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null;
    $current = $profile['verification_status'];
    $facilityId = (int) $profile['facility_id'];

    if ($action === 'verify' || $action === 'reinstate') {
        $allowedFrom = $action === 'verify' ? ['pending_verification', 'rejected'] : ['suspended'];
        if (!in_array($current, $allowedFrom, true)) {
            return ['ok' => false, 'message' => 'This doctor cannot be ' . ($action === 'verify' ? 'verified' : 'reinstated') . ' from the status "' . humanize($current) . '".'];
        }
        db_run('UPDATE doctor_profiles SET verification_status = \'verified\', verified_by = ?, verified_at = NOW(), rejection_reason = NULL WHERE user_id = ?', [$byUserId, $doctorUserId]);
        db_run('UPDATE users SET status = \'active\' WHERE id = ? AND status = \'pending\'', [$doctorUserId]);
        audit_log('doctor.' . $action, 'doctor', $doctorUserId, [], $byUserId, $facilityId);
        notify($doctorUserId, 'doctor_verified', 'Your account is verified',
            $profile['facility_name'] . ' has verified your Musawo account. Set your availability in the app to start receiving emergency cases.',
            ['screen' => 'availability', 'sms_fallback' => false], ['push', 'email']);
        doctor_profile($doctorUserId, true);
        return ['ok' => true, 'message' => 'The doctor has been ' . ($action === 'verify' ? 'verified' : 'reinstated') . '.'];
    }

    if ($action === 'reject') {
        if ($current !== 'pending_verification') {
            return ['ok' => false, 'message' => 'Only a doctor waiting for verification can be rejected.'];
        }
        if ($reason === null) {
            return ['ok' => false, 'message' => 'Give a reason for the rejection.'];
        }
        db_run('UPDATE doctor_profiles SET verification_status = \'rejected\', verified_by = ?, verified_at = NOW(), rejection_reason = ? WHERE user_id = ?', [$byUserId, $reason, $doctorUserId]);
        audit_log('doctor.reject', 'doctor', $doctorUserId, ['reason' => $reason], $byUserId, $facilityId);
        notify($doctorUserId, 'doctor_rejected', 'Your account was not verified',
            $profile['facility_name'] . ' could not verify your Musawo account. Reason: ' . $reason,
            ['screen' => 'verification', 'sms_fallback' => false], ['push', 'email']);
        doctor_profile($doctorUserId, true);
        return ['ok' => true, 'message' => 'The doctor has been rejected.'];
    }

    if ($action === 'suspend') {
        if ($current !== 'verified') {
            return ['ok' => false, 'message' => 'Only a verified doctor can be suspended.'];
        }
        db_run('UPDATE doctor_profiles SET verification_status = \'suspended\', verified_by = ?, verified_at = NOW(), rejection_reason = ? WHERE user_id = ?', [$byUserId, $reason, $doctorUserId]);
        availability_set($doctorUserId, 'off_duty', 'system', $byUserId, 'Suspended');
        db_run('UPDATE case_assignments SET response = \'expired\', responded_at = NOW() WHERE doctor_id = ? AND response = \'pending\'', [$doctorUserId]);
        audit_log('doctor.suspend', 'doctor', $doctorUserId, ['reason' => $reason], $byUserId, $facilityId);
        doctor_profile($doctorUserId, true);
        return ['ok' => true, 'message' => 'The doctor has been suspended and will receive no cases.'];
    }

    return ['ok' => false, 'message' => 'Unknown action.'];
}

// ---------------------------------------------------------------------------
// Facilities
// ---------------------------------------------------------------------------

function facility_rules(): array
{
    return [
        'name'            => 'required|string|min:3|max:190',
        'type'            => 'required|in:' . implode(',', FACILITY_TYPES),
        'licence_number'  => 'required|string|min:3|max:80',
        'district'        => 'required|string|max:100',
        'address'         => 'required|string|max:255',
        'lat'             => 'required|lat',
        'lng'             => 'required|lng',
        'emergency_phone' => 'required|phone',
        'email'           => 'required|email|max:190',
        'is_24_7'         => 'bool',
    ];
}

/**
 * Read the opening-hours part of a form: hours[1..7][closed|opens|closes].
 * Returns [rows, errorMessage|null]; rows are ready for facility_save_hours().
 */
function facility_hours_from_input($hours): array
{
    $rows = [];
    for ($day = 1; $day <= 7; $day++) {
        $in = is_array($hours) && isset($hours[$day]) && is_array($hours[$day]) ? $hours[$day] : [];
        $closed = !empty($in['closed']);
        $opens = trim((string) ($in['opens'] ?? ''));
        $closes = trim((string) ($in['closes'] ?? ''));
        if ($closed || ($opens === '' && $closes === '')) {
            $rows[] = ['weekday' => $day, 'is_closed' => 1, 'opens_at' => null, 'closes_at' => null];
            continue;
        }
        foreach ([$opens, $closes] as $time) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time)) {
                return [[], 'Enter opening and closing times as HH:MM for every open day.'];
            }
        }
        if (substr($opens, 0, 5) === substr($closes, 0, 5)) {
            return [[], 'Opening and closing time cannot be the same. Tick "Open 24/7" for a facility that never closes.'];
        }
        $rows[] = ['weekday' => $day, 'is_closed' => 0, 'opens_at' => substr($opens, 0, 5) . ':00', 'closes_at' => substr($closes, 0, 5) . ':00'];
    }
    return [$rows, null];
}

function facility_save_hours(int $facilityId, array $rows): void
{
    db_run('DELETE FROM facility_hours WHERE facility_id = ?', [$facilityId]);
    foreach ($rows as $row) {
        db_run(
            'INSERT INTO facility_hours (facility_id, weekday, is_closed, opens_at, closes_at) VALUES (?, ?, ?, ?, ?)',
            [$facilityId, $row['weekday'], $row['is_closed'], $row['opens_at'], $row['closes_at']]
        );
    }
}

function facility_save_services(int $facilityId, array $serviceIds): void
{
    db_run('DELETE FROM facility_services WHERE facility_id = ?', [$facilityId]);
    $valid = array_map('intval', db_column('SELECT id FROM services WHERE is_active = 1'));
    foreach (array_intersect(clean_id_list($serviceIds), $valid) as $serviceId) {
        db_run('INSERT INTO facility_services (facility_id, service_id) VALUES (?, ?)', [$facilityId, $serviceId]);
    }
}

/**
 * Public facility registration: creates the facility (pending) and its first
 * Facility Admin account. $facility and $admin come from validate().
 * Returns ['ok' => true, 'facility_id', 'user_id'] or ['ok' => false, 'errors' => [...]].
 */
function register_facility(array $facility, array $admin, array $serviceIds, array $hourRows): array
{
    $errors = [];
    foreach (account_uniqueness_errors($admin['admin_email'], $admin['admin_phone']) as $field => $message) {
        $errors['admin_' . $field] = $message;
    }
    if (db_value('SELECT 1 FROM facilities WHERE licence_number = ?', [$facility['licence_number']])) {
        $errors['licence_number'] = 'A facility with this licence number is already registered.';
    }
    if (!clean_id_list($serviceIds)) {
        $errors['services'] = 'Choose at least one service.';
    }
    if ($errors) {
        return ['ok' => false, 'errors' => $errors];
    }
    $ids = db_transaction(function () use ($facility, $admin, $serviceIds, $hourRows) {
        $facilityId = db_insert(
            'INSERT INTO facilities (name, type, licence_number, district, address, lat, lng, emergency_phone, email, is_24_7, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\')',
            [$facility['name'], $facility['type'], $facility['licence_number'], $facility['district'], $facility['address'],
             (string) $facility['lat'], (string) $facility['lng'], $facility['emergency_phone'], $facility['email'], $facility['is_24_7'] ? 1 : 0]
        );
        facility_save_services($facilityId, $serviceIds);
        if (!$facility['is_24_7']) {
            facility_save_hours($facilityId, $hourRows);
        }
        $userId = create_user($admin['admin_name'], $admin['admin_email'], $admin['admin_phone'], $admin['admin_password'], 'facility_admin');
        db_run('INSERT INTO facility_admins (user_id, facility_id, is_primary) VALUES (?, ?, 1)', [$userId, $facilityId]);
        return [$facilityId, $userId];
    });
    audit_log('facility.register', 'facility', $ids[0], ['name' => $facility['name']], $ids[1], $ids[0]);
    send_verification_email($ids[1]);
    return ['ok' => true, 'facility_id' => $ids[0], 'user_id' => $ids[1]];
}

/**
 * Approve, reject, suspend or reinstate a facility (Super Admin).
 * A reason is required for reject and suspend. Facility admins are told by email and inbox.
 */
function facility_decide(int $facilityId, string $action, int $byUserId, ?string $reason = null): array
{
    $facility = db_one('SELECT * FROM facilities WHERE id = ?', [$facilityId]);
    if ($facility === null) {
        return ['ok' => false, 'message' => 'The facility was not found.'];
    }
    $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null;
    $map = [
        'approve'   => ['from' => ['pending', 'rejected'], 'to' => 'approved', 'done' => 'approved'],
        'reject'    => ['from' => ['pending'], 'to' => 'rejected', 'done' => 'rejected'],
        'suspend'   => ['from' => ['approved'], 'to' => 'suspended', 'done' => 'suspended'],
        'reinstate' => ['from' => ['suspended'], 'to' => 'approved', 'done' => 'reinstated'],
    ];
    if (!isset($map[$action])) {
        return ['ok' => false, 'message' => 'Unknown action.'];
    }
    if (!in_array($facility['status'], $map[$action]['from'], true)) {
        return ['ok' => false, 'message' => 'A facility that is "' . $facility['status'] . '" cannot be ' . $map[$action]['done'] . '.'];
    }
    if (in_array($action, ['reject', 'suspend'], true) && $reason === null) {
        return ['ok' => false, 'message' => 'Give a reason.'];
    }
    db_run(
        'UPDATE facilities SET status = ?, status_reason = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?',
        [$map[$action]['to'], in_array($action, ['reject', 'suspend'], true) ? $reason : null, $byUserId, $facilityId]
    );
    audit_log('facility.' . $action, 'facility', $facilityId, ['reason' => $reason], $byUserId, $facilityId);

    $login = full_url('/dashboard/login.php');
    foreach (facility_admin_user_ids($facilityId) as $adminId) {
        if ($map[$action]['to'] === 'approved') {
            notify($adminId, 'facility_approved', $facility['name'] . ' is approved',
                'Your facility is now live on Musawo. It appears on the student map and can receive emergency cases once verified clinicians set themselves available.',
                ['facility_id' => $facilityId, 'url' => $login, 'url_text' => 'Open the dashboard', 'sms_fallback' => false], ['push', 'email']);
        } else {
            notify($adminId, 'facility_rejected', $facility['name'] . ' was ' . $map[$action]['done'],
                'Your facility registration on Musawo was ' . $map[$action]['done'] . '. Reason: ' . $reason,
                ['facility_id' => $facilityId, 'sms_fallback' => false], ['push', 'email']);
        }
    }
    return ['ok' => true, 'message' => 'The facility has been ' . $map[$action]['done'] . '.'];
}
