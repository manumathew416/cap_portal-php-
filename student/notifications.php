<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_student();
$pdo = getDB();

$notifications = get_user_notifications((int)$auth['id'], 'student', 40);
$pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$auth['id']]);

$pageTitle = 'My Notifications';
$activeNav = 'notifications';
include __DIR__ . '/../includes/header.php';
?>

<div class="cap-card p-4">
    <h5 class="fw-bold mb-3"><i class="bi bi-bell-fill text-primary me-2"></i>Admission &amp; Personal Notifications</h5>
    <?php if (empty($notifications)): ?>
        <div class="empty-state"><i class="bi bi-bell-slash"></i><p>No notifications yet.</p></div>
    <?php else: ?>
        <div class="d-flex flex-column gap-3">
            <?php foreach ($notifications as $n): ?>
                <div class="border rounded p-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <h6 class="fw-bold mb-0"><?= e($n['title']) ?></h6>
                        <span class="small text-muted"><?= e(format_datetime($n['created_at'])) ?></span>
                    </div>
                    <p class="small text-muted mb-0"><?= nl2br(e($n['message'])) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
