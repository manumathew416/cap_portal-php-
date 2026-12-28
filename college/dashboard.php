<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_college();
$college = $auth['college'];
$collegeId = (int)$college['id'];
$pdo = getDB();

$stmtCourse = $pdo->prepare("SELECT COUNT(*) FROM college_courses WHERE college_id = ? AND status = 'active'");
$stmtCourse->execute([$collegeId]);
$totalCourses = (int)$stmtCourse->fetchColumn();

$stmtSeats = $pdo->prepare("
    SELECT COALESCE(SUM(total_seats), 0) AS total_seats,
           COALESCE(SUM(cap_seats), 0) AS cap_seats,
           COALESCE(SUM(remaining_seats), 0) AS remaining_seats,
           COALESCE(SUM(available_cap_seats), 0) AS available_seats,
           COALESCE(SUM(allotted_cap_seats), 0) AS allotted_seats,
           COALESCE(SUM(confirmed_cap_seats), 0) AS confirmed_seats
    FROM seat_matrix WHERE college_id = ?
");
$stmtSeats->execute([$collegeId]);
$seatStats = $stmtSeats->fetch();

$stmtRecentAllot = $pdo->prepare("
    SELECT al.*, s.full_name, s.application_number, s.category, co.name AS course_name,
           adm.status AS admission_status, adm.admission_number
    FROM allotments al
    INNER JOIN students s ON s.id = al.student_id
    INNER JOIN courses co ON co.id = al.course_id
    LEFT JOIN admissions adm ON adm.allotment_id = al.id
    WHERE al.college_id = ? AND al.is_published = 1
    ORDER BY al.allotted_at DESC
    LIMIT 8
");
$stmtRecentAllot->execute([$collegeId]);
$recentAllotted = $stmtRecentAllot->fetchAll();

$notifications = get_user_notifications((int)$auth['id'], 'college', 5);

$pageTitle = 'College Dashboard';
$activeNav = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>

<div class="cap-card p-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3" style="border-left:4px solid #0f5132">
    <div>
        <div class="small text-success fw-semibold text-uppercase">College ID: <?= e($college['college_code']) ?> &bull; <?= e($college['college_type']) ?></div>
        <h4 class="fw-bold mb-1"><?= e($college['name']) ?></h4>
        <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i><?= e($college['district']) ?><?= $college['accreditation'] ? ' &bull; ' . e($college['accreditation']) : '' ?></div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('college/courses.php')) ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-journal-bookmark me-1"></i>Seat Matrix</a>
        <a href="<?= e(url('college/admissions.php')) ?>" class="btn btn-sm btn-success"><i class="bi bi-patch-check me-1"></i>Confirm Admissions</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div><div class="stat-label">Assigned Courses</div><div class="stat-value"><?= $totalCourses ?></div></div>
            <span class="stat-icon bg-success-subtle text-success"><i class="bi bi-journal-bookmark-fill"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div><div class="stat-label">Total CAP Seats (50%)</div><div class="stat-value"><?= (int)$seatStats['cap_seats'] ?></div></div>
            <span class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-pie-chart-fill"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div><div class="stat-label">Available CAP Seats</div><div class="stat-value text-primary"><?= (int)$seatStats['available_seats'] ?></div></div>
            <span class="stat-icon bg-info-subtle text-info"><i class="bi bi-check2-square"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div><div class="stat-label">Allotted / Confirmed</div><div class="stat-value text-success"><?= (int)$seatStats['allotted_seats'] ?> <span class="fs-6 text-muted fw-normal">/ <?= (int)$seatStats['confirmed_seats'] ?></span></div></div>
            <span class="stat-icon bg-warning-subtle text-warning"><i class="bi bi-patch-check-fill"></i></span>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="cap-card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-person-lines-fill me-2 text-success"></i>Recently Allotted Candidates</span>
                <a href="<?= e(url('college/students.php')) ?>" class="btn btn-sm btn-outline-success">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-cap table-hover">
                    <thead>
                        <tr><th>App No.</th><th>Candidate</th><th>Course</th><th>Index</th><th>Admission</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentAllotted)): ?>
                            <tr><td colspan="5" class="text-center py-4 text-muted">No published allotments for your college yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentAllotted as $st): ?>
                                <tr>
                                    <td><code><?= e($st['application_number']) ?></code></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($st['full_name']) ?></div>
                                        <div class="small text-muted">Round <?= (int)$st['round_number'] ?> &bull; Rank #<?= (int)$st['merit_position'] ?></div>
                                    </td>
                                    <td class="small"><?= e($st['course_name']) ?></td>
                                    <td class="fw-bold"><?= number_format((float)$st['index_mark'], 3) ?></td>
                                    <td><?= status_badge($st['admission_status'] ?? 'pending') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="cap-card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-bell-fill me-2 text-warning"></i>Notifications</span>
                <a href="<?= e(url('college/notifications.php')) ?>" class="small text-decoration-none">All</a>
            </div>
            <div class="p-3 d-flex flex-column gap-2">
                <?php if (empty($notifications)): ?>
                    <p class="small text-muted text-center py-3 mb-0">No notifications.</p>
                <?php else: ?>
                    <?php foreach ($notifications as $n): ?>
                        <div class="border rounded p-2 small">
                            <div class="fw-semibold"><?= e($n['title']) ?></div>
                            <div class="text-muted text-truncate"><?= e($n['message']) ?></div>
                            <div class="text-muted mt-1" style="font-size:0.72rem"><?= e(format_date($n['created_at'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
