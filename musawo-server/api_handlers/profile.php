<?php
/**
 * API handlers: the signed-in user's own profile.
 */

/** GET /me */
function api_me_get(array $params): void
{
    json_ok(auth_user_payload(current_user()));
}

/** PUT /me (name, phone; students also registration number and emergency contact) */
function api_me_update(array $params): void
{
    $user = current_user();
    $userId = (int) $user['id'];
    [$clean, $errors] = validate(request_data(), [
        'full_name'               => 'required|string|min:3|max:150',
        'phone'                   => 'required|phone',
        'student_reg_no'          => 'string|max:40',
        'emergency_contact_name'  => 'string|max:150',
        'emergency_contact_phone' => 'phone',
    ]);
    if (!$errors && phone_taken($clean['phone'], $userId)) {
        $errors['phone'] = 'This phone number is already registered.';
    }
    $isStudent = (bool) db_value('SELECT 1 FROM student_profiles WHERE user_id = ?', [$userId]);
    if (!$errors && $isStudent && !empty($clean['student_reg_no'])
        && db_value('SELECT 1 FROM student_profiles WHERE student_reg_no = ? AND user_id <> ?', [$clean['student_reg_no'], $userId])) {
        $errors['student_reg_no'] = 'This registration number is already registered.';
    }
    if ($errors) {
        json_validation_error($errors);
    }
    db_run('UPDATE users SET full_name = ?, phone = ? WHERE id = ?', [$clean['full_name'], $clean['phone'], $userId]);
    if ($isStudent) {
        db_run(
            'UPDATE student_profiles SET student_reg_no = ?, emergency_contact_name = ?, emergency_contact_phone = ? WHERE user_id = ?',
            [$clean['student_reg_no'] ?: null, $clean['emergency_contact_name'], $clean['emergency_contact_phone'], $userId]
        );
    }
    audit_log('user.update_own', 'user', $userId);
    json_ok(auth_user_payload(db_one('SELECT * FROM users WHERE id = ?', [$userId])));
}

/** POST /me/change-password (returns fresh tokens, because every old session is ended) */
function api_me_change_password(array $params): void
{
    $user = current_user();
    [$clean, $errors] = validate(request_data(), ['current_password' => 'required|string|max:128', 'new_password' => 'required|password']);
    if (!$errors && !password_verify($clean['current_password'], $user['password_hash'])) {
        $errors['current_password'] = 'The current password is not correct.';
    }
    if (!$errors && $clean['current_password'] === $clean['new_password']) {
        $errors['new_password'] = 'Choose a password that is different from the current one.';
    }
    if ($errors) {
        json_validation_error($errors);
    }
    enforce_rate_limit('pwchange:' . $user['id'], 5, 900);
    change_password((int) $user['id'], $clean['new_password']);
    $fresh = db_one('SELECT * FROM users WHERE id = ?', [(int) $user['id']]);
    json_ok(['tokens' => issue_token_pair($fresh), 'user' => auth_user_payload($fresh)]);
}
