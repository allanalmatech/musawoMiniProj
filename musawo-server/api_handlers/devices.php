<?php
/**
 * API handlers: push device tokens and the heartbeat.
 */

/** POST /devices (register or refresh this device's FCM token) */
function api_device_register(array $params): void
{
    [$clean, $errors] = validate(request_data(), [
        'token'       => 'required|string|min:20|max:1024',
        'platform'    => 'required|in:android,ios,web',
        'device_name' => 'string|max:100',
        'app_version' => 'string|max:30',
    ]);
    if ($errors) {
        json_validation_error($errors);
    }
    $userId = current_user_id();
    // A token belongs to one device: if another account used this phone before, it moves to the new user.
    db_run(
        'INSERT INTO device_tokens (user_id, token, token_hash, platform, device_name, app_version, is_active, last_used_at)
         VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
         ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), token = VALUES(token), platform = VALUES(platform),
            device_name = VALUES(device_name), app_version = VALUES(app_version), is_active = 1, last_used_at = NOW()',
        [$userId, $clean['token'], token_hash($clean['token']), $clean['platform'], $clean['device_name'], $clean['app_version']]
    );
    json_ok(['registered' => true], 201);
}

/** DELETE /devices/{token} */
function api_device_delete(array $params): void
{
    $removed = db_exec('DELETE FROM device_tokens WHERE token_hash = ? AND user_id = ?', [token_hash((string) $params['token']), current_user_id()]);
    json_ok(['removed' => $removed > 0]);
}

/** POST /heartbeat (every 10 minutes while the app is open, and on resume) */
function api_heartbeat(array $params): void
{
    $userId = current_user_id();
    db_run('UPDATE users SET last_seen_at = NOW() WHERE id = ?', [$userId]);
    $availability = null;
    if (is_verified_doctor($userId)) {
        availability_heartbeat($userId);
        $availability = availability_public($userId);
    }
    json_ok([
        'server_time'          => now(),
        'availability'         => $availability,
        'unread_notifications' => notifications_unread_count($userId),
    ]);
}
