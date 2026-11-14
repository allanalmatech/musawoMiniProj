<?php
/**
 * Musawo - notifications.
 *
 * notify() is the single entry point. For every notification it:
 *   1. ALWAYS writes a row to `notifications` (the in-app inbox is the source of truth)
 *   2. sends an FCM push to all of the user's active devices and removes dead tokens
 *   3. sends an SMS when 'sms' was requested, OR automatically when the push
 *      could not be delivered. For case_new alerts an SMS also goes out when
 *      the doctor has not opened the alert within 30 seconds
 *      (notify_sms_fallback_due(), run by cron and by the case status poll)
 *   4. sends an email when 'email' was requested (account events)
 *   5. logs every attempt in `notification_deliveries`; cron retries failures
 *      up to three times with backoff (notify_retry_failed())
 *
 * Call notify() AFTER the database transaction that caused it has committed:
 * it talks to external services and must not hold row locks.
 */

const NOTIFICATION_TYPES = [
    'case_new', 'case_escalated', 'case_assigned', 'case_status_update', 'case_cancelled',
    'doctor_verified', 'doctor_rejected', 'facility_approved', 'facility_rejected',
    'availability_expiry_warning', 'unassigned_alert',
];
const NOTIFY_MAX_RETRIES = 3;
/** Seconds to wait before retry 1, 2 and 3. */
const NOTIFY_BACKOFF_SECONDS = [60, 300, 900];

/**
 * Create and deliver a notification.
 *
 * @param int    $userId   recipient
 * @param string $type     one of NOTIFICATION_TYPES
 * @param array  $data     extra payload for the app (case_id, case_ref, url ...).
 *                         'sms_fallback' => false switches off the automatic SMS when the push fails.
 * @param array  $channels any of 'push', 'sms', 'email'. The inbox row is always written.
 * @return int notification id (0 when the user does not exist)
 */
function notify(int $userId, string $type, string $title, string $body, array $data = [], array $channels = ['push']): int
{
    if (!in_array($type, NOTIFICATION_TYPES, true)) {
        throw new InvalidArgumentException('Unknown notification type: ' . $type);
    }
    $user = db_one('SELECT id, full_name, email, phone, status FROM users WHERE id = ?', [$userId]);
    if ($user === null) {
        return 0;
    }
    $channels = array_values(array_unique(array_intersect($channels, ['push', 'sms', 'email'])));
    // Informational messages pass 'sms_fallback' => false in $data: a failed push then stays inbox-only.
    $smsFallback = ($data['sms_fallback'] ?? true) !== false;
    unset($data['sms_fallback']);
    $caseId = isset($data['case_id']) ? (int) $data['case_id'] : null;
    $title = mb_substr($title, 0, 190);
    $body = mb_substr($body, 0, 1000);

    // case_new: remember when the "not opened within 30 s" SMS becomes due.
    $fallbackDue = ($type === 'case_new' && in_array('push', $channels, true))
        ? date('Y-m-d H:i:s', time() + max(5, (int) setting('sms_fallback_delay_seconds', 30)))
        : null;

    $notificationId = db_insert(
        'INSERT INTO notifications (user_id, type, title, body, data, case_id, channels, sms_fallback_due_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$userId, $type, $title, $body, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $caseId, implode(',', $channels), $fallbackDue]
    );
    $data['notification_id'] = $notificationId;

    if ($user['status'] === 'suspended') {
        return $notificationId; // inbox only
    }

    try {
        $pushDelivered = null;
        if (in_array('push', $channels, true)) {
            $pushDelivered = notify_push($notificationId, $user, $type, $title, $body, $data);
        }
        if (in_array('sms', $channels, true) || ($pushDelivered === false && $smsFallback)) {
            notify_sms($notificationId, $user, notify_sms_text($title, $body));
            if ($fallbackDue !== null) {
                db_run('UPDATE notifications SET sms_fallback_done = 1 WHERE id = ?', [$notificationId]);
            }
        }
        if (in_array('email', $channels, true)) {
            notify_email($notificationId, $user, $title, $body, $data);
        }
    } catch (Throwable $ex) {
        app_log('error', 'notify() delivery error: ' . $ex->getMessage(), ['notification_id' => $notificationId, 'type' => $type]);
    }

    return $notificationId;
}

/** notify() for several users. Returns the notification ids. */
function notify_many(array $userIds, string $type, string $title, string $body, array $data = [], array $channels = ['push']): array
{
    $ids = [];
    foreach (array_unique(array_map('intval', $userIds)) as $userId) {
        $ids[] = notify($userId, $type, $title, $body, $data, $channels);
    }
    return $ids;
}

/** Text of a fallback SMS. */
function notify_sms_text(string $title, string $body): string
{
    return mb_substr('Musawo: ' . rtrim($title, '. ') . '. ' . $body, 0, 300);
}

/** Insert one row into notification_deliveries. */
function notify_log_delivery(int $notificationId, string $channel, ?string $destination, string $status, int $attempt, ?string $messageId, ?string $response, ?string $errorCode, ?int $retryInSeconds): int
{
    return db_insert(
        'INSERT INTO notification_deliveries (notification_id, channel, destination, status, attempt, provider_message_id, provider_response, error_code, next_retry_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $notificationId,
            $channel,
            $destination !== null ? mb_substr($destination, 0, 255) : null,
            $status,
            $attempt,
            $messageId !== null ? mb_substr($messageId, 0, 190) : null,
            $response !== null ? mb_substr($response, 0, 2000) : null,
            $errorCode !== null ? mb_substr($errorCode, 0, 80) : null,
            $retryInSeconds !== null ? date('Y-m-d H:i:s', time() + $retryInSeconds) : null,
        ]
    );
}

/** Seconds until the next retry after a failed attempt, or null when no retry is left. */
function notify_backoff(int $failedAttempt, bool $retryable): ?int
{
    if (!$retryable || $failedAttempt > NOTIFY_MAX_RETRIES) {
        return null;
    }
    return NOTIFY_BACKOFF_SECONDS[$failedAttempt - 1] ?? null;
}

/**
 * Push to every active device of the user. Returns true when at least one
 * device accepted the message, false when none did (no device, not configured, all failed).
 */
function notify_push(int $notificationId, array $user, string $type, string $title, string $body, array $data): bool
{
    $devices = db_all('SELECT id, token, platform FROM device_tokens WHERE user_id = ? AND is_active = 1', [(int) $user['id']]);
    if (!$devices) {
        notify_log_delivery($notificationId, 'push', null, 'skipped', 1, null, 'The user has no registered device.', 'no_device', null);
        return false;
    }
    if (!fcm_configured()) {
        notify_log_delivery($notificationId, 'push', null, 'skipped', 1, null, 'FCM is not configured.', 'not_configured', null);
        return false;
    }

    $anySent = false;
    foreach ($devices as $device) {
        $result = fcm_send($device['token'], $device['platform'], $type, $title, $body, $data);
        notify_log_delivery(
            $notificationId,
            'push',
            'device:' . $device['id'],
            $result['ok'] ? 'sent' : 'failed',
            1,
            $result['message_id'],
            $result['response'],
            $result['error_code'],
            $result['ok'] ? null : notify_backoff(1, $result['retryable'])
        );
        if ($result['ok']) {
            $anySent = true;
            db_run('UPDATE device_tokens SET last_used_at = NOW() WHERE id = ?', [(int) $device['id']]);
        } elseif ($result['invalid_token']) {
            db_run('DELETE FROM device_tokens WHERE id = ?', [(int) $device['id']]);
        }
    }
    if ($anySent) {
        db_run('UPDATE notifications SET delivered_at = COALESCE(delivered_at, NOW()) WHERE id = ?', [$notificationId]);
    }
    return $anySent;
}

/** Send and log one SMS for a notification. Returns true when the provider accepted it. */
function notify_sms(int $notificationId, array $user, string $text, int $attempt = 1): bool
{
    $result = sms_send((string) $user['phone'], $text);
    notify_log_delivery(
        $notificationId,
        'sms',
        (string) $user['phone'],
        $result['ok'] ? 'sent' : ($result['skipped'] ? 'skipped' : 'failed'),
        $attempt,
        $result['message_id'],
        $result['response'],
        $result['error_code'],
        ($result['ok'] || $result['skipped']) ? null : notify_backoff($attempt, $result['retryable'])
    );
    return $result['ok'];
}

/** Send and log one email for a notification. */
function notify_email(int $notificationId, array $user, string $title, string $body, array $data, int $attempt = 1): bool
{
    $url = isset($data['url']) && is_string($data['url']) ? $data['url'] : null;
    $result = mail_notification($user, $title, $body, $url, isset($data['url_text']) ? (string) $data['url_text'] : null);
    notify_log_delivery(
        $notificationId,
        'email',
        (string) $user['email'],
        $result['ok'] ? 'sent' : ($result['skipped'] ? 'skipped' : 'failed'),
        $attempt,
        null,
        $result['error'],
        $result['ok'] ? null : ($result['skipped'] ? 'not_configured' : 'smtp_error'),
        ($result['ok'] || $result['skipped']) ? null : notify_backoff($attempt, true)
    );
    return $result['ok'];
}

// ---------------------------------------------------------------------------
// Cron work
// ---------------------------------------------------------------------------

/**
 * Retry failed deliveries whose backoff has elapsed (up to NOTIFY_MAX_RETRIES
 * retries each). Alerts that no longer matter (case already taken, notification
 * already read) are skipped. Returns the number of deliveries retried.
 */
function notify_retry_failed(int $limit = 50): int
{
    $rows = db_all(
        'SELECT d.id, d.notification_id, d.channel, d.destination, d.attempt,
                n.user_id, n.type, n.title, n.body, n.data, n.case_id, n.read_at
         FROM notification_deliveries d
         JOIN notifications n ON n.id = d.notification_id
         WHERE d.status = ? AND d.next_retry_at IS NOT NULL AND d.next_retry_at <= NOW() AND d.attempt <= ?
         ORDER BY d.id
         LIMIT ' . max(1, (int) $limit),
        ['failed', NOTIFY_MAX_RETRIES]
    );
    $retried = 0;
    foreach ($rows as $row) {
        // Claim the row so two overlapping cron runs cannot retry it twice.
        if (db_exec('UPDATE notification_deliveries SET next_retry_at = NULL WHERE id = ? AND next_retry_at IS NOT NULL', [(int) $row['id']]) !== 1) {
            continue;
        }
        $notificationId = (int) $row['notification_id'];
        $attempt = (int) $row['attempt'] + 1;
        $user = db_one('SELECT id, full_name, email, phone, status FROM users WHERE id = ?', [(int) $row['user_id']]);
        $data = json_decode((string) $row['data'], true) ?: [];
        $data['notification_id'] = $notificationId;

        $stale = $user === null || $user['status'] === 'suspended';
        if (!$stale && in_array($row['type'], ['case_new', 'case_escalated'], true) && $row['case_id'] !== null) {
            $stale = db_value('SELECT status FROM emergency_cases WHERE id = ?', [(int) $row['case_id']]) !== 'pending';
        }
        if (!$stale && $row['channel'] !== 'email' && $row['read_at'] !== null) {
            $stale = true; // already seen in the app
        }
        if ($stale) {
            notify_log_delivery($notificationId, $row['channel'], $row['destination'], 'skipped', $attempt, null, 'No longer relevant.', 'stale', null);
            continue;
        }

        $retried++;
        if ($row['channel'] === 'sms') {
            notify_sms($notificationId, $user, notify_sms_text($row['title'], $row['body']), $attempt);
        } elseif ($row['channel'] === 'email') {
            notify_email($notificationId, $user, $row['title'], $row['body'], $data, $attempt);
        } else {
            $deviceId = (int) substr((string) $row['destination'], strlen('device:'));
            $device = db_one('SELECT id, token, platform FROM device_tokens WHERE id = ? AND is_active = 1', [$deviceId]);
            if ($device === null) {
                notify_log_delivery($notificationId, 'push', $row['destination'], 'skipped', $attempt, null, 'The device is no longer registered.', 'no_device', null);
                continue;
            }
            $result = fcm_send($device['token'], $device['platform'], $row['type'], $row['title'], $row['body'], $data);
            notify_log_delivery(
                $notificationId, 'push', $row['destination'], $result['ok'] ? 'sent' : 'failed', $attempt,
                $result['message_id'], $result['response'], $result['error_code'],
                $result['ok'] ? null : notify_backoff($attempt, $result['retryable'])
            );
            if ($result['ok']) {
                db_run('UPDATE notifications SET delivered_at = COALESCE(delivered_at, NOW()) WHERE id = ?', [$notificationId]);
                db_run('UPDATE device_tokens SET last_used_at = NOW() WHERE id = ?', [$deviceId]);
            } elseif ($result['invalid_token']) {
                db_run('DELETE FROM device_tokens WHERE id = ?', [$deviceId]);
            }
        }
    }
    return $retried;
}

/**
 * SMS for new-case alerts that a doctor has not opened in time (30 s by
 * default). Only while the case is still waiting for that doctor's answer.
 * Pass a case id to limit the check to one case. Returns the number of SMS sent.
 */
function notify_sms_fallback_due(?int $caseId = null): int
{
    $sql = 'SELECT n.id, n.user_id, n.case_id, n.title, n.body, n.read_at
            FROM notifications n
            WHERE n.type = ? AND n.sms_fallback_done = 0 AND n.sms_fallback_due_at IS NOT NULL AND n.sms_fallback_due_at <= NOW()';
    $params = ['case_new'];
    if ($caseId !== null) {
        $sql .= ' AND n.case_id = ?';
        $params[] = $caseId;
    }
    $sent = 0;
    foreach (db_all($sql . ' ORDER BY n.id LIMIT 100', $params) as $row) {
        if (db_exec('UPDATE notifications SET sms_fallback_done = 1 WHERE id = ? AND sms_fallback_done = 0', [(int) $row['id']]) !== 1) {
            continue;
        }
        if ($row['read_at'] !== null || $row['case_id'] === null) {
            continue;
        }
        $waiting = db_value(
            'SELECT 1 FROM case_assignments a JOIN emergency_cases c ON c.id = a.case_id
             WHERE a.case_id = ? AND a.doctor_id = ? AND a.response = ? AND c.status = ? AND a.round = c.escalation_round LIMIT 1',
            [(int) $row['case_id'], (int) $row['user_id'], 'pending', 'pending']
        );
        if (!$waiting) {
            continue;
        }
        $user = db_one('SELECT id, full_name, email, phone, status FROM users WHERE id = ?', [(int) $row['user_id']]);
        if ($user !== null && $user['status'] !== 'suspended' && notify_sms((int) $row['id'], $user, notify_sms_text($row['title'], $row['body']))) {
            $sent++;
        }
    }
    return $sent;
}

// ---------------------------------------------------------------------------
// Inbox
// ---------------------------------------------------------------------------

/** Shape of a notification returned to the app and the dashboard. */
function notification_public(array $row): array
{
    return [
        'id'         => (int) $row['id'],
        'type'       => $row['type'],
        'title'      => $row['title'],
        'body'       => $row['body'],
        'data'       => json_decode((string) ($row['data'] ?? ''), true) ?: (object) [],
        'case_id'    => $row['case_id'] !== null ? (int) $row['case_id'] : null,
        'read'       => $row['read_at'] !== null,
        'read_at'    => $row['read_at'],
        'created_at' => $row['created_at'],
    ];
}

/** A user's notifications, newest first. */
function notifications_for_user(int $userId, int $limit = 20, int $offset = 0, bool $unreadOnly = false): array
{
    return db_all(
        'SELECT * FROM notifications WHERE user_id = ?' . ($unreadOnly ? ' AND read_at IS NULL' : '')
        . ' ORDER BY id DESC LIMIT ' . max(1, (int) $limit) . ' OFFSET ' . max(0, (int) $offset),
        [$userId]
    );
}

function notifications_count(int $userId, bool $unreadOnly = false): int
{
    return (int) db_value('SELECT COUNT(*) FROM notifications WHERE user_id = ?' . ($unreadOnly ? ' AND read_at IS NULL' : ''), [$userId]);
}

function notifications_unread_count(int $userId): int
{
    return notifications_count($userId, true);
}

/** Mark one notification of the user as read (opened). False when it is not theirs. */
function notification_mark_read(int $notificationId, int $userId): bool
{
    $exists = db_value('SELECT 1 FROM notifications WHERE id = ? AND user_id = ?', [$notificationId, $userId]);
    if (!$exists) {
        return false;
    }
    db_run(
        'UPDATE notifications SET read_at = COALESCE(read_at, NOW()), delivered_at = COALESCE(delivered_at, NOW()) WHERE id = ? AND user_id = ?',
        [$notificationId, $userId]
    );
    return true;
}

/** Mark every notification of the user as read. Returns how many changed. */
function notifications_mark_all_read(int $userId): int
{
    return db_exec(
        'UPDATE notifications SET read_at = NOW(), delivered_at = COALESCE(delivered_at, NOW()) WHERE user_id = ? AND read_at IS NULL',
        [$userId]
    );
}

/** Mark the user's alerts about one case as read (called when they open or answer the case). */
function notifications_mark_case_read(int $userId, int $caseId): void
{
    db_run(
        'UPDATE notifications SET read_at = COALESCE(read_at, NOW()), delivered_at = COALESCE(delivered_at, NOW())
         WHERE user_id = ? AND case_id = ? AND read_at IS NULL',
        [$userId, $caseId]
    );
}

// ---------------------------------------------------------------------------
// Recipients
// ---------------------------------------------------------------------------

/** Ids of active users who hold a permission (for example every global administrator). */
function users_with_permission(string $permission): array
{
    return array_map('intval', db_column(
        'SELECT DISTINCT u.id
         FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN role_permissions rp ON rp.role_id = ur.role_id
         JOIN permissions p ON p.id = rp.permission_id
         WHERE p.perm_key = ? AND u.status = ?',
        [$permission, 'active']
    ));
}

/** Ids of the active admins of a facility. */
function facility_admin_user_ids(int $facilityId): array
{
    return array_map('intval', db_column(
        'SELECT fa.user_id FROM facility_admins fa JOIN users u ON u.id = fa.user_id WHERE fa.facility_id = ? AND u.status = ?',
        [$facilityId, 'active']
    ));
}
