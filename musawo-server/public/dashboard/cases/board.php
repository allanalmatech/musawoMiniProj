<?php
/**
 * Live case board: Pending / Assigned / In progress / Closed today. Updated through SSE
 * (polling fallback). Plays a sound and shows a browser notification when a new case arrives.
 * Clinicians can accept or decline from the board.
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
$me = require_login();
require_any_permission(['case.view_all', 'case.view_facility', 'case.view_assigned']);
$pageTitle = 'Live case board';
$activeNav = 'board';
$pageScripts = ['board.js'];
$pageData = [
    'feed'     => url('/dashboard/cases/feed.php'),
    'sse'      => url('/dashboard/sse.php'),
    'canAct'   => can('case.accept') && is_verified_doctor((int) $me['id']),
];
require MUSAWO_ROOT . '/includes/layout/header.php';
?>
<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
    <span><span id="live-dot" class="live-dot"></span> <span id="live-label" class="small text-muted">Connecting...</span></span>
    <button class="btn btn-sm btn-outline-primary" id="enable-alerts" type="button"><i class="bi bi-bell"></i> Enable sound and notifications</button>
    <span class="small text-muted ms-auto">Updated <span id="updated-at">-</span></span>
</div>
<div class="board" id="board">
    <section class="board-col"><h2>Pending <span class="badge text-bg-warning" data-count="pending">0</span></h2><div data-col="pending"></div></section>
    <section class="board-col"><h2>Assigned <span class="badge text-bg-primary" data-count="assigned">0</span></h2><div data-col="assigned"></div></section>
    <section class="board-col"><h2>In progress <span class="badge text-bg-info" data-count="in_progress">0</span></h2><div data-col="in_progress"></div></section>
    <section class="board-col"><h2>Closed today <span class="badge text-bg-success" data-count="closed">0</span></h2><div data-col="closed"></div></section>
</div>
<?php require MUSAWO_ROOT . '/includes/layout/footer.php'; ?>
