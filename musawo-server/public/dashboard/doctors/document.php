<?php
/**
 * Auth-checked file endpoint for licence documents. Files live in storage/ outside the web root.
 * Allowed: users with doctor.view for the clinician's facility, and the clinician themselves.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
$me = require_login();
$doc = db_one('SELECT dd.*, d.facility_id FROM doctor_documents dd JOIN doctor_profiles d ON d.user_id = dd.doctor_id WHERE dd.id = ?', [(int) ($_GET['id'] ?? 0)]);
if ($doc === null) {
    abort_page(404, 'File not found');
}
$own = (int) $doc['doctor_id'] === (int) $me['id'];
if (!$own) {
    require_permission('doctor.view');
    require_facility_access((int) $doc['facility_id']);
}
audit_log('doctor.document_view', 'doctor', (int) $doc['doctor_id'], ['document_id' => (int) $doc['id']], null, (int) $doc['facility_id']);
serve_stored_file(doctor_docs_dir(), $doc['stored_name'], $doc['mime_type'], $doc['original_name']);
