<?php
/**
 * Musawo - role-based access control and facility scope.
 *
 * Everything is driven by the database (roles, permissions, role_permissions,
 * user_roles). Pages and handlers never test role names: they call
 * can('perm.key') / require_permission('perm.key').
 *
 * Scope: a Facility Admin (facility_admins) and a Doctor (doctor_profiles)
 * belong to exactly one facility and may only touch records of that facility.
 * Users holding the 'scope.all_facilities' permission (Super Admin) are not
 * restricted. Apply scope in the SQL itself with scope_where().
 */

// ---------------------------------------------------------------------------
// Permissions
// ---------------------------------------------------------------------------

/** Permission keys of a user as [perm_key => true]. Cached per request. */
function user_permissions(int $userId, bool $refresh = false): array
{
    static $cache = [];
    if ($refresh || !isset($cache[$userId])) {
        $keys = db_column(
            'SELECT DISTINCT p.perm_key
             FROM user_roles ur
             JOIN role_permissions rp ON rp.role_id = ur.role_id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE ur.user_id = ?',
            [$userId]
        );
        $cache[$userId] = array_fill_keys($keys, true);
    }
    return $cache[$userId];
}

/** Role keys of a user. For display and for the app's mode switcher only, never for access checks. */
function user_role_keys(int $userId): array
{
    return db_column(
        'SELECT r.role_key FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.id',
        [$userId]
    );
}

/** Does the user (default: the signed-in user) hold this permission? */
function can(string $permission, ?int $userId = null): bool
{
    $userId = $userId ?? current_user_id();
    if ($userId === null) {
        return false;
    }
    return isset(user_permissions($userId)[$permission]);
}

function can_any(array $permissions, ?int $userId = null): bool
{
    foreach ($permissions as $permission) {
        if (can($permission, $userId)) {
            return true;
        }
    }
    return false;
}

/** Stop with 403 unless the signed-in user holds the permission. */
function require_permission(string $permission): void
{
    if (can($permission)) {
        return;
    }
    rbac_deny('permission ' . $permission);
}

/** Stop with 403 unless the signed-in user holds at least one of the permissions. */
function require_any_permission(array $permissions): void
{
    if (can_any($permissions)) {
        return;
    }
    rbac_deny('any of ' . implode(', ', $permissions));
}

/** Shared 403 response for the dashboard and the API. */
function rbac_deny(string $what): void
{
    app_log('warning', 'Access denied', [
        'user_id' => current_user_id(),
        'needs'   => $what,
        'uri'     => $_SERVER['REQUEST_URI'] ?? '',
    ]);
    if (is_api_request()) {
        json_error('forbidden', 'You do not have permission to do this.', 403);
    }
    abort_page(403, 'Access denied', 'You do not have permission to open this page.');
}

// ---------------------------------------------------------------------------
// Facility scope
// ---------------------------------------------------------------------------

/** True when the user is not restricted to one facility. */
function has_global_scope(?int $userId = null): bool
{
    return can('scope.all_facilities', $userId);
}

/**
 * The facility a user belongs to: as Facility Admin (facility_admins) or as
 * Doctor (doctor_profiles). Null when the user belongs to no facility.
 */
function user_facility_id(?int $userId = null): ?int
{
    static $cache = [];
    $userId = $userId ?? current_user_id();
    if ($userId === null) {
        return null;
    }
    if (!array_key_exists($userId, $cache)) {
        $facilityId = db_value('SELECT facility_id FROM facility_admins WHERE user_id = ?', [$userId]);
        if ($facilityId === null) {
            $facilityId = db_value('SELECT facility_id FROM doctor_profiles WHERE user_id = ?', [$userId]);
        }
        $cache[$userId] = $facilityId === null ? null : (int) $facilityId;
    }
    return $cache[$userId];
}

/**
 * Facility restriction for the signed-in user:
 *   null -> no restriction (global scope)
 *   > 0  -> restricted to this facility
 *   0    -> belongs to no facility: must see nothing
 */
function scope_facility_id(): ?int
{
    if (has_global_scope()) {
        return null;
    }
    return user_facility_id() ?? 0;
}

/**
 * SQL fragment that enforces facility scope inside a query.
 *
 *   $params = [];
 *   $sql = 'SELECT * FROM doctor_profiles d WHERE 1=1' . scope_where('d.facility_id', $params);
 *
 * Returns '' for global scope, otherwise ' AND <column> = ?' and appends the
 * facility id to $params. The column name must be a hard-coded identifier.
 */
function scope_where(string $column, array &$params): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $column)) {
        throw new InvalidArgumentException('scope_where() expects a plain column name.');
    }
    $facilityId = scope_facility_id();
    if ($facilityId === null) {
        return '';
    }
    $params[] = $facilityId;
    return ' AND ' . $column . ' = ?';
}

/** May the signed-in user act on records of this facility? */
function can_access_facility(?int $facilityId): bool
{
    if (current_user_id() === null) {
        return false;
    }
    if (has_global_scope()) {
        return true;
    }
    $own = user_facility_id();
    return $facilityId !== null && $own !== null && $own === (int) $facilityId;
}

/**
 * Stop unless the signed-in user may act on this facility. Answers 404 rather
 * than 403 so that the existence of other facilities' records is not revealed.
 */
function require_facility_access(?int $facilityId): void
{
    if (can_access_facility($facilityId)) {
        return;
    }
    app_log('warning', 'Facility scope violation blocked', [
        'user_id'     => current_user_id(),
        'facility_id' => $facilityId,
        'uri'         => $_SERVER['REQUEST_URI'] ?? '',
    ]);
    if (is_api_request()) {
        json_error('not_found', 'The record was not found.', 404);
    }
    abort_page(404, 'Not found', 'The record was not found.');
}

// ---------------------------------------------------------------------------
// Doctors
// ---------------------------------------------------------------------------

/** Doctor profile of a user (with facility and specialty names), or null. Cached per request. */
function doctor_profile(?int $userId = null, bool $refresh = false): ?array
{
    static $cache = [];
    $userId = $userId ?? current_user_id();
    if ($userId === null) {
        return null;
    }
    if ($refresh || !array_key_exists($userId, $cache)) {
        $cache[$userId] = db_one(
            'SELECT d.*, f.name AS facility_name, f.status AS facility_status,
                    s.service_key AS specialty_key, s.name AS specialty_name
             FROM doctor_profiles d
             JOIN facilities f ON f.id = d.facility_id
             JOIN services s ON s.id = d.specialty_service_id
             WHERE d.user_id = ?',
            [$userId]
        );
    }
    return $cache[$userId];
}

/** Only verified doctors may use doctor features or receive cases. */
function is_verified_doctor(?int $userId = null): bool
{
    $profile = doctor_profile($userId);
    return $profile !== null && $profile['verification_status'] === 'verified';
}

/** Stop with 403 unless the signed-in user is a verified doctor. */
function require_verified_doctor(): array
{
    $profile = doctor_profile();
    if ($profile !== null && $profile['verification_status'] === 'verified') {
        return $profile;
    }
    $status = $profile['verification_status'] ?? 'none';
    $message = $status === 'pending_verification'
        ? 'Your account is waiting for verification by your facility.'
        : 'Your doctor account is not verified.';
    if (is_api_request()) {
        json_error('doctor_not_verified', $message, 403);
    }
    abort_page(403, 'Verification required', $message);
    return [];
}

// ---------------------------------------------------------------------------
// Case access (personal health data)
// ---------------------------------------------------------------------------

/**
 * What the signed-in user may see of a case.
 *
 * Returns ['view' => bool, 'description' => bool, 'as' => string|null].
 *   'view'        : may open the case at all
 *   'description' : may read the free-text description and the yes/no answers.
 *                   Limited to the reporting student, the ASSIGNED doctor, the
 *                   facility admin of the assigned facility, and global admins.
 *   'as'          : 'global', 'student', 'doctor', 'facility' or null
 *
 * $case needs: id, student_id, assigned_doctor_id, current_facility_id.
 */
function case_access(array $case, ?int $userId = null): array
{
    $none = ['view' => false, 'description' => false, 'as' => null];
    $userId = $userId ?? current_user_id();
    if ($userId === null) {
        return $none;
    }
    $caseId = (int) $case['id'];
    $assignedDoctor = $case['assigned_doctor_id'] !== null ? (int) $case['assigned_doctor_id'] : null;
    $currentFacility = $case['current_facility_id'] !== null ? (int) $case['current_facility_id'] : null;

    if (can('case.view_all', $userId) && has_global_scope($userId)) {
        return ['view' => true, 'description' => true, 'as' => 'global'];
    }

    if (can('case.view_own', $userId) && (int) $case['student_id'] === $userId) {
        return ['view' => true, 'description' => true, 'as' => 'student'];
    }

    if (can('case.view_assigned', $userId)) {
        if ($assignedDoctor === $userId) {
            return ['view' => true, 'description' => true, 'as' => 'doctor'];
        }
        $notified = db_value('SELECT 1 FROM case_assignments WHERE case_id = ? AND doctor_id = ? LIMIT 1', [$caseId, $userId]);
        if ($notified) {
            // Notified but not (yet) the assigned doctor: enough to decide, no free text.
            return ['view' => true, 'description' => false, 'as' => 'doctor'];
        }
    }

    if (can('case.view_facility', $userId)) {
        $own = user_facility_id($userId);
        if ($own !== null) {
            if ($currentFacility === $own) {
                return ['view' => true, 'description' => $assignedDoctor !== null, 'as' => 'facility'];
            }
            $routedHere = db_value('SELECT 1 FROM case_assignments WHERE case_id = ? AND facility_id = ? LIMIT 1', [$caseId, $own]);
            if ($routedHere) {
                // The case passed through this facility in an earlier round and moved on.
                return ['view' => true, 'description' => false, 'as' => 'facility'];
            }
        }
    }

    return $none;
}

/**
 * Stop with 404 unless the signed-in user may open the case.
 * Returns the case_access() result for the caller to honour 'description'.
 */
function require_case_access(array $case): array
{
    $access = case_access($case);
    if ($access['view']) {
        return $access;
    }
    app_log('warning', 'Case access blocked', ['user_id' => current_user_id(), 'case_id' => $case['id'] ?? null]);
    if (is_api_request()) {
        json_error('not_found', 'The case was not found.', 404);
    }
    abort_page(404, 'Not found', 'The case was not found.');
    return [];
}

/**
 * SQL fragment limiting a case query (alias c = emergency_cases) to what the
 * signed-in user may see:
 *   global administrators       everything
 *   facility staff with case.view_facility   cases at, or once routed to, their facility
 *   clinicians (case.view_assigned)          cases they were alerted about or are assigned to
 *   anyone else                 nothing
 * Appends its parameters to $params.
 */
function case_scope_where(array &$params, string $alias = 'c'): string
{
    $userId = current_user_id();
    if ($userId === null) {
        return ' AND 1 = 0';
    }
    if (can('case.view_all') && has_global_scope()) {
        return '';
    }
    $facilityId = user_facility_id();
    if (can('case.view_facility') && $facilityId !== null) {
        $params[] = $facilityId;
        $params[] = $facilityId;
        return " AND ($alias.current_facility_id = ? OR EXISTS (SELECT 1 FROM case_assignments sca WHERE sca.case_id = $alias.id AND sca.facility_id = ?))";
    }
    if (can('case.view_assigned')) {
        $params[] = $userId;
        $params[] = $userId;
        return " AND ($alias.assigned_doctor_id = ? OR EXISTS (SELECT 1 FROM case_assignments sca WHERE sca.case_id = $alias.id AND sca.doctor_id = ?))";
    }
    return ' AND 1 = 0';
}
