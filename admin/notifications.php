<?php
require_once __DIR__ . '/../includes/auth_check.php';
$admin = require_admin();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = clean_input($_POST['action'] ?? 'create');
    if ($action === 'create') {
        $title = clean_input($_POST['title'] ?? '');
        $message = clean_input($_POST['message'] ?? '');
        $targetRole = clean_input($_POST['target_role'] ?? 'all');
        $category = clean_input($_POST['category'] ?? 'announcement');
        $isPublic = isset($_POST['is_public']);

        if ($title === '' || $message === '') {
            set_flash('danger', 'Notification title and message are required.');
        } else {
            create_notification(null, $targetRole, $title, $message, $category, $isPublic, $admin['id']);
            set_flash('success', 'Notification published successfully.');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM notifications WHERE id = ?')->execute([$id]);
        set_flash('info', 'Notification deleted.');
    }
    redirect('admin/notifications.php');
}

$notifications = $pdo->query("
    SELECT n.*, u.username AS creator_name
    FROM notifications n
    LEFT JOIN users u ON u.id = n.created_by
    ORDER BY n.created_at DESC
    LIMIT 60
")->fetchAll();

$pageTitle = 'Manage Notifications';
$activeNav = 'notifications';
include __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="cap-card">
            <div class="card-header"><i class="bi bi-megaphone-fill me-2 text-warning"></i>Publish New Announcement</div>
            <form method="post" class="p-4" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Title *</label>
                    <input type="text" name="title" class="form-control" required maxlength="180">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Message *</label>
                    <textarea name="message" class="form-control" rows="4" required></textarea>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Target Audience</label>
                        <select name="target_role" class="form-select">
                            <option value="all">All Users</option>
                            <option value="student">Students Only</option>
                            <option value="college">Colleges Only</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Category</label>
                        <select name="category" class="form-select">
                            <option value="announcement">Announcement</option>
                            <option value="info">Information</option>
                            <option value="warning">Important / Deadline</option>
                            <option value="success">Result / Update</option>
                        </select>
                    </div>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="isPublic" name="is_public" value="1" checked>
                    <label class="form-check-label small" for="isPublic">Also display on public landing page</label>
                </div>
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-send-fill me-2"></i>Publish Notification</button>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="cap-card">
            <div class="card-header"><i class="bi bi-bell-fill me-2 text-primary"></i>Notification History (<?= count($notifications) ?>)</div>
            <div class="table-responsive">
                <table class="table table-cap table-hover">
                    <thead>
                        <tr>
                            <th>Title &amp; Message</th>
                            <th>Target</th>
                            <th>Date</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($notifications)): ?>
                            <tr><td colspan="4" class="text-center py-4 text-muted">No notifications found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($notifications as $n): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($n['title']) ?>
                                            <?php if ($n['is_public']): ?><span class="badge bg-info-subtle text-info ms-1">Public</span><?php endif; ?>
                                        </div>
                                        <div class="small text-muted text-truncate" style="max-width:340px"><?= e($n['message']) ?></div>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?= e(ucfirst($n['target_role'])) ?></span></td>
                                    <td class="small text-muted text-nowrap"><?= e(format_date($n['created_at'])) ?></td>
                                    <td class="text-end">
                                        <form method="post" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Delete this notification?"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
