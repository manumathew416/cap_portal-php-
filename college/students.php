<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_college();
$collegeId = (int)$auth['college_id'];
$pdo = getDB();

$viewStudentId = (int)($_GET['student_id'] ?? 0);
$studentDetail = null;
$studentAcad = null;
$studentDocs = [];

if ($viewStudentId > 0) {
    // Strictly verify this student is allotted to THIS college
    $chk = $pdo->prepare("
        SELECT al.*, s.*, co.name AS course_name, co.course_code,
               adm.status AS admission_status, adm.admission_number, adm.remarks AS admission_remarks, adm.confirmed_at
        FROM allotments al
        INNER JOIN students s ON s.id = al.student_id
        INNER JOIN courses co ON co.id = al.course_id
        LEFT JOIN admissions adm ON adm.allotment_id = al.id
        WHERE al.college_id = ? AND al.student_id = ? AND al.is_published = 1
        LIMIT 1
    ");
    $chk->execute([$collegeId, $viewStudentId]);
    $studentDetail = $chk->fetch();

    if (!$studentDetail) {
        set_flash('danger', 'Student record not found or not allotted to your college.');
        redirect('college/students.php');
    }

    $acStmt = $pdo->prepare('SELECT * FROM student_academic_details WHERE student_id = ?');
    $acStmt->execute([$viewStudentId]);
    $studentAcad = $acStmt->fetch();

    $dStmt = $pdo->prepare('SELECT * FROM student_documents WHERE student_id = ? ORDER BY created_at DESC');
    $dStmt->execute([$viewStudentId]);
    $studentDocs = $dStmt->fetchAll();
}

$filterCourse = (int)($_GET['course_id'] ?? 0);
$search = clean_input($_GET['q'] ?? '');

$where = ['al.college_id = ?', 'al.is_published = 1'];
$params = [$collegeId];
if ($filterCourse > 0) {
    $where[] = 'al.course_id = ?';
    $params[] = $filterCourse;
}
if ($search !== '') {
    $where[] = '(s.full_name LIKE ? OR s.application_number LIKE ? OR al.memo_number LIKE ?)';
    $like = "%{$search}%";
    array_push($params, $like, $like, $like);
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT al.*, s.full_name, s.application_number, s.email, s.mobile, s.category, s.plus_two_board,
           co.name AS course_name, co.course_code,
           adm.status AS admission_status, adm.admission_number
    FROM allotments al
    INNER JOIN students s ON s.id = al.student_id
    INNER JOIN courses co ON co.id = al.course_id
    LEFT JOIN admissions adm ON adm.allotment_id = al.id
    {$whereSql}
    ORDER BY co.name ASC, al.merit_position ASC
");
$stmt->execute($params);
$students = $stmt->fetchAll();

$coursesStmt = $pdo->prepare("
    SELECT co.id, co.name FROM college_courses cc
    INNER JOIN courses co ON co.id = cc.course_id
    WHERE cc.college_id = ? AND cc.status = 'active'
    ORDER BY co.name ASC
");
$coursesStmt->execute([$collegeId]);
$collegeCourses = $coursesStmt->fetchAll();

$pageTitle = 'Allotted Students';
$activeNav = 'students';
include __DIR__ . '/../includes/header.php';
?>

<?php if ($studentDetail): ?>
    <div class="cap-card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom pb-3 mb-3">
            <div>
                <h5 class="fw-bold mb-0"><?= e($studentDetail['full_name']) ?> <code class="fs-6 ms-2"><?= e($studentDetail['application_number']) ?></code></h5>
                <div class="small text-muted">Allotted Course: <strong><?= e($studentDetail['course_name']) ?></strong> &bull; Memo: <code><?= e($studentDetail['memo_number']) ?></code> &bull; Round <?= (int)$studentDetail['round_number'] ?> &bull; Merit Rank #<?= (int)$studentDetail['merit_position'] ?></div>
            </div>
            <div class="d-flex gap-2">
                <a href="<?= e(url('college/admissions.php')) ?>" class="btn btn-sm btn-success">Go to Admission Confirmation</a>
                <a href="<?= e(url('college/students.php')) ?>" class="btn btn-sm btn-outline-secondary">Close</a>
            </div>
        </div>
        <div class="row g-4">
            <div class="col-md-6">
                <h6 class="fw-bold text-success mb-2">Candidate Details</h6>
                <table class="table table-sm small mb-0">
                    <tr><td class="text-muted">DOB / Gender</td><td><?= e(format_date($studentDetail['dob'])) ?> / <?= e($studentDetail['gender']) ?></td></tr>
                    <tr><td class="text-muted">Email / Mobile</td><td><?= e($studentDetail['email']) ?> / <?= e($studentDetail['mobile']) ?></td></tr>
                    <tr><td class="text-muted">Religion / Category</td><td><?= e($studentDetail['religion']) ?> / <?= e($studentDetail['category']) ?></td></tr>
                    <tr><td class="text-muted">Plus Two Board</td><td><?= e($studentDetail['plus_two_board']) ?> (Reg: <?= e($studentDetail['plus_two_register_number']) ?>, <?= e($studentDetail['plus_two_passing_year']) ?>)</td></tr>
                    <tr><td class="text-muted">Index Mark</td><td class="fw-bold text-primary"><?= number_format((float)$studentDetail['index_mark'], 3) ?></td></tr>
                    <tr><td class="text-muted">Admission Status</td><td><?= status_badge($studentDetail['admission_status'] ?? 'pending') ?> <?= $studentDetail['admission_number'] ? '<code>' . e($studentDetail['admission_number']) . '</code>' : '' ?></td></tr>
                </table>
            </div>
            <div class="col-md-6">
                <h6 class="fw-bold text-success mb-2">Uploaded Certificates (<?= count($studentDocs) ?>)</h6>
                <?php if (empty($studentDocs)): ?>
                    <p class="small text-muted">No documents uploaded.</p>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($studentDocs as $doc): ?>
                            <div class="border rounded p-2 d-flex justify-content-between align-items-center small">
                                <div>
                                    <div class="fw-semibold"><?= e(document_type_label($doc['document_type'])) ?></div>
                                    <div class="text-muted"><?= e($doc['original_filename']) ?> &bull; <?= status_badge($doc['verification_status']) ?></div>
                                </div>
                                <a href="<?= e(url($doc['file_path'])) ?>" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-eye me-1"></i>View</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="cap-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-person-lines-fill me-2 text-success"></i>Students Allotted to Your College (<?= count($students) ?>)</span>
        <form method="get" class="d-flex flex-wrap gap-2">
            <input type="text" name="q" class="form-control form-control-sm" style="width:190px" placeholder="Search student or memo..." value="<?= e($search) ?>">
            <select name="course_id" class="form-select form-select-sm" style="width:auto">
                <option value="0">All Courses</option>
                <?php foreach ($collegeCourses as $cc): ?>
                    <option value="<?= (int)$cc['id'] ?>" <?= $filterCourse === (int)$cc['id'] ? 'selected' : '' ?>><?= e($cc['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-success">Filter</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover">
            <thead>
                <tr><th>Rank</th><th>App No.</th><th>Candidate</th><th>Course</th><th>Index Mark</th><th>Round / Memo</th><th>Admission</th><th class="text-end">Details</th></tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">No published allotments found for your college.</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $st): ?>
                        <tr>
                            <td class="fw-bold">#<?= (int)$st['merit_position'] ?></td>
                            <td><code><?= e($st['application_number']) ?></code></td>
                            <td>
                                <div class="fw-semibold"><?= e($st['full_name']) ?></div>
                                <div class="small text-muted"><?= e($st['category']) ?> &bull; <?= e($st['mobile']) ?></div>
                            </td>
                            <td class="small fw-semibold"><?= e($st['course_name']) ?></td>
                            <td class="fw-bold text-primary"><?= number_format((float)$st['index_mark'], 3) ?></td>
                            <td class="small">R<?= (int)$st['round_number'] ?> &bull; <code><?= e($st['memo_number']) ?></code></td>
                            <td><?= status_badge($st['admission_status'] ?? 'pending') ?></td>
                            <td class="text-end">
                                <a href="?student_id=<?= (int)$st['student_id'] ?>" class="btn btn-sm btn-outline-success">Inspect Docs</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
