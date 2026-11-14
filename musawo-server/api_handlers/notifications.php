<?php
/**
 * API handlers: the in-app notification inbox.
 */

/** GET /notifications?unread=1 */
function api_notifications_list(array $params): void
{
    require_permission('notification.view_own');
    $userId = current_user_id();
    $unreadOnly = !empty($_GET['unread']) && filter_var($_GET['unread'], FILTER_VALIDATE_BOOLEAN);
    [$page, $perPage, $offset] = page_params();
    json_paginated(
        array_map('notification_public', notifications_for_user($userId, $perPage, $offset, $unreadOnly)),
        notifications_count($userId, $unreadOnly),
        $page,
        $perPage
    );
}

/** GET /notifications/unread-count */
function api_notifications_unread(array $params): void
{
    require_permission('notification.view_own');
    json_ok(['unread' => notifications_unread_count(current_user_id())]);
}

/** POST /notifications/{id}/read */
function api_notification_read(array $params): void
{
    require_permission('notification.view_own');
    if (!notification_mark_read((int) $params['id'], current_user_id())) {
        json_error('not_found', 'The notification was not found.', 404);
    }
    json_ok(['read' => true, 'unread' => notifications_unread_count(current_user_id())]);
}

/** POST /notifications/read-all */
function api_notifications_read_all(array $params): void
{
    require_permission('notification.view_own');
    json_ok(['marked' => notifications_mark_all_read(current_user_id()), 'unread' => 0]);
}
