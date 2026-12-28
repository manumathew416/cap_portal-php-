<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_admin();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $userId = (int)($_POST['user_id'] ?? 0);
    $action = clean_input($_POST['action'] ?? '');
    if ($userId > 0 && $action === 'toggle_status') {
        $stmt = $pdo->prepare("SELECT status FROM users WHERE id = ? AND role = 'student'");
        $stmt->execute([$userId]);
        $st = $stmt->fetchColumn();
        if ($st) {
            $newSt = $st === 'active' ? 'suspended' : 'active';
            $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newSt, $userId]);
            set_flash('success', "Student account status updated to {$newSt}.");
        }
    }
    redirect('admin/students/index.php');
}

$search = clean_input($_GET['q'] ?? '');
$category = clean_input($_GET['category'] ?? '');
$board = clean_input($_GET['board'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(s.full_name LIKE ? OR s.application_number LIKE ? OR s.email LIKE ? OR s.mobile LIKE ?)';
    $like = "%{$search}%";
    array_push($params, $like, $like, $like, $like);
}
if ($category !== '') {
    $where[] = 's.category = ?';
    $params[] = $category;
}
if ($board !== '') {
    $where[] = 's.plus_two_board = ?';
    $params[] = $board;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$cnt = $pdo->prepare("SELECT COUNT(*) FROM students s {$whereSql}");
$cnt->execute($params);
$meta = paginate((int)$cnt->fetchColumn(), $page);

$stmt = $pdo->prepare("
    SELECT s.*, u.status AS user_status, u.last_login_at,
           a.id AS application_id, a.status AS app_status, a.payment_status, a.index_mark_snapshot
    FROM students s
    INNER JOIN users u ON u.id = s.user_id
    LEFT JOIN applications a ON a.student_id = s.id
    {$whereSql}
    ORDER BY s.created_at DESC
    LIMIT ? OFFSET ?
");
$i = 1;
foreach ($params as $p) $stmt->bindValue($i++, $p);
$stmt->bindValue($i++, $meta['per_page'], PDO::PARAM_INT);
$stmt->bindValue($i, $meta['offset'], PDO::PARAM_INT);
$stmt->execute();
$students = $stmt->fetchAll();

$pageTitle = 'Registered Students';
$activeNav = 'students';
include __DIR__ . '/../../includes/header.php';
?>

<div class="cap-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-people-fill me-2 text-primary"></i>Registered Students (<?= (int)$meta['total_items'] ?>)</span>
    </div>
    <div class="p-3 border-bottom bg-light">
        <form method="get" class="row g-2">
            <div class="col-md-4"><input type="text" name="q" class="form-control form-control-sm" placeholder="Search name, app no, email, mobile..." value="<?= e($search) ?>"></div>
            <div class="col-md-3">
                <select name="category" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <?php foreach (['General', 'OBC', 'SEBC', 'EWS', 'SC', 'ST'] as $c): ?>
                        <option value="<?= e($c) ?>" <?= $category === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="board" class="form-select form-select-sm">
                    <option value="">All Boards</option>
                    <?php foreach (['Kerala HSE', 'VHSE', 'CBSE', 'ICSE', 'Other'] as $b): ?>
                        <option value="<?= e($b) ?>" <?= $board === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-dark">Filter</button>
                <a href="<?= e(url('admin/students/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover">
            <thead>
                <tr>
                    <th>Application No.</th>
                    <th>Student</th>
                    <th>Board &amp; Category</th>
                    <th>Index Mark</th>
                    <th>App / Payment</th>
                    <th>Account</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">No registered students found.</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $st): ?>
                        <tr>
                            <td><code class="fw-bold"><?= e($st['application_number']) ?></code></td>
                            <td>
                                <div class="fw-semibold"><?= e($st['full_name']) ?></div>
                                <div class="small text-muted"><?= e($st['email']) ?> &bull; <?= e($st['mobile']) ?></div>
                            </td>
                            <td>
                                <div class="small fw-semibold"><?= e($st['plus_two_board']) ?></div>
                                <div class="small text-muted"><?= e($st['category']) ?> &bull; <?= e($st['gender']) ?></div>
                            </td>
                            <td><?= $st['index_mark_snapshot'] !== null ? number_format((float)$st['index_mark_snapshot'], 3) : '—' ?></td>
                            <td>
                                <?= status_badge($st['app_status'] ?? 'draft') ?>
                                <?= status_badge($st['payment_status'] ?? 'pending') ?>
                            </td>
                            <td><?= status_badge($st['user_status']) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if ($st['application_id']): ?>
                                    <a href="<?= e(url('admin/applications/view.php?id=' . (int)$st['application_id'])) ?>" class="btn btn-sm btn-outline-primary">Application</a>
                                <?php endif; ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="user_id" value="<?= (int)$st['user_id'] ?>">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Suspend / Activate"><i class="bi bi-power"></i></button>
                                </form>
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
