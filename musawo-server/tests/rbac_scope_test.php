<?php
/** RBAC from the database and facility scope, in the SQL and for personal health data. */
$user = function (int $id): array {
    return db_one('SELECT * FROM users WHERE id = ?', [$id]);
};
t(can('settings.manage', 1) && can('scope.all_facilities', 1), 'super admin has every permission');
t(can('doctor.verify', 2) && !can('facility.approve', 2) && !can('case.view_all', 2) && !can('scope.all_facilities', 2), 'facility admin: facility permissions only');
t(can('case.accept', 6) && !can('doctor.verify', 6), 'doctor: case permissions, no admin');
t(can('case.create', 16) && !can('dashboard.access', 16) && !can('case.accept', 16), 'student: report only, no dashboard');

// Permission changes in the database take effect without code changes
$pid = (int) db_value("SELECT id FROM permissions WHERE perm_key = 'report.view_facility'");
db_run('DELETE FROM role_permissions WHERE role_id = 2 AND permission_id = ?', [$pid]);
t(!can('report.view_facility', 3) || !isset(user_permissions(3, true)['report.view_facility']), 'removing a permission from a role takes effect');
db_run('INSERT INTO role_permissions (role_id, permission_id) VALUES (2, ?)', [$pid]);
user_permissions(3, true);

// Facility scope
auth_set_user($user(2)); // Facility Admin of facility 1
$params = [];
$doctors = db_column('SELECT d.user_id FROM doctor_profiles d WHERE 1 = 1' . scope_where('d.facility_id', $params) . ' ORDER BY d.user_id', $params);
t(array_map('intval', $doctors) === [6, 7, 8, 14], 'facility admin 1 lists only facility 1 clinicians');
t(can_access_facility(1) && !can_access_facility(2) && !can_access_facility(null), 'facility admin 1 cannot touch facility 2');
auth_set_user($user(1));
$params = [];
t(scope_where('d.facility_id', $params) === '' && can_access_facility(3), 'super admin is not scoped');
auth_set_user($user(16));
$params = [];
scope_where('d.facility_id', $params);
t($params === [0], 'a user without a facility matches nothing');
auth_set_user(null);

// Case visibility and personal health data
make_routing_predictable();
$r = case_create(16, ['category_id' => category_id('injury_trauma'), 'answers' => answers_for(category_id('injury_trauma')), 'lat' => -0.6152, 'lng' => 30.6582, 'description' => 'Fell down the stairs']);
$caseId = (int) $r['case']['id'];
$matrix = function () use ($caseId): array {
    $case = db_one('SELECT * FROM emergency_cases WHERE id = ?', [$caseId]);
    $out = [];
    foreach ([1, 16, 17, 6, 7, 12, 2, 5, 14] as $uid) {
        $a = case_access($case, $uid);
        $out[$uid] = ($a['view'] ? 'V' : '-') . ($a['description'] ? 'D' : '-');
    }
    return $out;
};
t($matrix() === [1 => 'VD', 16 => 'VD', 17 => '--', 6 => 'V-', 7 => 'V-', 12 => '--', 2 => 'V-', 5 => '--', 14 => '--'],
    'before acceptance: notified clinicians and the facility admin see the case but not the description ' . json_encode($matrix()));
case_accept($caseId, 6);
t($matrix() === [1 => 'VD', 16 => 'VD', 17 => '--', 6 => 'VD', 7 => 'V-', 12 => '--', 2 => 'VD', 5 => '--', 14 => '--'],
    'after acceptance: only the assigned clinician, their facility admin, the student and the super admin read the description ' . json_encode($matrix()));

// case_scope_where() for lists
auth_set_user($user(5)); // admin of facility 4
$params = [];
t((int) db_value('SELECT COUNT(*) FROM emergency_cases c WHERE 1 = 1' . case_scope_where($params), $params) === 0, 'facility 4 admin sees no facility 1 case in lists');
auth_set_user($user(2));
$params = [];
t((int) db_value('SELECT COUNT(*) FROM emergency_cases c WHERE 1 = 1' . case_scope_where($params), $params) === 1, 'facility 1 admin sees it');
auth_set_user(null);

// Pending clinicians
t(!is_verified_doctor(14) && is_verified_doctor(6), 'pending clinician is not verified');
