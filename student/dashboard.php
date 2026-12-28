<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_student();
$student = $auth['student'];
$studentId = (int)$student['id'];
$pdo = getDB();
$settings = get_settings();

$appStmt = $pdo->prepare('SELECT * FROM applications WHERE student_id = ? LIMIT 1');
$appStmt->execute([$studentId]);
$app = $appStmt->fetch();

$acadStmt = $pdo->prepare('SELECT * FROM student_academic_details WHERE student_id = ? LIMIT 1');
$acadStmt->execute([$studentId]);
$academic = $acadStmt->fetch();

$prefCntStmt = $pdo->prepare('SELECT COUNT(*) FROM application_preferences WHERE application_id = ?');
$prefCntStmt->execute([$app['id'] ?? 0]);
$prefCount = (int)$prefCntStmt->fetchColumn();

$docCntStmt = $pdo->prepare('SELECT COUNT(*) FROM student_documents WHERE student_id = ?');
$docCntStmt->execute([$studentId]);
$docCount = (int)$docCntStmt->fetchColumn();

$allotStmt = $pdo->prepare("
    SELECT al.*, cl.name AS college_name, co.name AS course_name,
           adm.status AS admission_status, adm.admission_number
    FROM allotments al
    INNER JOIN colleges cl ON cl.id = al.college_id
    INNER JOIN courses co ON co.id = al.course_id
    LEFT JOIN admissions adm ON adm.allotment_id = al.id
    WHERE al.student_id = ? AND al.is_published = 1
    LIMIT 1
");
$allotStmt->execute([$studentId]);
$allotment = $allotStmt->fetch();

$notifications = get_user_notifications((int)$auth['id'], 'student', 6);

// Workflow steps status
$stepDone = [
    'profile'     => true,
    'academic'    => !empty($academic),
    'preferences' => $prefCount > 0,
    'documents'   => $docCount >= 3,
    'payment'     => ($app['payment_status'] ?? 'pending') === 'paid',
    'submitted'   => !empty($app['is_submitted']),
];

$pageTitle = 'Student Dashboard';
$activeNav = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>

<!-- Welcome Card -->
<div class="cap-card p-4 mb-4" style="border-left:4px solid #1d4ed8">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-primary fw-semibold">Application No: <code><?= e($student['application_number']) ?></code> &bull; Category: <?= e($student['category']) ?></div>
            <h4 class="fw-bold mb-1">Welcome, <?= e($student['full_name']) ?></h4>
            <div class="small text-muted">Board: <?= e($student['plus_two_board']) ?> &bull; Reg No: <?= e($student['plus_two_register_number']) ?> &bull; Passing Year: <?= e($student['plus_two_passing_year']) ?></div>
        </div>
        <div>
            <?php if (!$stepDone['submitted']): ?>
                <a href="<?= e(url(!$stepDone['academic'] ? 'student/academic_details.php' : (!$stepDone['preferences'] ? 'student/preferences.php' : (!$stepDone['documents'] ? 'student/documents.php' : (!$stepDone['payment'] ? 'student/payment.php' : 'student/application.php'))))) ?>" class="btn btn-primary">
                    <i class="bi bi-arrow-right-circle me-1"></i>Continue Application
                </a>
            <?php else: ?>
                <a href="<?= e(url('student/application.php')) ?>" class="btn btn-outline-primary"><i class="bi bi-printer me-1"></i>Application Receipt</a>
            <?php endif; ?>
        </div>
    </div>
    <hr class="my-3">
    <div class="step-tracker">
        <a href="<?= e(url('student/profile.php')) ?>" class="step-pill done"><i class="bi bi-check-circle-fill"></i>1. Profile</a>
        <a href="<?= e(url('student/academic_details.php')) ?>" class="step-pill <?= $stepDone['academic'] ? 'done' : 'current' ?>"><i class="bi <?= $stepDone['academic'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>2. Academic &amp; Index</a>
        <a href="<?= e(url('student/preferences.php')) ?>" class="step-pill <?= $stepDone['preferences'] ? 'done' : ($stepDone['academic'] ? 'current' : '') ?>"><i class="bi <?= $stepDone['preferences'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>3. Preferences (<?= $prefCount ?>)</a>
        <a href="<?= e(url('student/documents.php')) ?>" class="step-pill <?= $stepDone['documents'] ? 'done' : ($stepDone['preferences'] ? 'current' : '') ?>"><i class="bi <?= $stepDone['documents'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>4. Documents (<?= $docCount ?>)</a>
        <a href="<?= e(url('student/payment.php')) ?>" class="step-pill <?= $stepDone['payment'] ? 'done' : ($stepDone['documents'] ? 'current' : '') ?>"><i class="bi <?= $stepDone['payment'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>5. Fee Payment</a>
        <a href="<?= e(url('student/application.php')) ?>" class="step-pill <?= $stepDone['submitted'] ? 'done' : ($stepDone['payment'] ? 'current' : '') ?>"><i class="bi <?= $stepDone['submitted'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>6. Final Submit</a>
    </div>
</div>

<!-- Status KPI Grid -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-2">
        <div class="stat-card flex-column gap-1">
            <div class="stat-label mb-0">Application</div>
            <div><?= status_badge($app['status'] ?? 'draft') ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-2">
        <div class="stat-card flex-column gap-1">
            <div class="stat-label mb-0">Submission</div>
            <div class="fw-bold small <?= $stepDone['submitted'] ? 'text-success' : 'text-muted' ?>"><?= $stepDone['submitted'] ? 'Submitted' : 'Not Submitted' ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-2">
        <div class="stat-card flex-column gap-1">
            <div class="stat-label mb-0">Fee Payment</div>
            <div><?= status_badge($app['payment_status'] ?? 'pending') ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-2">
        <div class="stat-card flex-column gap-1">
            <div class="stat-label mb-0">Index Mark</div>
            <div class="fs-5 fw-bold text-primary"><?= $academic ? number_format((float)$academic['index_mark'], 3) : '—' ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-2">
        <div class="stat-card flex-column gap-1">
            <div class="stat-label mb-0">Allotment</div>
            <div><?= $allotment ? status_badge($allotment['status']) : status_badge('not_allotted') ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-2">
        <div class="stat-card flex-column gap-1">
            <div class="stat-label mb-0">Admission</div>
            <div><?= $allotment ? status_badge($allotment['admission_status'] ?? 'pending') : '<span class="small text-muted">—</span>' ?></div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Allotment Snapshot -->
    <div class="col-lg-7">
        <div class="cap-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-award-fill text-warning me-2"></i>Allotment &amp; Admission Status</h6>
                <a href="<?= e(url('student/allotment.php')) ?>" class="btn btn-sm btn-outline-primary">View Details</a>
            </div>
            <?php if ($allotment): ?>
                <div class="alert alert-success mb-0">
                    <div class="fw-bold fs-6 mb-1"><?= e($allotment['course_name']) ?></div>
                    <div class="small mb-2"><?= e($allotment['college_name']) ?></div>
                    <div class="small">
                        Round <strong><?= (int)$allotment['round_number'] ?></strong> &bull;
                        Rank <strong>#<?= (int)$allotment['merit_position'] ?></strong> &bull;
                        Index <strong><?= number_format((float)$allotment['index_mark'], 3) ?></strong> &bull;
                        Memo: <code><?= e($allotment['memo_number']) ?></code>
                    </div>
                    <div class="mt-3">
                        <a href="<?= e(url('student/allotment.php')) ?>" class="btn btn-sm btn-success"><i class="bi bi-download me-1"></i>View / Print Allotment Memo</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="empty-state py-4">
                    <i class="bi bi-hourglass-split"></i>
                    <p class="small mb-0">
                        <?= (int)$settings['allotment_published_round'] > 0
                            ? 'No seat allotted yet in Round ' . (int)$settings['allotment_published_round'] . '. You may be considered in subsequent rounds based on seat availability.'
                            : 'Allotment results have not been published yet. Complete your application submission before the deadline.' ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Notifications -->
    <div class="col-lg-5">
        <div class="cap-card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-bell-fill text-primary me-2"></i>Important Notifications</span>
                <a href="<?= e(url('student/notifications.php')) ?>" class="small text-decoration-none">View All</a>
            </div>
            <div class="p-3 d-flex flex-column gap-2">
                <?php if (empty($notifications)): ?>
                    <p class="small text-muted text-center py-3 mb-0">No notifications yet.</p>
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
