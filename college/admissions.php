<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_college();
$collegeId = (int)$auth['college_id'];
$collegeName = $auth['college']['name'];
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $allotmentId = (int)($_POST['allotment_id'] ?? 0);
    $action = clean_input($_POST['action'] ?? '');
    $remarks = clean_input($_POST['remarks'] ?? '');

    if ($allotmentId > 0 && in_array($action, ['confirm', 'reject'], true)) {
        try {
            $pdo->beginTransaction();

            // Strictly scope to THIS college & published allotment
            $stmt = $pdo->prepare("
                SELECT al.*, s.user_id, s.full_name, co.name AS course_name,
                       adm.id AS adm_id, adm.status AS adm_status
                FROM allotments al
                INNER JOIN students s ON s.id = al.student_id
                INNER JOIN courses co ON co.id = al.course_id
                LEFT JOIN admissions adm ON adm.allotment_id = al.id
                WHERE al.id = ? AND al.college_id = ? AND al.is_published = 1
                FOR UPDATE
            ");
            $stmt->execute([$allotmentId, $collegeId]);
            $al = $stmt->fetch();

            if (!$al) {
                $pdo->rollBack();
                set_flash('danger', 'Allotment record not found for your college.');
            } elseif ($al['adm_status'] === 'confirmed') {
                $pdo->rollBack();
                set_flash('warning', 'Admission is already confirmed for this candidate.');
            } elseif ($action === 'confirm') {
                $admNo = generate_admission_number($collegeId, (int)$al['student_id']);
                $pdo->prepare(
                    "INSERT INTO admissions (allotment_id, application_id, student_id, college_id, course_id, admission_number, status, remarks, confirmed_by, confirmed_at)
                     VALUES (?, ?, ?, ?, ?, ?, 'confirmed', ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE
                       admission_number = VALUES(admission_number),
                       status = 'confirmed',
                       remarks = VALUES(remarks),
                       confirmed_by = VALUES(confirmed_by),
                       confirmed_at = NOW()"
                )->execute([
                    $allotmentId, $al['application_id'], $al['student_id'], $collegeId,
                    $al['course_id'], $admNo, $remarks ?: 'Verified & admitted', $auth['id'],
                ]);

                $pdo->prepare("UPDATE allotments SET status = 'confirmed' WHERE id = ?")->execute([$allotmentId]);
                $pdo->prepare(
                    "UPDATE seat_matrix SET confirmed_cap_seats = confirmed_cap_seats + 1
                     WHERE college_id = ? AND course_id = ?"
                )->execute([$collegeId, $al['course_id']]);

                create_notification(
                    (int)$al['user_id'],
                    'student',
                    'Admission Confirmed!',
                    "Congratulations {$al['full_name']}! Your admission to {$al['course_name']} at {$collegeName} has been confirmed. Admission Number: {$admNo}.",
                    'success',
                    false,
                    $auth['id']
                );

                $pdo->commit();
                set_flash('success', "Admission confirmed for {$al['full_name']}. Admission No: {$admNo}");
            } else {
                // Reject / Decline admission and release the CAP seat safely
                $pdo->prepare(
                    "INSERT INTO admissions (allotment_id, application_id, student_id, college_id, course_id, status, remarks, confirmed_by, confirmed_at)
                     VALUES (?, ?, ?, ?, ?, 'rejected', ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE
                       status = 'rejected', remarks = VALUES(remarks), confirmed_by = VALUES(confirmed_by), confirmed_at = NOW()"
                )->execute([
                    $allotmentId, $al['application_id'], $al['student_id'], $collegeId,
                    $al['course_id'], $remarks ?: 'Did not report / ineligible documents', $auth['id'],
                ]);

                $pdo->prepare("UPDATE allotments SET status = 'declined' WHERE id = ?")->execute([$allotmentId]);
                $pdo->prepare(
                    "UPDATE seat_matrix
                     SET allotted_cap_seats = GREATEST(0, allotted_cap_seats - 1),
                         available_cap_seats = LEAST(cap_seats, available_cap_seats + 1)
                     WHERE college_id = ? AND course_id = ?"
                )->execute([$collegeId, $al['course_id']]);

                create_notification(
                    (int)$al['user_id'],
                    'student',
                    'Admission Status: Not Confirmed / Rejected',
                    "Your allotted seat for {$al['course_name']} at {$collegeName} was marked as rejected/declined." . ($remarks ? " Remarks: {$remarks}" : ''),
                    'danger',
                    false,
                    $auth['id']
                );

                $pdo->commit();
                set_flash('info', "Admission rejected for {$al['full_name']}. The CAP seat has been returned to the available pool.");
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[CAP College Admission Error] ' . $e->getMessage());
            set_flash('danger', 'Failed to update admission status.');
        }
    }
    redirect('college/admissions.php');
}

$statusFilter = clean_input($_GET['status'] ?? '');
$where = ['al.college_id = ?', 'al.is_published = 1'];
$params = [$collegeId];
if (in_array($statusFilter, ['pending', 'confirmed', 'rejected'], true)) {
    $where[] = "COALESCE(adm.status, 'pending') = ?";
    $params[] = $statusFilter;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT al.*, s.full_name, s.application_number, s.category, s.mobile,
           co.name AS course_name,
           adm.admission_number, adm.status AS admission_status, adm.remarks AS admission_remarks, adm.confirmed_at
    FROM allotments al
    INNER JOIN students s ON s.id = al.student_id
    INNER JOIN courses co ON co.id = al.course_id
    LEFT JOIN admissions adm ON adm.allotment_id = al.id
    {$whereSql}
    ORDER BY FIELD(COALESCE(adm.status,'pending'), 'pending', 'confirmed', 'rejected'), al.merit_position ASC
");
$stmt->execute($params);
$records = $stmt->fetchAll();

$pageTitle = 'Admission Confirmation';
$activeNav = 'admissions';
include __DIR__ . '/../includes/header.php';
?>

<div class="cap-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-patch-check-fill me-2 text-success"></i>Manage Candidate Admissions (<?= count($records) ?>)</span>
        <div class="btn-group btn-group-sm">
            <a href="?status=" class="btn <?= $statusFilter === '' ? 'btn-success' : 'btn-outline-success' ?>">All</a>
            <a href="?status=pending" class="btn <?= $statusFilter === 'pending' ? 'btn-success' : 'btn-outline-success' ?>">Pending</a>
            <a href="?status=confirmed" class="btn <?= $statusFilter === 'confirmed' ? 'btn-success' : 'btn-outline-success' ?>">Confirmed</a>
            <a href="?status=rejected" class="btn <?= $statusFilter === 'rejected' ? 'btn-success' : 'btn-outline-success' ?>">Rejected</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover">
            <thead>
                <tr><th>Candidate</th><th>Course &amp; Memo</th><th>Index / Rank</th><th>Status / Adm No.</th><th class="text-end" style="width:290px">Action</th></tr>
            </thead>
            <tbody>
                <?php if (empty($records)): ?>
                    <tr><td colspan="5" class="text-center py-4 text-muted">No published allotments require action.</td></tr>
                <?php else: ?>
                    <?php foreach ($records as $r): ?>
                        <?php $admStatus = $r['admission_status'] ?? 'pending'; ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($r['full_name']) ?></div>
                                <div class="small text-muted"><code><?= e($r['application_number']) ?></code> &bull; <?= e($r['category']) ?> &bull; <?= e($r['mobile']) ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold small"><?= e($r['course_name']) ?></div>
                                <div class="small text-muted">R<?= (int)$r['round_number'] ?> &bull; <code><?= e($r['memo_number']) ?></code></div>
                            </td>
                            <td>
                                <div class="fw-bold text-primary"><?= number_format((float)$r['index_mark'], 3) ?></div>
                                <div class="small text-muted">Rank #<?= (int)$r['merit_position'] ?></div>
                            </td>
                            <td>
                                <?= status_badge($admStatus) ?>
                                <?php if ($r['admission_number']): ?>
                                    <div class="small mt-1"><code><?= e($r['admission_number']) ?></code></div>
                                <?php endif; ?>
                                <?php if ($r['confirmed_at']): ?>
                                    <div class="small text-muted"><?= e(format_date($r['confirmed_at'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($admStatus === 'pending'): ?>
                                    <form method="post" class="d-flex flex-column gap-1">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="allotment_id" value="<?= (int)$r['id'] ?>">
                                        <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Optional remarks...">
                                        <div class="d-flex gap-1 justify-content-end">
                                            <button type="submit" name="action" value="confirm" class="btn btn-sm btn-success" data-confirm="Confirm admission for <?= e($r['full_name']) ?>? This locks the candidate from further upgrades.">
                                                <i class="bi bi-check-lg me-1"></i>Confirm
                                            </button>
                                            <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-danger" data-confirm="Reject admission and release this CAP seat back to the pool?">
                                                Reject
                                            </button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <span class="small text-muted"><?= e($r['admission_remarks'] ?: 'Finalized') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
