<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_admin();
$pdo = getDB();

$id = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;
$course = [
    'course_code' => '', 'name' => '', 'stream' => 'Science', 'degree_type' => 'B.Sc Honours',
    'duration_years' => 4, 'min_percentage' => 45.00,
    'eligible_boards' => 'Kerala HSE,VHSE,CBSE,ICSE,Other', 'required_subjects' => '',
    'eligibility_description' => '', 'description' => '', 'status' => 'active',
];
$assignedCollegeIds = [];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM courses WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('danger', 'Course not found.');
        redirect('admin/courses/index.php');
    }
    $course = $row;
    $cStmt = $pdo->prepare("SELECT college_id FROM college_courses WHERE course_id = ? AND status = 'active'");
    $cStmt->execute([$id]);
    $assignedCollegeIds = array_map('intval', $cStmt->fetchAll(PDO::FETCH_COLUMN));
}

$allColleges = $pdo->query("SELECT id, college_code, name, district FROM colleges WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$streams = ['Arts', 'Science', 'Commerce', 'Management', 'Computer Applications', 'Social Work', 'Other'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    foreach (['course_code', 'name', 'stream', 'degree_type', 'eligible_boards', 'required_subjects', 'eligibility_description', 'description', 'status'] as $f) {
        $course[$f] = clean_input($_POST[$f] ?? '');
    }
    $course['course_code'] = strtoupper($course['course_code']);
    $course['duration_years'] = max(1, min(6, (int)($_POST['duration_years'] ?? 4)));
    $course['min_percentage'] = max(0, min(100, (float)($_POST['min_percentage'] ?? 45)));
    $selectedColleges = array_map('intval', $_POST['colleges'] ?? []);

    if ($course['course_code'] === '') $errors[] = 'Course code is required.';
    if ($course['name'] === '') $errors[] = 'Course name is required.';
    if (!in_array($course['stream'], $streams, true)) $errors[] = 'Invalid stream.';
    if (!in_array($course['status'], ['active', 'inactive'], true)) $course['status'] = 'active';

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            if ($isEdit) {
                $pdo->prepare(
                    "UPDATE courses SET course_code = ?, name = ?, stream = ?, degree_type = ?, duration_years = ?,
                     min_percentage = ?, eligible_boards = ?, required_subjects = ?, eligibility_description = ?,
                     description = ?, status = ? WHERE id = ?"
                )->execute([
                    $course['course_code'], $course['name'], $course['stream'], $course['degree_type'],
                    $course['duration_years'], $course['min_percentage'], $course['eligible_boards'],
                    $course['required_subjects'], $course['eligibility_description'], $course['description'],
                    $course['status'], $id,
                ]);
                $courseId = $id;
            } else {
                $pdo->prepare(
                    "INSERT INTO courses (course_code, name, stream, degree_type, duration_years,
                     min_percentage, eligible_boards, required_subjects, eligibility_description, description, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $course['course_code'], $course['name'], $course['stream'], $course['degree_type'],
                    $course['duration_years'], $course['min_percentage'], $course['eligible_boards'],
                    $course['required_subjects'], $course['eligibility_description'], $course['description'],
                    $course['status'],
                ]);
                $courseId = (int)$pdo->lastInsertId();
            }

            // Sync colleges
            $pdo->prepare("UPDATE college_courses SET status = 'inactive' WHERE course_id = ?")->execute([$courseId]);
            $upCC = $pdo->prepare(
                "INSERT INTO college_courses (college_id, course_id, status) VALUES (?, ?, 'active')
                 ON DUPLICATE KEY UPDATE status = 'active'"
            );
            $insSM = $pdo->prepare(
                "INSERT IGNORE INTO seat_matrix (college_id, course_id, total_seats, cap_seats, remaining_seats, allotted_cap_seats, confirmed_cap_seats, available_cap_seats)
                 VALUES (?, ?, 0, 0, 0, 0, 0, 0)"
            );
            foreach ($selectedColleges as $clid) {
                $upCC->execute([$clid, $courseId]);
                $insSM->execute([$clid, $courseId]);
            }

            $pdo->commit();
            set_flash('success', $isEdit ? 'Course updated successfully.' : 'Course created successfully.');
            redirect('admin/courses/index.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = str_contains($e->getMessage(), 'Duplicate') ? 'Course code already exists.' : 'Failed to save course.';
        }
    }
    $assignedCollegeIds = $selectedColleges;
}

$pageTitle = $isEdit ? 'Edit Course' : 'Add Course';
$activeNav = 'courses';
include __DIR__ . '/../../includes/header.php';
?>

<div class="cap-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-plus me-2 text-primary"></i><?= e($pageTitle) ?></span>
        <a href="<?= e(url('admin/courses/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Back to Courses</a>
    </div>
    <form method="post" class="p-4 needs-validation" novalidate data-loading>
        <?= csrf_field() ?>
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger small"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Course Code *</label>
                <input type="text" name="course_code" class="form-control text-uppercase" required placeholder="e.g. BSC-CS" value="<?= e($course['course_code']) ?>">
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Course Name *</label>
                <input type="text" name="name" class="form-control" required value="<?= e($course['name']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Stream *</label>
                <select name="stream" class="form-select" required>
                    <?php foreach ($streams as $st): ?>
                        <option value="<?= e($st) ?>" <?= $course['stream'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Degree Type</label>
                <input type="text" name="degree_type" class="form-control" value="<?= e($course['degree_type']) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Duration (Years)</label>
                <input type="number" name="duration_years" class="form-control" min="1" max="6" value="<?= (int)$course['duration_years'] ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Minimum Core %</label>
                <input type="number" name="min_percentage" class="form-control" step="0.5" min="0" max="100" value="<?= e($course['min_percentage']) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Status</label>
                <select name="status" class="form-select">
                    <option value="active" <?= $course['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $course['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>

            <div class="col-12 mt-3">
                <h6 class="fw-bold text-primary border-bottom pb-2">Eligibility Configuration</h6>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Eligible Boards (comma-separated)</label>
                <input type="text" name="eligible_boards" class="form-control" value="<?= e($course['eligible_boards']) ?>">
                <div class="form-text">Use <code>ALL</code> or comma-separated list (e.g. <code>Kerala HSE,CBSE,ICSE</code>).</div>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Required Core Subjects (optional)</label>
                <input type="text" name="required_subjects" class="form-control" placeholder="e.g. Physics,Mathematics or Mathematics/Computer Science" value="<?= e($course['required_subjects']) ?>">
                <div class="form-text">Use <code>,</code> for AND and <code>/</code> for OR. Leave blank if any stream is eligible.</div>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Eligibility Summary</label>
                <textarea name="eligibility_description" class="form-control" rows="2"><?= e($course['eligibility_description']) ?></textarea>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Course Description</label>
                <textarea name="description" class="form-control" rows="2"><?= e($course['description']) ?></textarea>
            </div>

            <div class="col-12 mt-3">
                <h6 class="fw-bold text-primary border-bottom pb-2">Associate with Colleges</h6>
                <div class="row g-2">
                    <?php foreach ($allColleges as $cl): ?>
                        <div class="col-md-6">
                            <label class="border rounded p-2 d-flex align-items-center gap-2 bg-light" style="cursor:pointer">
                                <input class="form-check-input mt-0" type="checkbox" name="colleges[]" value="<?= (int)$cl['id'] ?>" <?= in_array((int)$cl['id'], $assignedCollegeIds, true) ? 'checked' : '' ?>>
                                <span class="small">
                                    <strong><?= e($cl['college_code']) ?></strong> &ndash; <?= e($cl['name']) ?>
                                    <span class="text-muted">(<?= e($cl['district']) ?>)</span>
                                </span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="mt-4 pt-3 border-top d-flex justify-content-end gap-2">
            <a href="<?= e(url('admin/courses/index.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-2"></i>Save Course</button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
