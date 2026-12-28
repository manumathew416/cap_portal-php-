<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_student();
$student = $auth['student'];
$studentId = (int)$student['id'];
$pdo = getDB();
$settings = get_settings();

$allotStmt = $pdo->prepare("
    SELECT al.*, cl.name AS college_name, cl.college_code, cl.address AS college_address,
           cl.district AS college_district, cl.phone AS college_phone,
           co.name AS course_name, co.course_code, co.stream, co.degree_type,
           adm.status AS admission_status, adm.admission_number, adm.confirmed_at, adm.remarks AS admission_remarks
    FROM allotments al
    INNER JOIN colleges cl ON cl.id = al.college_id
    INNER JOIN courses co ON co.id = al.course_id
    LEFT JOIN admissions adm ON adm.allotment_id = al.id
    WHERE al.student_id = ? AND al.is_published = 1
    LIMIT 1
");
$allotStmt->execute([$studentId]);
$allotment = $allotStmt->fetch();

$histStmt = $pdo->prepare("
    SELECT ah.*, cl.name AS college_name, co.name AS course_name
    FROM allotment_history ah
    INNER JOIN colleges cl ON cl.id = ah.college_id
    INNER JOIN courses co ON co.id = ah.course_id
    WHERE ah.student_id = ? AND ah.is_published = 1
    ORDER BY ah.round_number DESC
");
$histStmt->execute([$studentId]);
$history = $histStmt->fetchAll();

$pageTitle = 'Allotment Result & Memo';
$activeNav = 'allotment';
include __DIR__ . '/../includes/header.php';
?>

<?php if ($allotment): ?>
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <span class="badge bg-success fs-6 px-3 py-2">Allotment Published &ndash; Round <?= (int)$allotment['round_number'] ?></span>
        <button type="button" class="btn btn-dark btn-sm" data-print><i class="bi bi-download me-1"></i>Download / Print Allotment Memo</button>
    </div>

    <div class="print-sheet mb-4">
        <div class="print-header d-flex justify-content-between align-items-start gap-3">
            <div>
                <h4 class="fw-bold serif-heading mb-1"><?= e(UNIVERSITY_NAME) ?></h4>
                <div class="small text-muted">Centralized Admission Portal (CAP) &bull; UG Admissions <?= e($settings['academic_year']) ?></div>
                <div class="fw-bold text-primary mt-1 text-uppercase">Provisional Allotment Memo</div>
            </div>
            <div class="text-end small">
                <div class="text-muted">Memo Number</div>
                <code class="fw-bold fs-6"><?= e($allotment['memo_number']) ?></code>
                <div class="text-muted mt-1">Round: <strong><?= (int)$allotment['round_number'] ?></strong></div>
            </div>
        </div>

        <div class="row g-3 small mb-4">
            <div class="col-md-4"><span class="text-muted d-block">Candidate Name</span><strong class="fs-6"><?= e($student['full_name']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Application Number</span><code><?= e($student['application_number']) ?></code></div>
            <div class="col-md-4"><span class="text-muted d-block">Category / Board</span><strong><?= e($student['category']) ?> / <?= e($student['plus_two_board']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Index Mark</span><strong class="fs-5 text-primary"><?= number_format((float)$allotment['index_mark'], 3) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Merit Position (Rank)</span><strong class="fs-5">#<?= (int)$allotment['merit_position'] ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Allotment Status</span><?= status_badge($allotment['status']) ?></div>
        </div>

        <div class="border border-primary rounded p-3 bg-primary-subtle bg-opacity-10 mb-4">
            <div class="small text-primary fw-semibold text-uppercase mb-1">Allotted Institution &amp; Programme (Preference #<?= (int)$allotment['preference_order'] ?>)</div>
            <h5 class="fw-bold mb-1"><?= e($allotment['course_name']) ?> (<?= e($allotment['course_code']) ?>)</h5>
            <div class="fw-semibold"><?= e($allotment['college_name']) ?> (<?= e($allotment['college_code']) ?>)</div>
            <div class="small text-muted"><?= e($allotment['college_address']) ?>, <?= e($allotment['college_district']) ?> &bull; Ph: <?= e($allotment['college_phone']) ?></div>
        </div>

        <?php if (!empty($allotment['admission_status'])): ?>
            <div class="alert <?= $allotment['admission_status'] === 'confirmed' ? 'alert-success' : ($allotment['admission_status'] === 'rejected' ? 'alert-danger' : 'alert-light border') ?> small mb-4">
                <strong>College Admission Status:</strong> <?= status_badge($allotment['admission_status']) ?>
                <?php if ($allotment['admission_number']): ?>
                    &bull; Admission No: <code><?= e($allotment['admission_number']) ?></code>
                <?php endif; ?>
                <?php if ($allotment['confirmed_at']): ?>
                    &bull; Confirmed on <?= e(format_datetime($allotment['confirmed_at'])) ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <h6 class="fw-bold border-bottom pb-1 mb-2">Admission Instructions</h6>
        <div class="small text-muted mb-4"><?= nl2br(e($settings['admission_instructions'])) ?></div>

        <div class="border-top pt-3 small text-muted d-flex justify-content-between">
            <span>Allotted Date: <?= e(format_datetime($allotment['allotted_at'])) ?></span>
            <span>Controller of Examinations / CAP Coordinator &bull; MG University</span>
        </div>
    </div>
<?php else: ?>
    <div class="cap-card p-5 empty-state mb-4">
        <i class="bi bi-award"></i>
        <h5 class="fw-bold text-dark">No Published Allotment Yet</h5>
        <p class="small mb-0">
            <?= (int)$settings['allotment_published_round'] > 0
                ? 'You have not received an allotment up to Round ' . (int)$settings['allotment_published_round'] . '. Please wait for subsequent rounds.'
                : 'Centralized allotment results have not been published yet. Please check back after the published date.' ?>
        </p>
    </div>
<?php endif; ?>

<?php if (!empty($history)): ?>
    <div class="cap-card no-print">
        <div class="card-header"><i class="bi bi-clock-history me-2 text-primary"></i>My Round-by-Round Allotment History</div>
        <div class="table-responsive">
            <table class="table table-cap">
                <thead><tr><th>Round</th><th>College &amp; Course</th><th>Pref #</th><th>Rank</th><th>Index</th><th>Action</th><th>Memo No.</th></tr></thead>
                <tbody>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td class="fw-bold">Round <?= (int)$h['round_number'] ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($h['course_name']) ?></div>
                                <div class="small text-muted"><?= e($h['college_name']) ?></div>
                            </td>
                            <td>#<?= (int)$h['preference_order'] ?></td>
                            <td>#<?= (int)$h['merit_position'] ?></td>
                            <td><?= number_format((float)$h['index_mark'], 3) ?></td>
                            <td><?= status_badge($h['action_type']) ?></td>
                            <td><code><?= e($h['memo_number']) ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
