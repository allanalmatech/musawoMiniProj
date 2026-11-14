<?php
/**
 * Musawo dashboard layout - sidebar. Only items the user has permission for are shown.
 * Each item: [nav key, label, icon, path, permission(s) (any of), badge count].
 */
$sidebarFacilityId = user_facility_id();
$sidebarPendingDoctors = 0;
if (can('doctor.verify')) {
    $sidebarParams = [];
    $sidebarPendingDoctors = (int) db_value(
        'SELECT COUNT(*) FROM doctor_profiles d WHERE d.verification_status = \'pending_verification\'' . scope_where('d.facility_id', $sidebarParams),
        $sidebarParams
    );
}
$sidebarPendingFacilities = can('facility.approve') ? (int) db_value('SELECT COUNT(*) FROM facilities WHERE status = \'pending\'') : 0;

$sidebarItems = [
    ['home', 'Home', 'bi-speedometer2', '/dashboard/index.php', ['dashboard.access'], 0],
    ['board', 'Live case board', 'bi-kanban', '/dashboard/cases/board.php', ['case.view_all', 'case.view_facility', 'case.view_assigned'], 0],
    ['map', 'Map', 'bi-geo-alt', '/dashboard/map.php', ['facility.view'], 0],
    ['availability', can('availability.update_own') ? 'My availability' : 'Availability', 'bi-toggle-on', '/dashboard/availability.php', ['availability.update_own', 'availability.view'], 0],
    ['verify', 'Verification queue', 'bi-patch-check', '/dashboard/doctors/verify.php', ['doctor.verify'], $sidebarPendingDoctors],
    ['doctors', 'Clinicians', 'bi-people', '/dashboard/doctors/list.php', ['doctor.view'], 0],
    ['approve', 'Facility approvals', 'bi-building-check', '/dashboard/facilities/approve.php', ['facility.approve'], $sidebarPendingFacilities],
    ['facilities', has_global_scope() ? 'Facilities' : 'My facility', 'bi-hospital',
        has_global_scope() || $sidebarFacilityId === null ? '/dashboard/facilities/list.php' : '/dashboard/facilities/view.php?id=' . $sidebarFacilityId,
        has_global_scope() ? ['facility.approve'] : ['facility.update', 'doctor.view'], 0],
    ['reports', 'Reports', 'bi-bar-chart', '/dashboard/reports.php', ['report.view_all', 'report.view_facility'], 0],
    ['notifications', 'Notifications', 'bi-bell', '/dashboard/notifications.php', ['notification.view_own'], 0],
    ['users', 'Users', 'bi-person-gear', '/dashboard/users.php', ['user.manage'], 0],
    ['roles', 'Roles and permissions', 'bi-shield-lock', '/dashboard/roles.php', ['role.manage'], 0],
    ['settings', 'Settings', 'bi-gear', '/dashboard/settings.php', ['settings.manage'], 0],
    ['audit', 'Audit log', 'bi-journal-text', '/dashboard/audit.php', ['audit.view'], 0],
    ['profile', 'My profile', 'bi-person', '/dashboard/profile.php', ['dashboard.access'], 0],
];
?>
<nav class="nav flex-column py-2">
<?php foreach ($sidebarItems as [$navKey, $navLabel, $navIcon, $navPath, $navPermissions, $navCount]): ?>
<?php if (can_any($navPermissions)): ?>
    <a class="nav-link d-flex align-items-center<?= $activeNav === $navKey ? ' active' : '' ?>" href="<?= e(url($navPath)) ?>">
        <i class="bi <?= e($navIcon) ?> me-2"></i><span class="flex-grow-1"><?= e($navLabel) ?></span>
        <?php if ($navCount > 0): ?><span class="badge rounded-pill text-bg-warning"><?= (int) $navCount ?></span><?php endif; ?>
    </a>
<?php endif; ?>
<?php endforeach; ?>
</nav>
