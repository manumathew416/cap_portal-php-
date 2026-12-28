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
$appId = (int)$app['id'];

$acStmt = $pdo->prepare('SELECT * FROM student_academic_details WHERE student_id = ? LIMIT 1');
$acStmt->execute([$studentId]);
$academic = $acStmt->fetch();

$prefsStmt = $pdo->prepare("
    SELECT ap.*, cl.name AS college_name, cl.college_code, cl.district, co.name AS course_name, co.course_code
    FROM application_preferences ap
    INNER JOIN colleges cl ON cl.id = ap.college_id
    INNER JOIN courses co ON co.id = ap.course_id
    WHERE ap.application_id = ?
    ORDER BY ap.priority_order ASC
");
$prefsStmt->execute([$appId]);
$prefs = $prefsStmt->fetchAll();

$docsStmt = $pdo->prepare('SELECT * FROM student_documents WHERE student_id = ? ORDER BY created_at ASC');
$docsStmt->execute([$studentId]);
$docs = $docsStmt->fetchAll();
$uploadedTypes = array_unique(array_column($docs, 'document_type'));

$payStmt = $pdo->prepare("SELECT * FROM payments WHERE application_id = ? AND status = 'success' ORDER BY paid_at DESC LIMIT 1");
$payStmt->execute([$appId]);
$payment = $payStmt->fetch();

$checks = [
    'Personal Profile Complete'             => true,
    'Plus Two Academic Marks & Index Mark'  => !empty($academic),
    'At least 1 College & Course Preference'=> count($prefs) > 0,
    'Plus Two Certificate Uploaded'         => in_array('plus_two_certificate', $uploadedTypes, true),
    'Mark Sheet Uploaded'                   => in_array('mark_sheet', $uploadedTypes, true),
    'SSLC Certificate Uploaded'             => in_array('sslc_certificate', $uploadedTypes, true),
    'Application Fee Paid (Simulated)'      => !empty($payment) && $app['payment_status'] === 'paid',
];
$allReady = !in_array(false, $checks, true);
$submissionOpen = is_submission_open($settings);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (!empty($app['is_submitted'])) {
        set_flash('info', 'Your application is already submitted.');
        redirect('student/application.php');
    }
    if (!$submissionOpen) {
        set_flash('danger', 'The application submission window is currently closed.');
        redirect('student/application.php');
    }
    if (!$allReady) {
        set_flash('danger', 'Please complete all checklist requirements before submitting your application.');
        redirect('student/application.php');
    }
    if (empty($_POST['declaration'])) {
        set_flash('danger', 'Please accept the candidate declaration before submitting.');
        redirect('student/application.php');
    }

    $pdo->prepare(
        "UPDATE applications
         SET status = 'submitted', is_submitted = 1, allow_edit = 0,
             index_mark_snapshot = ?, submitted_at = NOW()
         WHERE id = ?"
    )->execute([$academic['index_mark'], $appId]);

    create_notification(
        (int)$auth['id'],
        'student',
        'Application Submitted Successfully',
        "Your MG University CAP UG application ({$student['application_number']}) has been submitted successfully with Index Mark " . number_format((float)$academic['index_mark'], 3) . ". Please download/print your Application Receipt for future reference.",
        'success',
        false,
        null
    );

    set_flash('success', 'Application submitted successfully! Your printable receipt is ready below.');
    redirect('student/application.php');
}

$pageTitle = !empty($app['is_submitted']) ? 'Application Receipt' : 'Review & Final Submission';
$activeNav = 'application';
include __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($app['is_submitted'])): ?>
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <span class="badge bg-success fs-6 px-3 py-2"><i class="bi bi-check-circle-fill me-1"></i>Application Submitted</span>
        <button type="button" class="btn btn-dark btn-sm" data-print><i class="bi bi-printer me-1"></i>Print Application Receipt</button>
    </div>

    <div class="print-sheet">
        <div class="print-header d-flex justify-content-between align-items-start gap-3">
            <div>
                <h4 class="fw-bold serif-heading mb-1"><?= e(UNIVERSITY_NAME) ?></h4>
                <div class="small text-muted">Centralized Admission Portal (CAP) &bull; Undergraduate Admissions <?= e($settings['academic_year']) ?></div>
                <div class="fw-semibold text-primary mt-1">Application Confirmation Receipt</div>
            </div>
            <div class="text-end small">
                <div>Application No:</div>
                <code class="fs-5 fw-bold"><?= e($student['application_number']) ?></code>
                <div class="text-muted mt-1">Submitted: <?= e(format_datetime($app['submitted_at'])) ?></div>
            </div>
        </div>

        <h6 class="fw-bold text-primary border-bottom pb-1 mb-2">1. Candidate Details</h6>
        <div class="row g-2 small mb-4">
            <div class="col-md-4"><span class="text-muted d-block">Full Name</span><strong><?= e($student['full_name']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Date of Birth / Gender</span><strong><?= e(format_date($student['dob'])) ?> / <?= e($student['gender']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Religion / Category</span><strong><?= e($student['religion']) ?> / <?= e($student['category']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Email</span><strong><?= e($student['email']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Mobile</span><strong><?= e($student['mobile']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Reservation</span><strong><?= e($student['reservation_details'] ?: 'None') ?></strong></div>
            <div class="col-12"><span class="text-muted d-block">Address</span><strong><?= e($student['address']) ?><?= $student['district'] ? ', ' . e($student['district']) : '' ?><?= $student['pincode'] ? ' – ' . e($student['pincode']) : '' ?></strong></div>
        </div>

        <?php if ($academic): ?>
        <h6 class="fw-bold text-primary border-bottom pb-1 mb-2">2. Academic Details &amp; Index Mark</h6>
        <div class="small mb-2">Board: <strong><?= e($academic['board']) ?></strong> &bull; Reg No: <strong><?= e($academic['register_number']) ?></strong> &bull; Passing Year: <strong><?= e($academic['passing_year']) ?></strong></div>
        <table class="table table-sm table-bordered small mb-2">
            <thead class="table-light"><tr><th>Subject</th><th>Group</th><th class="text-end">Obtained</th><th class="text-end">Max</th><th>In Index?</th></tr></thead>
            <tbody>
                <tr><td><?= e($academic['language_1_name']) ?></td><td>Language 1</td><td class="text-end"><?= e($academic['language_1_mark']) ?></td><td class="text-end"><?= e($academic['language_1_max']) ?></td><td>No</td></tr>
                <tr><td><?= e($academic['language_2_name']) ?></td><td>Language 2</td><td class="text-end"><?= e($academic['language_2_mark']) ?></td><td class="text-end"><?= e($academic['language_2_max']) ?></td><td>No</td></tr>
                <?php for ($s = 1; $s <= 4; $s++): ?>
                    <tr><td><?= e($academic["subject_{$s}_name"]) ?></td><td>Core <?= $s ?></td><td class="text-end"><?= e($academic["subject_{$s}_mark"]) ?></td><td class="text-end"><?= e($academic["subject_{$s}_max"]) ?></td><td>Yes</td></tr>
                <?php endfor; ?>
            </tbody>
        </table>
        <div class="bg-light border rounded p-2 px-3 d-flex flex-wrap justify-content-between small mb-4">
            <span>Total Marks: <strong><?= e($academic['total_marks']) ?> / <?= e($academic['total_max_marks']) ?></strong></span>
            <span>Core 4-Subject %: <strong><?= number_format((float)$academic['core_percentage'], 3) ?>%</strong></span>
            <span>Grace (<?= e($academic['grace_mark_category'] ?: 'None') ?>): <strong>+<?= e($academic['grace_verified'] ? $academic['grace_marks_approved'] : $academic['grace_marks_claimed']) ?></strong></span>
            <span class="text-primary fs-6">Index Mark: <strong><?= number_format((float)$academic['index_mark'], 3) ?></strong></span>
        </div>
        <?php endif; ?>

        <h6 class="fw-bold text-primary border-bottom pb-1 mb-2">3. Selected College &amp; Course Preferences</h6>
        <table class="table table-sm table-bordered small mb-4">
            <thead class="table-light"><tr><th style="width:60px">Priority</th><th>College</th><th>Course</th></tr></thead>
            <tbody>
                <?php foreach ($prefs as $p): ?>
                    <tr><td class="fw-bold">#<?= (int)$p['priority_order'] ?></td><td><?= e($p['college_name']) ?> (<?= e($p['college_code']) ?>)</td><td><?= e($p['course_name']) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h6 class="fw-bold text-primary border-bottom pb-1 mb-2">4. Payment Details</h6>
        <div class="row g-2 small mb-4">
            <?php if ($payment): ?>
                <div class="col-md-4"><span class="text-muted d-block">Transaction Ref</span><code><?= e($payment['transaction_ref']) ?></code></div>
                <div class="col-md-3"><span class="text-muted d-block">Amount</span><strong><?= e(format_currency($payment['amount'])) ?></strong></div>
                <div class="col-md-3"><span class="text-muted d-block">Method</span><strong><?= e($payment['payment_method']) ?></strong></div>
                <div class="col-md-2"><span class="text-muted d-block">Status</span><strong>Paid (Sim.)</strong></div>
            <?php endif; ?>
        </div>

        <div class="border-top pt-3 small text-muted d-flex justify-content-between">
            <span>Status: <strong><?= e(ucwords(str_replace('_', ' ', $app['status']))) ?></strong></span>
            <span>This is a computer-generated receipt from MG University CAP.</span>
        </div>
    </div>

<?php else: ?>
    <div class="cap-card p-4">
        <h5 class="fw-bold text-primary border-bottom pb-2 mb-3"><i class="bi bi-file-earmark-check-fill me-2"></i>Step 6: Pre-Submission Checklist</h5>
        <div class="list-group mb-4">
            <?php foreach ($checks as $label => $ok): ?>
                <div class="list-group-item d-flex justify-content-between align-items-center small">
                    <span><i class="bi <?= $ok ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?> me-2"></i><?= e($label) ?></span>
                    <span class="badge <?= $ok ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>"><?= $ok ? 'Complete' : 'Pending' ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!$submissionOpen): ?>
            <div class="alert alert-danger small">The application submission window is currently closed.</div>
        <?php endif; ?>

        <form method="post" data-loading>
            <?= csrf_field() ?>
            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox" id="declaration" name="declaration" value="1" required <?= !$allReady ? 'disabled' : '' ?>>
                <label class="form-check-label small" for="declaration">
                    I hereby declare that all personal, academic, reservation, and document details submitted in this CAP application are true and correct to the best of my knowledge. I understand that once submitted, edits will be locked unless enabled by the university administrator.
                </label>
            </div>
            <div class="d-flex justify-content-between">
                <a href="<?= e(url('student/payment.php')) ?>" class="btn btn-outline-secondary">&larr; Back to Payment</a>
                <button type="submit" class="btn btn-success btn-lg px-4" <?= (!$allReady || !$submissionOpen) ? 'disabled' : '' ?> data-confirm="Submit your final application now? You will not be able to edit it afterwards.">
                    <i class="bi bi-send-check-fill me-2"></i>Submit Final Application
                </button>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
