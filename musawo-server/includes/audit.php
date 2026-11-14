<?php
/**
 * Musawo - audit log of sensitive actions (`audit_logs`).
 *
 * Action names use "area.verb", for example:
 *   auth.login, auth.login_failed, auth.logout, auth.password_changed, auth.password_reset
 *   facility.register, facility.approve, facility.reject, facility.suspend, facility.update
 *   doctor.register, doctor.verify, doctor.reject, doctor.suspend, doctor.document_view
 *   case.create, case.view_detail, case.accept, case.decline, case.reassign, case.status
 *   user.create, user.update, user.suspend, role.update, settings.update, report.export
 */

/**
 * Write one audit entry. Never throws: a logging problem must not break the action.
 *
 * @param string   $action      e.g. 'doctor.verify'
 * @param ?string  $entityType  e.g. 'doctor', 'facility', 'case', 'user'
 * @param ?int     $entityId    id of the affected record
 * @param array    $meta        extra details (never put passwords or tokens here)
 * @param ?int     $userId      actor; defaults to the signed-in user
 * @param ?int     $facilityId  facility the action belongs to, for scoped audit views
 */
function audit_log(string $action, ?string $entityType = null, ?int $entityId = null, array $meta = [], ?int $userId = null, ?int $facilityId = null): void
{
    try {
        if ($userId === null && function_exists('current_user_id')) {
            $userId = current_user_id();
        }
        db_run(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, facility_id, ip_address, user_agent, meta)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $action,
                $entityType,
                $entityId,
                $facilityId,
                is_cli() ? null : client_ip(),
                user_agent(),
                $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ]
        );
    } catch (Throwable $ex) {
        app_log('error', 'audit_log failed: ' . $ex->getMessage(), ['action' => $action]);
    }
}
