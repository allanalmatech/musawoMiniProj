<?php
/**
 * Notification inbox (the same inbox the app shows). ?count=1 returns the unread count as JSON.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_login();
require_permission('notification.view_own');
$meId = (int) $me['id'];
if (!empty($_GET['count'])) {
    session_write_close();
    json_ok(['unread' => notifications_unread_count($meId)]);
}
if (is_post()) {
    require_csrf();
    if (($_POST['action'] ?? '') === 'read_all') {
        notifications_mark_all_read($meId);
        flash('success', 'All notifications are marked as read.');
        redirect('/dashboard/notifications.php');
    }
    $nid = (int) ($_POST['id'] ?? 0);
    notification_mark_read($nid, $meId);
    $row = db_one('SELECT case_id, data FROM notifications WHERE id = ? AND user_id = ?', [$nid, $meId]);
    if ($row !== null && $row['case_id'] !== null) {
        redirect('/dashboard/cases/view.php', ['id' => $row['case_id']]);
    }
    redirect('/dashboard/notifications.php');
}
$unreadOnly = !empty($_GET['unread']);
[$page, $perPage, $offset] = page_params(25);
$total = notifications_count($meId, $unreadOnly);
$rows = array_map('notification_public', notifications_for_user($meId, $perPage, $offset, $unreadOnly));
$icons = ['case_new' => 'bi-exclamation-octagon text-danger', 'case_escalated' => 'bi-arrow-up-right-circle text-warning', 'unassigned_alert' => 'bi-exclamation-triangle-fill text-danger',
    'case_assigned' => 'bi-check2-circle text-success', 'case_status_update' => 'bi-arrow-repeat', 'case_cancelled' => 'bi-x-circle', 'doctor_verified' => 'bi-patch-check text-success',
    'doctor_rejected' => 'bi-patch-exclamation text-danger', 'facility_approved' => 'bi-building-check text-success', 'facility_rejected' => 'bi-building-x text-danger', 'availability_expiry_warning' => 'bi-clock-history text-warning'];
$pageTitle = 'Notifications';
$activeNav = 'notifications';
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="d-flex gap-2 mb-3">
    <a class="btn btn-sm <?= $unreadOnly ? 'btn-outline-primary' : 'btn-primary' ?>" href="?">All</a>
    <a class="btn btn-sm <?= $unreadOnly ? 'btn-primary' : 'btn-outline-primary' ?>" href="?unread=1">Unread (<?= notifications_unread_count($meId) ?>)</a>
    <form method="post" class="ms-auto"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-sm btn-outline-secondary">Mark all as read</button></form>
</div>
<div class="list-group">
<?php foreach ($rows as $n): ?>
    <form method="post" class="list-group-item list-group-item-action p-0 <?= $n['read'] ? '' : 'list-group-item-light fw-semibold' ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $n['id'] ?>">
        <button class="btn text-start w-100 d-flex gap-3 p-3" type="submit">
            <i class="bi <?= e($icons[$n['type']] ?? 'bi-bell') ?> fs-4"></i>
            <span class="flex-grow-1"><span class="d-block"><?= e($n['title']) ?></span><span class="d-block small fw-normal text-muted"><?= e($n['body']) ?></span></span>
            <span class="small text-muted text-nowrap"><?= e(time_ago($n['created_at'])) ?></span>
        </button></form>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="list-group-item text-center text-muted py-4">No notifications.</div><?php endif; ?>
</div>
<div class="mt-3"><?= pagination_links(pagination_meta($total, $page, $perPage)) ?></div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
