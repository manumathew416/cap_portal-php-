<?php
/**
 * Shared HTML Head & Top Navigation Bar (Role-Aware Styling)
 * Expects optional variables before include:
 *   $pageTitle (string)
 *   $activeNav (string)
 *   $layoutMode ('dashboard' | 'public' | 'auth')
 */
if (!defined('CAP_INIT')) {
    require_once __DIR__ . '/../includes/auth_check.php';
}
$pageTitle = $pageTitle ?? APP_NAME;
$layoutMode = $layoutMode ?? (is_logged_in() ? 'dashboard' : 'public');
$user = current_user();
$roleClass = $user ? ('role-' . $user['role']) : 'role-public';
$unreadCount = $user ? get_unread_notification_count($user['id'], $user['role']) : 0;
$settings = get_settings();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> | <?= e(UNIVERSITY_SHORT) ?> CAP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Merriweather:wght@700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="<?= e($roleClass) ?> layout-<?= e($layoutMode) ?>">
<?php if ($layoutMode === 'dashboard' && $user): ?>
<div class="cap-shell">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="cap-main">
        <header class="cap-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-sm btn-outline-secondary d-lg-none" type="button" id="sidebarToggle" aria-label="Toggle Menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h1 class="topbar-title mb-0"><?= e($pageTitle) ?></h1>
                    <div class="topbar-subtitle d-none d-sm-block"><?= e(UNIVERSITY_NAME) ?> &bull; AY <?= e($settings['academic_year']) ?></div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <a href="<?= e($user['role'] === 'admin' ? url('admin/notifications.php') : ($user['role'] === 'college' ? url('college/notifications.php') : url('student/notifications.php'))) ?>"
                   class="btn btn-light btn-sm position-relative rounded-circle p-2" title="Notifications">
                    <i class="bi bi-bell fs-6"></i>
                    <?php if ($unreadCount > 0): ?>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                            <?= $unreadCount > 9 ? '9+' : $unreadCount ?>
                        </span>
                    <?php endif; ?>
                </a>
                <div class="dropdown">
                    <button class="btn btn-light btn-sm dropdown-toggle d-flex align-items-center gap-2 px-3 py-2 rounded-pill" type="button" data-bs-toggle="dropdown">
                        <span class="avatar-chip"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span>
                        <span class="d-none d-md-inline text-truncate" style="max-width:150px"><?= e($user['name']) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                        <li class="px-3 py-2 border-bottom">
                            <div class="fw-semibold small"><?= e($user['name']) ?></div>
                            <div class="text-muted" style="font-size:0.75rem"><?= e(ucfirst($user['role'])) ?> Account</div>
                        </li>
                        <?php if ($user['role'] === 'college'): ?>
                            <li><a class="dropdown-item small py-2" href="<?= e(url('college/profile.php')) ?>"><i class="bi bi-building me-2"></i>College Profile</a></li>
                        <?php elseif ($user['role'] === 'student'): ?>
                            <li><a class="dropdown-item small py-2" href="<?= e(url('student/profile.php')) ?>"><i class="bi bi-person me-2"></i>My Profile</a></li>
                        <?php endif; ?>
                        <li><a class="dropdown-item small py-2 text-danger" href="<?= e(url('auth/logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </div>
            </div>
        </header>
        <main class="cap-content">
            <?php render_flashes(); ?>
<?php else: ?>
<nav class="navbar navbar-expand-lg public-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= e(url('index.php')) ?>">
            <span class="brand-emblem"><i class="bi bi-mortarboard-fill"></i></span>
            <span class="d-flex flex-column lh-sm">
                <span class="brand-title">MG University CAP</span>
                <span class="brand-sub">Centralized Admission Portal</span>
            </span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="publicNav">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#home">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#about">About CAP</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#dates">Important Dates</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#notifications">Notifications</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#instructions">Instructions</a></li>
                <?php if ($user): ?>
                    <li class="nav-item ms-lg-2">
                        <a class="btn btn-warning btn-sm fw-semibold px-3" href="<?= e(role_dashboard_url($user['role'])) ?>">
                            <i class="bi bi-speedometer2 me-1"></i>Dashboard
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item dropdown ms-lg-2">
                        <button class="btn btn-outline-light btn-sm dropdown-toggle px-3" type="button" data-bs-toggle="dropdown">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Login
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                            <li><a class="dropdown-item py-2" href="<?= e(url('auth/student_login.php')) ?>"><i class="bi bi-person-badge me-2 text-primary"></i>Student Login</a></li>
                            <li><a class="dropdown-item py-2" href="<?= e(url('auth/college_login.php')) ?>"><i class="bi bi-building me-2 text-success"></i>College Login</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item py-2" href="<?= e(url('auth/admin_login.php')) ?>"><i class="bi bi-shield-lock me-2 text-dark"></i>Administrator Login</a></li>
                        </ul>
                    </li>
                    <li class="nav-item ms-lg-1">
                        <a class="btn btn-warning btn-sm fw-semibold px-3" href="<?= e(url('auth/student_register.php')) ?>">
                            <i class="bi bi-person-plus-fill me-1"></i>Register
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
<?php if ($layoutMode === 'auth'): ?>
<main class="auth-wrapper">
    <div class="container py-5">
        <?php render_flashes(); ?>
<?php endif; ?>
<?php endif; ?>
