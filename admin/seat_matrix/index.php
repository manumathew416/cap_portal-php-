<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_admin();
$pdo = getDB();
$settings = get_settings();
$capPct = (float)($settings['cap_seat_percentage'] ?? 50.0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $collegeId = (int)($_POST['college_id'] ?? 0);
    $courseId = (int)($_POST['course_id'] ?? 0);
    $totalSeats = max(0, (int)($_POST['total_seats'] ?? 0));

    if ($collegeId > 0 && $courseId > 0) {
        $split = calculate_cap_split($totalSeats, $capPct);
        $newCap = $split['cap_seats'];
        $newRem = $split['remaining_seats'];

        $stmt = $pdo->prepare('SELECT * FROM seat_matrix WHERE college_id = ? AND course_id = ?');
        $stmt->execute([$collegeId, $courseId]);
        $existing = $stmt->fetch();

        if ($existing) {
            $allotted = (int)$existing['allotted_cap_seats'];
            if ($newCap < $allotted) {
                set_flash('danger', "Cannot set total seats to {$totalSeats}: calculated CAP seats ({$newCap}) would be less than already allotted seats ({$allotted}).");
            } else {
                $avail = $newCap - $allotted;
                $pdo->prepare(
                    'UPDATE seat_matrix SET total_seats = ?, cap_seats = ?, remaining_seats = ?, available_cap_seats = ?
                     WHERE id = ?'
                )->execute([$totalSeats, $newCap, $newRem, $avail, $existing['id']]);
                set_flash('success', "Seat matrix updated: {$totalSeats} total → {$newCap} CAP ({$capPct}%), {$newRem} remaining, {$avail} available.");
            }
        } else {
            $pdo->prepare(
                "INSERT INTO college_courses (college_id, course_id, status) VALUES (?, ?, 'active')
                 ON DUPLICATE KEY UPDATE status = 'active'"
            )->execute([$collegeId, $courseId]);
            $pdo->prepare(
                'INSERT INTO seat_matrix (college_id, course_id, total_seats, cap_seats, remaining_seats, allotted_cap_seats, confirmed_cap_seats, available_cap_seats)
                 VALUES (?, ?, ?, ?, ?, 0, 0, ?)'
            )->execute([$collegeId, $courseId, $totalSeats, $newCap, $newRem, $newCap]);
            set_flash('success', "Seat matrix configured: {$newCap} CAP seats created.");
        }
    }
    redirect('admin/seat_matrix/index.php' . (!empty($_GET['college_id']) ? '?college_id=' . (int)$_GET['college_id'] : ''));
}

$filterCollege = (int)($_GET['college_id'] ?? 0);
$filterCourse = (int)($_GET['course_id'] ?? 0);

$where = ["cc.status = 'active'", "cl.status = 'active'", "co.status = 'active'"];
$params = [];
if ($filterCollege > 0) {
    $where[] = 'cc.college_id = ?';
    $params[] = $filterCollege;
}
if ($filterCourse > 0) {
    $where[] = 'cc.course_id = ?';
    $params[] = $filterCourse;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT cc.college_id, cc.course_id,
           cl.college_code, cl.name AS college_name, cl.district,
           co.course_code, co.name AS course_name, co.stream,
           COALESCE(sm.total_seats, 0) AS total_seats,
           COALESCE(sm.cap_seats, 0) AS cap_seats,
           COALESCE(sm.remaining_seats, 0) AS remaining_seats,
           COALESCE(sm.allotted_cap_seats, 0) AS allotted_cap_seats,
           COALESCE(sm.confirmed_cap_seats, 0) AS confirmed_cap_seats,
           COALESCE(sm.available_cap_seats, 0) AS available_cap_seats
    FROM college_courses cc
    INNER JOIN colleges cl ON cl.id = cc.college_id
    INNER JOIN courses co ON co.id = cc.course_id
    LEFT JOIN seat_matrix sm ON sm.college_id = cc.college_id AND sm.course_id = cc.course_id
    {$whereSql}
    ORDER BY cl.name ASC, co.name ASC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$colleges = $pdo->query("SELECT id, college_code, name FROM colleges WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$courses = $pdo->query("SELECT id, course_code, name FROM courses WHERE status = 'active' ORDER BY name ASC")->fetchAll();

$sumTotal = array_sum(array_column($rows, 'total_seats'));
$sumCap = array_sum(array_column($rows, 'cap_seats'));
$sumRem = array_sum(array_column($rows, 'remaining_seats'));
$sumAvail = array_sum(array_column($rows, 'available_cap_seats'));
$sumAllot = array_sum(array_column($rows, 'allotted_cap_seats'));

$pageTitle = 'Seat Matrix Management';
$activeNav = 'seat_matrix';
include __DIR__ . '/../../includes/header.php';
?>

<div class="alert alert-info d-flex align-items-center gap-2 small shadow-sm">
    <i class="bi bi-pie-chart-fill fs-5"></i>
    <div>
        <strong><?= e(number_format($capPct, 0)) ?>% CAP Seat Rule Active:</strong>
        For every college-course pair, only <strong><?= e(number_format($capPct, 0)) ?>%</strong> of total sanctioned seats are allotted through CAP (using floor integer division). The remaining seats are tracked separately for management/non-CAP quotas.
    </div>
</div>

<!-- Totals -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="stat-card"><div><div class="stat-label">Total Sanctioned</div><div class="stat-value"><?= number_format($sumTotal) ?></div></div><span class="stat-icon bg-secondary-subtle text-dark"><i class="bi bi-grid"></i></span></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div><div class="stat-label">CAP Seats (<?= e(number_format($capPct, 0)) ?>%)</div><div class="stat-value text-primary"><?= number_format($sumCap) ?></div></div><span class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-pie-chart"></i></span></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div><div class="stat-label">Remaining (Non-CAP)</div><div class="stat-value text-muted"><?= number_format($sumRem) ?></div></div><span class="stat-icon bg-light text-muted"><i class="bi bi-layers"></i></span></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div><div class="stat-label">Available / Allotted</div><div class="stat-value text-success"><?= number_format($sumAvail) ?> <span class="fs-6 text-muted fw-normal">/ <?= number_format($sumAllot) ?></span></div></div><span class="stat-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></span></div></div>
</div>

<div class="cap-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-table me-2 text-primary"></i>College-Wise &amp; Course-Wise Seat Matrix</span>
        <form method="get" class="d-flex flex-wrap gap-2">
            <select name="college_id" class="form-select form-select-sm" style="width:auto">
                <option value="0">All Colleges</option>
                <?php foreach ($colleges as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= $filterCollege === (int)$cl['id'] ? 'selected' : '' ?>><?= e($cl['college_code'] . ' – ' . $cl['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="course_id" class="form-select form-select-sm" style="width:auto">
                <option value="0">All Courses</option>
                <?php foreach ($courses as $co): ?>
                    <option value="<?= (int)$co['id'] ?>" <?= $filterCourse === (int)$co['id'] ? 'selected' : '' ?>><?= e($co['course_code'] . ' – ' . $co['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-dark">Filter</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover">
            <thead>
                <tr>
                    <th>College</th>
                    <th>Course</th>
                    <th style="width:130px">Total Seats</th>
                    <th class="text-center">CAP (<?= e(number_format($capPct, 0)) ?>%)</th>
                    <th class="text-center">Remaining</th>
                    <th class="text-center">Allotted</th>
                    <th class="text-center">Confirmed</th>
                    <th class="text-center">Available CAP</th>
                    <th class="text-end">Save</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="9" class="text-center py-4 text-muted">No college-course mappings found. Assign courses to colleges first.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $idx => $r): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($r['college_name']) ?></div>
                                <div class="small text-muted"><?= e($r['college_code']) ?> &bull; <?= e($r['district']) ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($r['course_name']) ?></div>
                                <div class="small text-muted"><?= e($r['course_code']) ?> &bull; <?= e($r['stream']) ?></div>
                            </td>
                            <td>
                                <form method="post" id="smForm<?= $idx ?>" class="d-flex align-items-center gap-1">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="college_id" value="<?= (int)$r['college_id'] ?>">
                                    <input type="hidden" name="course_id" value="<?= (int)$r['course_id'] ?>">
                                    <input type="number" name="total_seats" class="form-control form-control-sm" min="0" max="500"
                                           value="<?= (int)$r['total_seats'] ?>"
                                           data-total-seats-input
                                           data-cap-pct="<?= e($capPct) ?>"
                                           data-cap-target="#capPreview<?= $idx ?>"
                                           data-rem-target="#remPreview<?= $idx ?>">
                                </form>
                            </td>
                            <td class="text-center"><span class="badge bg-primary-subtle text-primary fs-6" id="capPreview<?= $idx ?>"><?= (int)$r['cap_seats'] ?></span></td>
                            <td class="text-center"><span class="badge bg-light text-dark border fs-6" id="remPreview<?= $idx ?>"><?= (int)$r['remaining_seats'] ?></span></td>
                            <td class="text-center fw-semibold"><?= (int)$r['allotted_cap_seats'] ?></td>
                            <td class="text-center text-success fw-semibold"><?= (int)$r['confirmed_cap_seats'] ?></td>
                            <td class="text-center">
                                <span class="badge <?= (int)$r['available_cap_seats'] > 0 ? 'bg-success' : 'bg-danger' ?>">
                                    <?= (int)$r['available_cap_seats'] ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <button type="submit" form="smForm<?= $idx ?>" class="btn btn-sm btn-primary"><i class="bi bi-check2"></i> Update</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
