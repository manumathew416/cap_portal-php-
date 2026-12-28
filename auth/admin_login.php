<?php
require_once __DIR__ . '/../includes/auth_check.php';

if (is_logged_in()) {
    redirect(role_dashboard_url(current_user()['role']));
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $username = clean_input($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter administrator username/email and password.';
    } else {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT * FROM users
             WHERE role = 'admin' AND (username = ? OR email = ?)
             LIMIT 1"
        );
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid administrator credentials.';
        } elseif ($user['status'] !== 'active') {
            $error = 'Administrator account is disabled.';
        } else {
            login_user($user, null, 'University Administrator');
            set_flash('success', 'Signed in to the Administrator Console.');
            redirect('admin/dashboard.php');
        }
    }
}

$pageTitle = 'Administrator Login';
$layoutMode = 'auth';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-9 col-xl-8">
        <div class="auth-card row g-0">
            <div class="col-md-5 auth-banner auth-banner-admin p-4 p-lg-5 d-flex flex-column justify-content-between">
                <div>
                    <span class="badge bg-warning text-dark mb-3">Restricted Access</span>
                    <h4 class="fw-bold mb-2">Administrator Login</h4>
                    <p class="small text-white-50 mb-0">
                        University-level console for managing colleges, courses, 50% CAP seat matrices, application verification, merit allotment, and reports.
                    </p>
                </div>
                <div class="pt-4 border-top border-light border-opacity-10 small text-white-50">
                    Authorized MG University CAP personnel only. All actions are logged.
                </div>
            </div>
            <div class="col-md-7 p-4 p-lg-5">
                <h5 class="fw-bold mb-3">Admin Sign In</h5>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger small"><i class="bi bi-shield-exclamation me-2"></i><?= e($error) ?></div>
                <?php endif; ?>
                <form method="post" class="needs-validation" novalidate data-loading>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Username or Email</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                            <input type="text" name="username" class="form-control" required autofocus value="<?= e($username) ?>" placeholder="e.g. admin">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                            <input type="password" name="password" class="form-control" required placeholder="Enter admin password">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Access Admin Console
                    </button>
                </form>
                <div class="mt-4 pt-3 border-top d-flex justify-content-between small">
                    <a href="<?= e(url('auth/student_login.php')) ?>" class="text-decoration-none text-primary">Student Login</a>
                    <a href="<?= e(url('auth/college_login.php')) ?>" class="text-decoration-none text-success">College Login</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
