<?php
/**
 * Musawo dashboard layout - top of every page.
 *
 * Set before including:
 *   $pageTitle  (string)  page heading and <title>
 *   $activeNav  (string)  key of the sidebar item to highlight
 *   $bare       (bool)    true for sign-in and public pages (no sidebar)
 *   $useMap     (bool)    load Leaflet
 *   $useCharts  (bool)    load Chart.js
 *   $authSplit  (bool)    bare pages only: photo panel beside the form (sign-in, password pages)
 *   $heroBanner (array)   bare pages only: photo banner above the content
 *                         ['variant' => 'facility'|'clinician', 'icon', 'eyebrow', 'title', 'text', 'steps' => [[icon, label], ...]]
 */
send_security_headers();
$pageTitle = $pageTitle ?? 'Musawo';
$activeNav = $activeNav ?? '';
$bare = $bare ?? false;
$authSplit = $bare && ($authSplit ?? false);
$heroBanner = $bare ? ($heroBanner ?? null) : null;
$useMap = $useMap ?? false;
$useCharts = $useCharts ?? false;
$layoutUser = current_user();
$layoutIsDoctor = $layoutUser !== null && is_verified_doctor((int) $layoutUser['id']);
$cdn = 'https://cdn.jsdelivr.net/npm';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> - Musawo</title>
    <?= session_status() === PHP_SESSION_ACTIVE ? csrf_meta() : '' ?>

    <link rel="icon" href="<?= e(url('/assets/img/logo.svg')) ?>" type="image/svg+xml">
    <link href="<?= $cdn ?>/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= $cdn ?>/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= $cdn ?>/@fontsource-variable/plus-jakarta-sans@5.3.0/index.css" rel="stylesheet">
<?php if ($useMap): ?>
    <link href="<?= $cdn ?>/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">
<?php endif; ?>
    <link href="<?= e(url('/assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body class="<?= $bare ? 'bare' : 'app' ?><?= $authSplit ? ' split' : '' ?>" data-base="<?= e(base_path()) ?>" data-doctor="<?= $layoutIsDoctor ? '1' : '0' ?>" data-signed-in="<?= $layoutUser !== null ? '1' : '0' ?>">
<?php if ($authSplit): ?>
<div class="auth-split">
    <section class="auth-hero">
        <span class="auth-pill"><span class="live-dot on"></span>Live routing across Mbarara facilities</span>
        <div>
            <h2>Connecting the campus community to the right doctor, fast.</h2>
            <p>Musawo triages a student's emergency, finds the nearest open facility with an available clinician, and alerts them in seconds.</p>
            <div class="auth-features">
                <div><strong><i class="bi bi-clipboard2-pulse"></i> Rule-based triage</strong><span>12 emergency categories</span></div>
                <div><strong><i class="bi bi-geo-alt"></i> Nearest facility</strong><span>Open, staffed, in range</span></div>
                <div><strong><i class="bi bi-bell"></i> Instant alerts</strong><span>Push, with SMS fallback</span></div>
            </div>
        </div>
    </section>
    <main class="auth-main">
        <div class="auth-main-inner">
            <a href="<?= e(url('/')) ?>" class="brand-lockup text-decoration-none">
                <img src="<?= e(url('/assets/img/logo.svg')) ?>" width="40" height="40" alt="">
                <span class="brand-name">Musawo</span>
            </a>
<?php elseif ($bare): ?>
<main class="container py-4">
    <div class="text-center mb-4">
        <a href="<?= e(url('/')) ?>" class="brand-lockup text-decoration-none">
            <img src="<?= e(url('/assets/img/logo.svg')) ?>" width="44" height="44" alt="">
            <span class="brand-name">Musawo</span>
        </a>
        <div class="text-muted small">Emergency medical routing for MUST students</div>
    </div>
<?php if ($heroBanner !== null): ?>
    <section class="hero-banner hero-banner--<?= e($heroBanner['variant'] ?? 'facility') ?>">
        <div class="hero-eyebrow"><i class="bi <?= e($heroBanner['icon'] ?? 'bi-hospital') ?>"></i> <?= e($heroBanner['eyebrow'] ?? '') ?></div>
        <h1><?= e($heroBanner['title'] ?? $pageTitle) ?></h1>
        <?php if (!empty($heroBanner['text'])): ?><p><?= e($heroBanner['text']) ?></p><?php endif; ?>
        <?php if (!empty($heroBanner['steps'])): ?>
        <div class="hero-steps"><?php foreach ($heroBanner['steps'] as [$stepIcon, $stepLabel]): ?><span><i class="bi <?= e($stepIcon) ?>"></i> <?= e($stepLabel) ?></span><?php endforeach; ?></div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php else: ?>
<nav class="navbar navbar-dark bg-musawo sticky-top px-2 px-lg-3">
    <div class="d-flex align-items-center">
        <button class="btn btn-link text-white d-lg-none p-1 me-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Menu">
            <i class="bi bi-list fs-3"></i>
        </button>
        <a class="navbar-brand d-flex align-items-center gap-2 m-0" href="<?= e(url('/dashboard/index.php')) ?>">
            <img src="<?= e(url('/assets/img/logo.svg')) ?>" width="30" height="30" alt=""> <span class="fw-bold">Musawo</span>
        </a>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a class="btn btn-link text-white position-relative p-1" href="<?= e(url('/dashboard/notifications.php')) ?>" title="Notifications" aria-label="Notifications">
            <i class="bi bi-bell fs-5"></i>
            <span id="nav-unread" class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger d-none">0</span>
        </a>
        <div class="dropdown">
            <button class="btn btn-link text-white text-decoration-none dropdown-toggle p-1" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle fs-5"></i> <span class="d-none d-md-inline"><?= e($layoutUser['full_name'] ?? '') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><span class="dropdown-item-text small text-muted"><?= e($layoutUser['email'] ?? '') ?></span></li>
                <li><a class="dropdown-item" href="<?= e(url('/dashboard/profile.php')) ?>"><i class="bi bi-person me-2"></i>My profile</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="post" action="<?= e(url('/dashboard/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button class="dropdown-item" type="submit"><i class="bi bi-box-arrow-right me-2"></i>Sign out</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>
<div class="d-flex">
    <aside class="offcanvas-lg offcanvas-start sidebar" tabindex="-1" id="sidebar" aria-label="Main menu">
        <div class="offcanvas-header d-lg-none">
            <span class="fw-bold">Menu</span>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close"></button>
        </div>
        <?php require __DIR__ . '/sidebar.php'; ?>
    </aside>
    <main class="flex-grow-1 p-3 p-lg-4 main-content">
        <h1 class="h4 mb-3"><?= e($pageTitle) ?></h1>
<?php endif; ?>
<?php foreach (flash_pull() as $flashMessage): ?>
        <div class="alert alert-<?= e($flashMessage['type'] === 'error' ? 'danger' : $flashMessage['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($flashMessage['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
<?php endforeach; ?>
