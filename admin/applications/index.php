<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_admin();
$pdo = getDB();

$search = clean_input($_GET['q'] ?? '');
$statusFilter = clean_input($_GET['status'] ?? '');
$paymentFilter = clean_input($_GET['payment'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(a.application_number LIKE ? OR s.full_name LIKE ? OR s.email LIKE ?)';
    $like = "%{$search}%";
    array_push($params, $like, $like, $like);
}
if (in_array($statusFilter, ['draft', 'submitted', 'under_verification', 'verified', 'returned', 'rejected'], true)) {
    $where[] = 'a.status = ?';
    $params[] = $statusFilter;
}
if (in_array($paymentFilter, ['pending', 'paid', 'failed'], true)) {
    $where[] = 'a.payment_status = ?';
    $params[] = $paymentFilter;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$cnt = $pdo->prepare("SELECT COUNT(*) FROM applications a INNER JOIN students s ON s.id = a.student_id {$whereSql}");
$cnt->execute($params);
$meta = paginate((int)$cnt->fetchColumn(), $page);

$stmt = $pdo->prepare("
    SELECT a.*, s.full_name, s.category, s.plus_two_board,
           ad.core_percentage, ad.grace_marks_claimed, ad.grace_marks_approved, ad.grace_verified, ad.index_mark,
           (SELECT COUNT(*) FROM application_preferences ap WHERE ap.application_id = a.id) AS pref_count,
           (SELECT COUNT(*) FROM student_documents sd WHERE sd.student_id = s.id) AS doc_count
    FROM applications a
    INNER JOIN students s ON s.id = a.student_id
    LEFT JOIN student_academic_details ad ON ad.student_id = s.id
    {$whereSql}
    ORDER BY a.is_submitted DESC, a.submitted_at DESC, a.updated_at DESC
    LIMIT ? OFFSET ?
");
$i = 1;
foreach ($params as $p) $stmt->bindValue($i++, $p);
$stmt->bindValue($i++, $meta['per_page'], PDO::PARAM_INT);
$stmt->bindValue($i, $meta['offset'], PDO::PARAM_INT);
$stmt->execute();
$applications = $stmt->fetchAll();

$pageTitle = 'Student Applications';
$activeNav = 'applications';
include __DIR__ . '/../../includes/header.php';
?>

<div class="cap-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-file-earmark-text-fill me-2 text-primary"></i>Applications Verification Queue (<?= (int)$meta['total_items'] ?>)</span>
    </div>
    <div class="p-3 border-bottom bg-light">
        <form method="get" class="row g-2">
            <div class="col-md-4"><input type="text" name="q" class="form-control form-control-sm" placeholder="Search app no., name, email..." value="<?= e($search) ?>"></div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <?php foreach (['draft', 'submitted', 'under_verification', 'verified', 'returned', 'rejected'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="payment" class="form-select form-select-sm">
                    <option value="">All Payment Status</option>
                    <option value="paid" <?= $paymentFilter === 'paid' ? 'selected' : '' ?>>Paid</option>
                    <option value="pending" <?= $paymentFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="failed" <?= $paymentFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-dark">Filter</button>
                <a href="<?= e(url('admin/applications/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover">
            <thead>
                <tr>
                    <th>Application No.</th>
                    <th>Candidate</th>
                    <th>Index Mark</th>
                    <th>Prefs / Docs</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Submitted</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($applications)): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">No applications found.</td></tr>
                <?php else: ?>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td><code class="fw-bold"><?= e($app['application_number']) ?></code></td>
                            <td>
                                <div class="fw-semibold"><?= e($app['full_name']) ?></div>
                                <div class="small text-muted"><?= e($app['category']) ?> &bull; <?= e($app['plus_two_board']) ?></div>
                            </td>
                            <td>
                                <?php if ($app['index_mark'] !== null): ?>
                                    <div class="fw-bold text-primary"><?= number_format((float)$app['index_mark'], 3) ?></div>
                                    <div class="small text-muted">Core: <?= number_format((float)$app['core_percentage'], 2) ?>%</div>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td class="small">
                                <?= (int)$app['pref_count'] ?> prefs &bull; <?= (int)$app['doc_count'] ?> docs
                            </td>
                            <td><?= status_badge($app['payment_status']) ?></td>
                            <td><?= status_badge($app['status']) ?></td>
                            <td class="small text-muted"><?= e(format_date($app['submitted_at'])) ?></td>
                            <td class="text-end">
                                <a href="<?= e(url('admin/applications/view.php?id=' . (int)$app['id'])) ?>" class="btn btn-sm btn-primary">Review</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($meta['total_pages'] > 1): ?>
        <div class="p-3 border-top"><?= render_pagination($meta) ?></div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
