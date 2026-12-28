<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_admin();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = clean_input($_POST['action'] ?? '');
    $collegeId = (int)($_POST['college_id'] ?? 0);

    if ($collegeId > 0) {
        if ($action === 'toggle_status') {
            $stmt = $pdo->prepare('SELECT status, user_id, name FROM colleges WHERE id = ?');
            $stmt->execute([$collegeId]);
            $cl = $stmt->fetch();
            if ($cl) {
                $newStatus = $cl['status'] === 'active' ? 'inactive' : 'active';
                $pdo->prepare('UPDATE colleges SET status = ? WHERE id = ?')->execute([$newStatus, $collegeId]);
                $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $cl['user_id']]);
                set_flash('success', "{$cl['name']} marked as {$newStatus}.");
            }
        } elseif ($action === 'reset_password') {
            $stmt = $pdo->prepare('SELECT college_code, user_id, name FROM colleges WHERE id = ?');
            $stmt->execute([$collegeId]);
            $cl = $stmt->fetch();
            if ($cl) {
                $newPw = generate_random_password(10);
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($newPw, PASSWORD_DEFAULT), $cl['user_id']]);
                $_SESSION['generated_college_cred'] = [
                    'code' => $cl['college_code'],
                    'name' => $cl['name'],
                    'password' => $newPw,
                ];
                set_flash('success', "Password reset for {$cl['name']}. Please note the generated credentials below.");
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('SELECT user_id, name FROM colleges WHERE id = ?');
            $stmt->execute([$collegeId]);
            $cl = $stmt->fetch();
            if ($cl) {
                $chkAllot = $pdo->prepare("SELECT COUNT(*) FROM allotments WHERE college_id = ? AND status NOT IN ('cancelled','declined')");
                $chkAllot->execute([$collegeId]);
                if ((int)$chkAllot->fetchColumn() > 0) {
                    set_flash('danger', "Cannot delete {$cl['name']} because active allotments exist. Deactivate it instead.");
                } else {
                    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$cl['user_id']]);
                    set_flash('success', "{$cl['name']} deleted successfully.");
                }
            }
        }
    }
    redirect('admin/colleges/index.php');
}

$generatedCred = $_SESSION['generated_college_cred'] ?? null;
unset($_SESSION['generated_college_cred']);

$search = clean_input($_GET['q'] ?? '');
$district = clean_input($_GET['district'] ?? '');
$statusFilter = clean_input($_GET['status'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(c.name LIKE ? OR c.college_code LIKE ? OR c.email LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
if ($district !== '') {
    $where[] = 'c.district = ?';
    $params[] = $district;
}
if (in_array($statusFilter, ['active', 'inactive'], true)) {
    $where[] = 'c.status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM colleges c {$whereSql}");
$cntStmt->execute($params);
$meta = paginate((int)$cntStmt->fetchColumn(), $page);

$sql = "
    SELECT c.*,
           COUNT(DISTINCT cc.course_id) AS course_count,
           COALESCE(SUM(sm.total_seats), 0) AS total_seats,
           COALESCE(SUM(sm.cap_seats), 0) AS cap_seats,
           COALESCE(SUM(sm.available_cap_seats), 0) AS available_seats
    FROM colleges c
    LEFT JOIN college_courses cc ON cc.college_id = c.id AND cc.status = 'active'
    LEFT JOIN seat_matrix sm ON sm.college_id = c.id
    {$whereSql}
    GROUP BY c.id
    ORDER BY c.name ASC
    LIMIT ? OFFSET ?
";
$stmt = $pdo->prepare($sql);
$idx = 1;
foreach ($params as $p) {
    $stmt->bindValue($idx++, $p);
}
$stmt->bindValue($idx++, $meta['per_page'], PDO::PARAM_INT);
$stmt->bindValue($idx, $meta['offset'], PDO::PARAM_INT);
$stmt->execute();
$colleges = $stmt->fetchAll();

$pageTitle = 'College Management';
$activeNav = 'colleges';
include __DIR__ . '/../../includes/header.php';
?>

<?php if ($generatedCred): ?>
    <div class="alert alert-warning border-warning shadow-sm">
        <h6 class="fw-bold mb-1"><i class="bi bi-key-fill me-2"></i>Generated College Login Credentials (Copy Now)</h6>
        <div class="small">
            <strong>College:</strong> <?= e($generatedCred['name']) ?> &bull;
            <strong>College ID:</strong> <code><?= e($generatedCred['code']) ?></code> &bull;
            <strong>Password:</strong> <code><?= e($generatedCred['password']) ?></code>
        </div>
        <div class="text-muted mt-1" style="font-size:0.75rem">For security, this plain-text password will not be shown again.</div>
    </div>
<?php endif; ?>

<div class="cap-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-buildings-fill me-2 text-primary"></i>Affiliated Colleges (<?= (int)$meta['total_items'] ?>)</span>
        <a href="<?= e(url('admin/colleges/form.php')) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Add New College
        </a>
    </div>
    <div class="p-3 border-bottom bg-light">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-4">
                <input type="text" name="q" class="form-control form-control-sm" placeholder="Search name, code, or email..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="district" class="form-select form-select-sm">
                    <option value="">All Districts</option>
                    <?php foreach (get_kerala_districts() as $d): ?>
                        <option value="<?= e($d) ?>" <?= $district === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-dark">Filter</button>
                <a href="<?= e(url('admin/colleges/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover">
            <thead>
                <tr>
                    <th>College ID</th>
                    <th>College Name</th>
                    <th>Type &amp; District</th>
                    <th>Courses</th>
                    <th>CAP Seats (Avail / Total)</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($colleges)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">No colleges matched your filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($colleges as $cl): ?>
                        <tr>
                            <td><code class="fw-bold"><?= e($cl['college_code']) ?></code></td>
                            <td>
                                <div class="fw-semibold"><?= e($cl['name']) ?></div>
                                <div class="small text-muted"><?= e($cl['email']) ?> &bull; <?= e($cl['phone']) ?></div>
                            </td>
                            <td>
                                <div class="small fw-semibold"><?= e($cl['college_type']) ?></div>
                                <div class="small text-muted"><?= e($cl['district']) ?></div>
                            </td>
                            <td><?= (int)$cl['course_count'] ?></td>
                            <td><strong><?= (int)$cl['available_seats'] ?></strong> / <?= (int)$cl['cap_seats'] ?> <span class="small text-muted">(of <?= (int)$cl['total_seats'] ?>)</span></td>
                            <td><?= status_badge($cl['status']) ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('admin/colleges/form.php?id=' . (int)$cl['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit & Courses"><i class="bi bi-pencil"></i></a>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="college_id" value="<?= (int)$cl['id'] ?>">
                                    <input type="hidden" name="action" value="reset_password">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Reset Password" data-confirm="Generate a new login password for this college?"><i class="bi bi-key"></i></button>
                                </form>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="college_id" value="<?= (int)$cl['id'] ?>">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Toggle Status"><i class="bi bi-power"></i></button>
                                </form>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="college_id" value="<?= (int)$cl['id'] ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" data-confirm="Delete this college permanently?"><i class="bi bi-trash"></i></button>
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
