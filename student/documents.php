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
$isLocked = !empty($app['is_submitted']) && empty($app['allow_edit']) && empty($settings['allow_edit_after_submission']);

$docTypes = [
    'plus_two_certificate'  => 'Plus Two (+2) Certificate *',
    'mark_sheet'            => 'Plus Two Mark Sheet *',
    'sslc_certificate'      => 'SSLC / 10th Certificate *',
    'community_certificate' => 'Community / Caste Certificate',
    'income_certificate'    => 'Income / EWS Certificate',
    'grace_certificate'     => 'Grace Mark Certificate (NCC/NSS/Sports)',
    'photo'                 => 'Passport Size Photograph',
    'other'                 => 'Other Supporting Document',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if ($isLocked) {
        set_flash('warning', 'Documents cannot be changed after final application submission.');
        redirect('student/documents.php');
    }

    $action = clean_input($_POST['action'] ?? 'upload');
    if ($action === 'upload') {
        $docType = clean_input($_POST['document_type'] ?? '');
        $docLabel = clean_input($_POST['document_label'] ?? '');
        if (!array_key_exists($docType, $docTypes)) {
            set_flash('danger', 'Please select a valid document type.');
        } else {
            $res = handle_document_upload($_FILES['document_file'] ?? [], $studentId, $docType);
            if ($res['success']) {
                $d = $res['data'];
                $pdo->prepare(
                    "INSERT INTO student_documents (student_id, document_type, document_label, original_filename, stored_filename, file_path, mime_type, file_size)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $studentId, $docType, $docLabel ?: null,
                    $d['original_filename'], $d['stored_filename'], $d['file_path'],
                    $d['mime_type'], $d['file_size'],
                ]);
                set_flash('success', document_type_label($docType) . ' uploaded successfully.');
            } else {
                set_flash('danger', $res['message']);
            }
        }
    } elseif ($action === 'delete') {
        $docId = (int)($_POST['doc_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT file_path FROM student_documents WHERE id = ? AND student_id = ?');
        $stmt->execute([$docId, $studentId]);
        $filePath = $stmt->fetchColumn();
        if ($filePath) {
            $abs = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $filePath);
            if (is_file($abs)) {
                @unlink($abs);
            }
            $pdo->prepare('DELETE FROM student_documents WHERE id = ? AND student_id = ?')->execute([$docId, $studentId]);
            set_flash('info', 'Document removed.');
        }
    }
    redirect('student/documents.php');
}

$docsStmt = $pdo->prepare('SELECT * FROM student_documents WHERE student_id = ? ORDER BY created_at DESC');
$docsStmt->execute([$studentId]);
$docs = $docsStmt->fetchAll();

$uploadedTypes = array_unique(array_column($docs, 'document_type'));
$requiredTypes = ['plus_two_certificate', 'mark_sheet', 'sslc_certificate'];
$missingRequired = array_diff($requiredTypes, $uploadedTypes);

$pageTitle = 'Document Upload';
$activeNav = 'documents';
include __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <?php if (!$isLocked): ?>
    <div class="col-lg-5">
        <div class="cap-card p-4">
            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3"><i class="bi bi-cloud-arrow-up-fill me-2"></i>Step 4: Upload Certificates</h6>
            <form method="post" enctype="multipart/form-data" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Document Type *</label>
                    <select name="document_type" class="form-select" required>
                        <option value="">-- Choose Document Type --</option>
                        <?php foreach ($docTypes as $key => $label): ?>
                            <option value="<?= e($key) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Description / Label (optional)</label>
                    <input type="text" name="document_label" class="form-control" placeholder="e.g. NCC C-Certificate">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Select File (PDF, JPG, JPEG, PNG &bull; max 2 MB) *</label>
                    <input type="file" name="document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
                </div>
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-upload me-2"></i>Upload Document</button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="<?= $isLocked ? 'col-12' : 'col-lg-7' ?>">
        <div class="cap-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-folder-check me-2 text-primary"></i>Uploaded Documents (<?= count($docs) ?>)</span>
                <?php if (empty($missingRequired)): ?>
                    <span class="badge bg-success-subtle text-success">Mandatory Docs Ready</span>
                <?php else: ?>
                    <span class="badge bg-warning text-dark"><?= count($missingRequired) ?> Mandatory Missing</span>
                <?php endif; ?>
            </div>
            <?php if (!empty($missingRequired)): ?>
                <div class="p-3 bg-warning-subtle border-bottom small">
                    <strong>Required before submission:</strong>
                    <?= e(implode(', ', array_map('document_type_label', $missingRequired))) ?>
                </div>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table table-cap table-hover">
                    <thead><tr><th>Document</th><th>File &amp; Size</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php if (empty($docs)): ?>
                            <tr><td colspan="4" class="text-center py-4 text-muted">No documents uploaded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($docs as $d): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e(document_type_label($d['document_type'])) ?></div>
                                        <?php if ($d['document_label']): ?><div class="small text-muted"><?= e($d['document_label']) ?></div><?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <div><?= e($d['original_filename']) ?></div>
                                        <div class="text-muted"><?= e(format_bytes((int)$d['file_size'])) ?></div>
                                    </td>
                                    <td><?= status_badge($d['verification_status']) ?></td>
                                    <td class="text-end text-nowrap">
                                        <a href="<?= e(url($d['file_path'])) ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i></a>
                                        <?php if (!$isLocked): ?>
                                            <form method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Delete this uploaded document?"><i class="bi bi-trash"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top d-flex justify-content-between">
                <a href="<?= e(url('student/preferences.php')) ?>" class="btn btn-sm btn-outline-secondary">&larr; Back</a>
                <a href="<?= e(url('student/payment.php')) ?>" class="btn btn-sm btn-primary">Next: Fee Payment &rarr;</a>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
