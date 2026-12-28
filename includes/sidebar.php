<?php
/**
 * Role-Specific Sidebar Navigation
 * Distinct visual menus for Admin, College, and Student dashboards.
 */
$activeNav = $activeNav ?? '';
$user = current_user();
$role = $user['role'] ?? '';

if ($role === 'admin') {
    $portalLabel = 'Admin Console';
    $portalSub = 'University Controller';
    $menuItems = [
        ['key' => 'dashboard',     'label' => 'Dashboard',           'icon' => 'bi-grid-1x2-fill',        'href' => 'admin/dashboard.php'],
        ['header' => 'Academic Setup'],
        ['key' => 'colleges',      'label' => 'Colleges',            'icon' => 'bi-buildings-fill',       'href' => 'admin/colleges/index.php'],
        ['key' => 'courses',       'label' => 'Courses',             'icon' => 'bi-book-half',            'href' => 'admin/courses/index.php'],
        ['key' => 'seat_matrix',   'label' => 'Seat Matrix (50%)',   'icon' => 'bi-table',                'href' => 'admin/seat_matrix/index.php'],
        ['header' => 'Admission Operations'],
        ['key' => 'settings',      'label' => 'Admission Settings',  'icon' => 'bi-sliders',              'href' => 'admin/settings.php'],
        ['key' => 'students',      'label' => 'Students',            'icon' => 'bi-people-fill',          'href' => 'admin/students/index.php'],
        ['key' => 'applications',  'label' => 'Applications',        'icon' => 'bi-file-earmark-text-fill','href' => 'admin/applications/index.php'],
        ['key' => 'allotments',    'label' => 'Allotment Engine',    'icon' => 'bi-diagram-3-fill',       'href' => 'admin/allotments/index.php'],
        ['header' => 'Insights & Comms'],
        ['key' => 'reports',       'label' => 'Reports & Stats',     'icon' => 'bi-bar-chart-line-fill',  'href' => 'admin/reports/index.php'],
        ['key' => 'notifications', 'label' => 'Notifications',       'icon' => 'bi-megaphone-fill',       'href' => 'admin/notifications.php'],
    ];
} elseif ($role === 'college') {
    $portalLabel = 'College Portal';
    $portalSub = 'Affiliated Institution';
    $menuItems = [
        ['key' => 'dashboard',     'label' => 'Dashboard',           'icon' => 'bi-speedometer2',         'href' => 'college/dashboard.php'],
        ['header' => 'Institution'],
        ['key' => 'profile',       'label' => 'College Profile',     'icon' => 'bi-building-gear',        'href' => 'college/profile.php'],
        ['key' => 'courses',       'label' => 'Courses & Seat Matrix','icon' => 'bi-journal-bookmark-fill','href' => 'college/courses.php'],
        ['header' => 'Admissions'],
        ['key' => 'students',      'label' => 'Allotted Students',   'icon' => 'bi-person-lines-fill',    'href' => 'college/students.php'],
        ['key' => 'admissions',    'label' => 'Admission Confirm.',  'icon' => 'bi-patch-check-fill',     'href' => 'college/admissions.php'],
        ['header' => 'Updates'],
        ['key' => 'notifications', 'label' => 'Notifications',       'icon' => 'bi-bell-fill',            'href' => 'college/notifications.php'],
    ];
} else {
    $portalLabel = 'Candidate Portal';
    $portalSub = 'UG Admission Workflow';
    $menuItems = [
        ['key' => 'dashboard',     'label' => 'Dashboard',           'icon' => 'bi-house-door-fill',      'href' => 'student/dashboard.php'],
        ['header' => 'Application Steps'],
        ['key' => 'profile',       'label' => '1. Personal Profile', 'icon' => 'bi-person-vcard-fill',    'href' => 'student/profile.php'],
        ['key' => 'academic',      'label' => '2. Academic & Index', 'icon' => 'bi-calculator-fill',      'href' => 'student/academic_details.php'],
        ['key' => 'preferences',   'label' => '3. Preferences',      'icon' => 'bi-list-ol',              'href' => 'student/preferences.php'],
        ['key' => 'documents',     'label' => '4. Documents',        'icon' => 'bi-cloud-arrow-up-fill',  'href' => 'student/documents.php'],
        ['key' => 'payment',       'label' => '5. Fee Payment',      'icon' => 'bi-credit-card-2-front-fill','href' => 'student/payment.php'],
        ['key' => 'application',   'label' => '6. Final Submission', 'icon' => 'bi-file-earmark-check-fill','href' => 'student/application.php'],
        ['header' => 'Results & Updates'],
        ['key' => 'allotment',     'label' => 'Allotment Result',    'icon' => 'bi-award-fill',           'href' => 'student/allotment.php'],
        ['key' => 'notifications', 'label' => 'Notifications',       'icon' => 'bi-bell-fill',            'href' => 'student/notifications.php'],
    ];
}
?>
<aside class="cap-sidebar" id="capSidebar">
    <div class="sidebar-brand">
        <a href="<?= e(url('index.php')) ?>" class="d-flex align-items-center gap-2 text-decoration-none text-white">
            <span class="sidebar-emblem"><i class="bi bi-mortarboard-fill"></i></span>
            <div class="lh-sm">
                <div class="fw-bold"><?= e($portalLabel) ?></div>
                <div class="small opacity-75"><?= e($portalSub) ?></div>
            </div>
        </a>
        <button class="btn btn-link text-white d-lg-none p-0 ms-auto" id="sidebarClose" aria-label="Close Menu">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($menuItems as $item): ?>
            <?php if (isset($item['header'])): ?>
                <div class="sidebar-section"><?= e($item['header']) ?></div>
            <?php else: ?>
                <a href="<?= e(url($item['href'])) ?>" class="sidebar-link <?= $activeNav === $item['key'] ? 'active' : '' ?>">
                    <i class="bi <?= e($item['icon']) ?>"></i>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <a href="<?= e(url('auth/logout.php')) ?>" class="sidebar-link text-danger-subtle">
            <i class="bi bi-box-arrow-left"></i>
            <span>Sign Out</span>
        </a>
    </div>
</aside>
<div class="sidebar-backdrop d-lg-none" id="sidebarBackdrop"></div>
