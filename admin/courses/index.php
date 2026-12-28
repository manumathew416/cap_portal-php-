<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_admin();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = clean_input($_POST['action'] ?? '');
    $courseId = (int)($_POST['course_id'] ?? 0);
    if ($courseId > 0 && $action === 'toggle_status') {
        $stmt = $pdo->prepare('SELECT status, name FROM courses WHERE id = ?');
        $stmt->execute([$courseId]);
        $co = $stmt->fetch();
        if ($co) {
            $newStatus = $co['status'] === 'active' ? 'inactive' : 'active';
            $pdo->prepare('UPDATE courses SET status = ? WHERE id = ?')->execute([$newStatus, $courseId]);
            set_flash('success', "{$co['name']} marked as {$newStatus}.");
        }
    }
    redirect('admin/courses/index.php');
}

$search = clean_input($_GET['q'] ?? '');
$stream = clean_input($_GET['stream'] ?? '');

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(c.name LIKE ? OR c.course_code LIKE ?)';
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}
if ($stream !== '') {
    $where[] = 'c.stream = ?';
    $params[] = $stream;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = $pdo->prepare("
    SELECT c.*,
           COUNT(DISTINCT cc.college_id) AS college_count,
           COALESCE(SUM(sm.cap_seats), 0) AS cap_seats
    FROM courses c
    LEFT JOIN college_courses cc ON cc.course_id = c.id AND cc.status = 'active'
    LEFT JOIN seat_matrix sm ON sm.course_id = c.id
    {$whereSql}
    GROUP BY c.id
    ORDER BY c.stream ASC, c.name ASC
");
$stmt->execute($params);
$courses = $stmt->fetchAll();

$streams = ['Arts', 'Science', 'Commerce', 'Management', 'Computer Applications', 'Social Work', 'Other'];
$pageTitle = 'Course Management';
$activeNav = 'courses';
include __DIR__ . '/../../includes/header.php';
?>

<div class="cap-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-book-half me-2 text-primary"></i>Undergraduate Courses (<?= count($courses) ?>)</span>
        <a href="<?= e(url('admin/courses/form.php')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-circle me-1"></i>Add Course</a>
    </div>
    <div class="p-3 border-bottom bg-light">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-4">
                <input type="text" name="q" class="form-control form-control-sm" placeholder="Search course code or name..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="stream" class="form-select form-select-sm">
                    <option value="">All Streams</option>
                    <?php foreach ($streams as $st): ?>
                        <option value="<?= e($st) ?>" <?= $stream === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-dark">Filter</button>
                <a href="<?= e(url('admin/courses/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Course Name</th>
                    <th>Stream</th>
                    <th>Min %</th>
                    <th>Required Subjects</th>
                    <th>Colleges</th>
                    <th>CAP Seats</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($courses)): ?>
                    <tr><td colspan="9" class="text-center py-4 text-muted">No courses found.</td></tr>
                <?php else: ?>
                    <?php foreach ($courses as $co): ?>
                        <tr>
                            <td><code class="fw-bold"><?= e($co['course_code']) ?></code></td>
                            <td>
                                <div class="fw-semibold"><?= e($co['name']) ?></div>
                                <div class="small text-muted"><?= e($co['degree_type']) ?> &bull; <?= (int)$co['duration_years'] ?> Yrs</div>
                            </td>
                            <td><?= e($co['stream']) ?></td>
                            <td><?= number_format((float)$co['min_percentage'], 1) ?>%</td>
                            <td class="small"><?= $co['required_subjects'] ? e($co['required_subjects']) : '<span class="text-muted">Any</span>' ?></td>
                            <td><?= (int)$co['college_count'] ?></td>
                            <td><strong><?= (int)$co['cap_seats'] ?></strong></td>
                            <td><?= status_badge($co['status']) ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('admin/courses/form.php?id=' . (int)$co['id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="course_id" value="<?= (int)$co['id'] ?>">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Activate/Deactivate"><i class="bi bi-power"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
