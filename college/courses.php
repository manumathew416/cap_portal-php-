<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_college();
$collegeId = (int)$auth['college_id'];
$pdo = getDB();

$stmt = $pdo->prepare("
    SELECT co.course_code, co.name, co.stream, co.degree_type, co.duration_years, co.min_percentage,
           COALESCE(sm.total_seats, 0) AS total_seats,
           COALESCE(sm.cap_seats, 0) AS cap_seats,
           COALESCE(sm.remaining_seats, 0) AS remaining_seats,
           COALESCE(sm.allotted_cap_seats, 0) AS allotted_cap_seats,
           COALESCE(sm.confirmed_cap_seats, 0) AS confirmed_cap_seats,
           COALESCE(sm.available_cap_seats, 0) AS available_cap_seats
    FROM college_courses cc
    INNER JOIN courses co ON co.id = cc.course_id
    LEFT JOIN seat_matrix sm ON sm.college_id = cc.college_id AND sm.course_id = cc.course_id
    WHERE cc.college_id = ? AND cc.status = 'active'
    ORDER BY co.name ASC
");
$stmt->execute([$collegeId]);
$courses = $stmt->fetchAll();

$pageTitle = 'Assigned Courses & Seat Matrix';
$activeNav = 'courses';
include __DIR__ . '/../includes/header.php';
?>

<div class="cap-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-bookmark-fill me-2 text-success"></i>Assigned UG Courses &amp; 50% CAP Seat Matrix</span>
        <span class="badge bg-success-subtle text-success"><?= count($courses) ?> Courses</span>
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Course Name</th>
                    <th>Stream</th>
                    <th class="text-center">Min %</th>
                    <th class="text-center">Total Seats</th>
                    <th class="text-center">CAP (50%)</th>
                    <th class="text-center">Non-CAP</th>
                    <th class="text-center">Allotted</th>
                    <th class="text-center">Confirmed</th>
                    <th class="text-center">Available CAP</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($courses)): ?>
                    <tr><td colspan="10" class="text-center py-4 text-muted">No courses have been assigned to your college yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($courses as $c): ?>
                        <tr>
                            <td><code><?= e($c['course_code']) ?></code></td>
                            <td>
                                <div class="fw-semibold"><?= e($c['name']) ?></div>
                                <div class="small text-muted"><?= e($c['degree_type']) ?> &bull; <?= (int)$c['duration_years'] ?> Yrs</div>
                            </td>
                            <td><?= e($c['stream']) ?></td>
                            <td class="text-center"><?= number_format((float)$c['min_percentage'], 1) ?>%</td>
                            <td class="text-center"><?= (int)$c['total_seats'] ?></td>
                            <td class="text-center fw-bold text-primary"><?= (int)$c['cap_seats'] ?></td>
                            <td class="text-center text-muted"><?= (int)$c['remaining_seats'] ?></td>
                            <td class="text-center fw-semibold"><?= (int)$c['allotted_cap_seats'] ?></td>
                            <td class="text-center text-success fw-semibold"><?= (int)$c['confirmed_cap_seats'] ?></td>
                            <td class="text-center"><span class="badge <?= (int)$c['available_cap_seats'] > 0 ? 'bg-success' : 'bg-danger' ?>"><?= (int)$c['available_cap_seats'] ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
