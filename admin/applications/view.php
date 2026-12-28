<?php
require_once __DIR__ . '/../../includes/auth_check.php';
$admin = require_admin();
$pdo = getDB();
$settings = get_settings();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT a.*, s.user_id, s.full_name, s.dob, s.gender, s.email, s.mobile, s.address, s.district,
           s.pincode, s.religion, s.category, s.caste_community, s.reservation_details,
           s.plus_two_board, s.plus_two_register_number, s.plus_two_passing_year, s.school_name,
           s.guardian_name, s.guardian_mobile
    FROM applications a
    INNER JOIN students s ON s.id = a.student_id
    WHERE a.id = ?
");
$stmt->execute([$id]);
$app = $stmt->fetch();

if (!$app) {
    set_flash('danger', 'Application not found.');
    redirect('admin/applications/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = clean_input($_POST['action'] ?? '');

    if ($action === 'verify_application') {
        $newStatus = clean_input($_POST['status'] ?? $app['status']);
        $remarks = clean_input($_POST['verification_remarks'] ?? '');
        $allowEdit = isset($_POST['allow_edit']) ? 1 : 0;
        if (in_array($newStatus, ['submitted', 'under_verification', 'verified', 'returned', 'rejected'], true)) {
            $pdo->prepare(
                "UPDATE applications SET status = ?, verification_remarks = ?, allow_edit = ?, verified_by = ?, verified_at = NOW()
                 WHERE id = ?"
            )->execute([$newStatus, $remarks, $allowEdit, $admin['id'], $id]);

            create_notification(
                (int)$app['user_id'],
                'student',
                'Application Status Updated: ' . ucwords(str_replace('_', ' ', $newStatus)),
                "Your application ({$app['application_number']}) status has been updated to '" . ucwords(str_replace('_', ' ', $newStatus)) . "'." . ($remarks ? " Remarks: {$remarks}" : ''),
                $newStatus === 'verified' ? 'success' : ($newStatus === 'rejected' ? 'danger' : 'warning'),
                false,
                $admin['id']
            );
            set_flash('success', 'Application verification status saved.');
        }
    } elseif ($action === 'verify_grace') {
        $approvedGrace = max(0.0, min((float)$settings['max_grace_marks'], (float)($_POST['grace_marks_approved'] ?? 0)));
        $acadStmt = $pdo->prepare('SELECT * FROM student_academic_details WHERE student_id = ?');
        $acadStmt->execute([$app['student_id']]);
        $acad = $acadStmt->fetch();
        if ($acad) {
            $acad['grace_marks_approved'] = $approvedGrace;
            $acad['grace_verified'] = 1;
            $calc = calculate_index_mark($acad, (float)$settings['max_grace_marks'], true);
            $pdo->prepare(
                'UPDATE student_academic_details SET grace_marks_approved = ?, grace_verified = 1,
                 core_percentage = ?, index_mark = ?, total_marks = ?, total_max_marks = ? WHERE id = ?'
            )->execute([
                $approvedGrace, $calc['core_percentage'], $calc['index_mark'],
                $calc['total_marks'], $calc['total_max_marks'], $acad['id'],
            ]);
            $pdo->prepare('UPDATE applications SET index_mark_snapshot = ? WHERE id = ?')
                ->execute([$calc['index_mark'], $id]);
            set_flash('success', "Grace marks verified ({$approvedGrace}). Recalculated Index Mark: {$calc['index_mark']}.");
        }
    } elseif ($action === 'verify_doc') {
        $docId = (int)($_POST['doc_id'] ?? 0);
        $docStatus = clean_input($_POST['doc_status'] ?? 'pending');
        $docRemarks = clean_input($_POST['doc_remarks'] ?? '');
        if ($docId > 0 && in_array($docStatus, ['pending', 'verified', 'rejected'], true)) {
            $pdo->prepare('UPDATE student_documents SET verification_status = ?, remarks = ? WHERE id = ? AND student_id = ?')
                ->execute([$docStatus, $docRemarks, $docId, $app['student_id']]);
            set_flash('success', 'Document verification updated.');
        }
    }
    redirect('admin/applications/view.php?id=' . $id);
}

$acadStmt = $pdo->prepare('SELECT * FROM student_academic_details WHERE student_id = ?');
$acadStmt->execute([$app['student_id']]);
$academic = $acadStmt->fetch();

$prefsStmt = $pdo->prepare("
    SELECT ap.*, cl.name AS college_name, cl.college_code, co.name AS course_name, co.course_code,
           co.min_percentage, co.eligible_boards, co.required_subjects, sm.available_cap_seats
    FROM application_preferences ap
    INNER JOIN colleges cl ON cl.id = ap.college_id
    INNER JOIN courses co ON co.id = ap.course_id
    LEFT JOIN seat_matrix sm ON sm.college_id = ap.college_id AND sm.course_id = ap.course_id
    WHERE ap.application_id = ?
    ORDER BY ap.priority_order ASC
");
$prefsStmt->execute([$id]);
$prefs = $prefsStmt->fetchAll();

$docsStmt = $pdo->prepare('SELECT * FROM student_documents WHERE student_id = ? ORDER BY created_at DESC');
$docsStmt->execute([$app['student_id']]);
$docs = $docsStmt->fetchAll();

$payStmt = $pdo->prepare('SELECT * FROM payments WHERE application_id = ? ORDER BY created_at DESC');
$payStmt->execute([$id]);
$payments = $payStmt->fetchAll();

$pageTitle = 'Review Application ' . $app['application_number'];
$activeNav = 'applications';
include __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h5 class="fw-bold mb-0"><?= e($app['full_name']) ?> <code class="ms-2 fs-6"><?= e($app['application_number']) ?></code></h5>
        <div class="small text-muted">Submitted: <?= e(format_datetime($app['submitted_at'])) ?> &bull; Status: <?= status_badge($app['status']) ?> <?= status_badge($app['payment_status']) ?></div>
    </div>
    <a href="<?= e(url('admin/applications/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Back to Queue</a>
</div>

<div class="row g-4">
    <div class="col-lg-8 d-flex flex-column gap-4">
        <!-- Personal Details -->
        <div class="cap-card p-4">
            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">Personal &amp; Community Details</h6>
            <div class="row g-2 small">
                <div class="col-md-4"><span class="text-muted d-block">Date of Birth</span><strong><?= e(format_date($app['dob'])) ?></strong></div>
                <div class="col-md-4"><span class="text-muted d-block">Gender</span><strong><?= e($app['gender']) ?></strong></div>
                <div class="col-md-4"><span class="text-muted d-block">Mobile</span><strong><?= e($app['mobile']) ?></strong></div>
                <div class="col-md-4"><span class="text-muted d-block">Email</span><strong><?= e($app['email']) ?></strong></div>
                <div class="col-md-4"><span class="text-muted d-block">Religion / Category</span><strong><?= e($app['religion']) ?> / <?= e($app['category']) ?></strong></div>
                <div class="col-md-4"><span class="text-muted d-block">Reservation</span><strong><?= e($app['reservation_details'] ?: 'None') ?></strong></div>
                <div class="col-12"><span class="text-muted d-block">Address</span><strong><?= e($app['address']) ?><?= $app['district'] ? ', ' . e($app['district']) : '' ?><?= $app['pincode'] ? ' – ' . e($app['pincode']) : '' ?></strong></div>
            </div>
        </div>

        <!-- Academic & Index Mark -->
        <div class="cap-card p-4">
            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">Plus Two Academic Details &amp; Index Mark</h6>
            <?php if (!$academic): ?>
                <p class="text-muted small mb-0">Candidate has not entered academic marks yet.</p>
            <?php else: ?>
                <div class="small text-muted mb-2">
                    Board: <strong class="text-dark"><?= e($academic['board']) ?></strong> &bull;
                    Reg No: <strong class="text-dark"><?= e($academic['register_number']) ?></strong> &bull;
                    Year: <strong class="text-dark"><?= e($academic['passing_year']) ?></strong>
                </div>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered small">
                        <thead class="table-light"><tr><th>Subject</th><th>Type</th><th class="text-end">Obtained</th><th class="text-end">Max</th><th>Index Mark?</th></tr></thead>
                        <tbody>
                            <tr><td><?= e($academic['language_1_name']) ?></td><td>Language 1</td><td class="text-end"><?= e($academic['language_1_mark']) ?></td><td class="text-end"><?= e($academic['language_1_max']) ?></td><td><span class="badge bg-secondary">Excluded</span></td></tr>
                            <tr><td><?= e($academic['language_2_name']) ?></td><td>Language 2</td><td class="text-end"><?= e($academic['language_2_mark']) ?></td><td class="text-end"><?= e($academic['language_2_max']) ?></td><td><span class="badge bg-secondary">Excluded</span></td></tr>
                            <?php for ($s = 1; $s <= 4; $s++): ?>
                                <tr><td><?= e($academic["subject_{$s}_name"]) ?></td><td>Core Subject <?= $s ?></td><td class="text-end"><?= e($academic["subject_{$s}_mark"]) ?></td><td class="text-end"><?= e($academic["subject_{$s}_max"]) ?></td><td><span class="badge bg-success">Included</span></td></tr>
                            <?php endfor; ?>
                        </tbody>
                        <tfoot class="table-light fw-semibold">
                            <tr><td colspan="2">Total (All 6 Subjects)</td><td class="text-end"><?= e($academic['total_marks']) ?></td><td class="text-end"><?= e($academic['total_max_marks']) ?></td><td>Core %: <?= number_format((float)$academic['core_percentage'], 3) ?>%</td></tr>
                        </tfoot>
                    </table>
                </div>
                <div class="bg-light border rounded p-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="small text-muted">Grace Category: <strong><?= e($academic['grace_mark_category'] ?: 'None') ?></strong> &bull; Claimed: <strong><?= e($academic['grace_marks_claimed']) ?></strong></div>
                        <div class="fs-5 fw-bold text-primary">Index Mark: <?= number_format((float)$academic['index_mark'], 3) ?></div>
                    </div>
                    <form method="post" class="d-flex align-items-center gap-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="verify_grace">
                        <label class="small fw-semibold mb-0">Approved Grace:</label>
                        <input type="number" name="grace_marks_approved" class="form-control form-control-sm" style="width:90px" step="0.5" min="0" max="<?= e($settings['max_grace_marks']) ?>" value="<?= e($academic['grace_verified'] ? $academic['grace_marks_approved'] : $academic['grace_marks_claimed']) ?>">
                        <button type="submit" class="btn btn-sm btn-success">Verify Grace</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>

        <!-- Preferences -->
        <div class="cap-card p-4">
            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">Selected College &amp; Course Preferences (<?= count($prefs) ?>)</h6>
            <?php if (empty($prefs)): ?>
                <p class="text-muted small mb-0">No preferences added yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-cap">
                        <thead><tr><th>#</th><th>College</th><th>Course</th><th>Eligibility</th><th>Avail CAP</th></tr></thead>
                        <tbody>
                            <?php foreach ($prefs as $p): ?>
                                <?php $elig = $academic ? check_course_eligibility($app, $academic, $p) : ['eligible' => false, 'reason' => 'No marks']; ?>
                                <tr>
                                    <td class="fw-bold">#<?= (int)$p['priority_order'] ?></td>
                                    <td><?= e($p['college_name']) ?></td>
                                    <td><?= e($p['course_name']) ?></td>
                                    <td>
                                        <?php if ($elig['eligible']): ?>
                                            <span class="badge bg-success-subtle text-success">Eligible</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger" title="<?= e($elig['reason']) ?>">Not Eligible</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= (int)($p['available_cap_seats'] ?? 0) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Documents -->
        <div class="cap-card p-4">
            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">Uploaded Documents (<?= count($docs) ?>)</h6>
            <?php if (empty($docs)): ?>
                <p class="text-muted small mb-0">No documents uploaded.</p>
            <?php else: ?>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($docs as $d): ?>
                        <div class="border rounded p-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="fw-semibold small"><?= e(document_type_label($d['document_type'])) ?> <?= status_badge($d['verification_status']) ?></div>
                                <div class="small text-muted"><?= e($d['original_filename']) ?> (<?= e(format_bytes((int)$d['file_size'])) ?>)</div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <a href="<?= e(url($d['file_path'])) ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i> View</a>
                                <form method="post" class="d-flex gap-1">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="verify_doc">
                                    <input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>">
                                    <select name="doc_status" class="form-select form-select-sm" style="width:auto">
                                        <option value="verified" <?= $d['verification_status'] === 'verified' ? 'selected' : '' ?>>Verify</option>
                                        <option value="rejected" <?= $d['verification_status'] === 'rejected' ? 'selected' : '' ?>>Reject</option>
                                        <option value="pending" <?= $d['verification_status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-dark">Save</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Verification Sidebar -->
    <div class="col-lg-4 d-flex flex-column gap-4">
        <div class="cap-card p-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-shield-check text-success me-2"></i>Application Verification</h6>
            <form method="post" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify_application">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Update Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (['submitted', 'under_verification', 'verified', 'returned', 'rejected'] as $st): ?>
                            <option value="<?= e($st) ?>" <?= $app['status'] === $st ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Verification Remarks</label>
                    <textarea name="verification_remarks" class="form-control" rows="3"><?= e($app['verification_remarks']) ?></textarea>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" id="allowEdit" name="allow_edit" value="1" <?= !empty($app['allow_edit']) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="allowEdit">Allow this student to edit submitted application</label>
                </div>
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2-circle me-1"></i>Save Verification</button>
            </form>
        </div>

        <div class="cap-card p-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-credit-card me-2 text-primary"></i>Payment Records</h6>
            <?php if (empty($payments)): ?>
                <p class="small text-muted mb-0">No payment transactions recorded.</p>
            <?php else: ?>
                <?php foreach ($payments as $pay): ?>
                    <div class="border rounded p-2 mb-2 small">
                        <div class="d-flex justify-content-between">
                            <strong><?= e(format_currency($pay['amount'])) ?></strong>
                            <?= status_badge($pay['status']) ?>
                        </div>
                        <div class="text-muted">Ref: <code><?= e($pay['transaction_ref']) ?></code></div>
                        <div class="text-muted"><?= e($pay['payment_method']) ?> &bull; <?= e(format_datetime($pay['paid_at'] ?? $pay['created_at'])) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
