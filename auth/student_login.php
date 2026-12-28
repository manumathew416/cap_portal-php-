<?php
require_once __DIR__ . '/../includes/auth_check.php';

if (is_logged_in()) {
    redirect(role_dashboard_url(current_user()['role']));
}

$error = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $identifier = clean_input($_POST['identifier'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $error = 'Please enter your Application Number / Email and password.';
    } else {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT u.*, s.id AS student_id, s.full_name, s.application_number
             FROM users u
             INNER JOIN students s ON s.user_id = u.id
             WHERE u.role = 'student'
               AND (u.email = ? OR u.username = ? OR s.application_number = ?)
             LIMIT 1"
        );
        $stmt->execute([$identifier, $identifier, $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid Application Number / Email or password.';
        } elseif ($user['status'] !== 'active') {
            $error = 'Your account has been deactivated. Please contact the CAP helpdesk.';
        } else {
            login_user($user, (int)$user['student_id'], $user['full_name']);
            set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
            redirect('student/dashboard.php');
        }
    }
}

$pageTitle = 'Student Login';
$layoutMode = 'auth';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-9 col-xl-8">
        <div class="auth-card row g-0">
            <div class="col-md-5 auth-banner p-4 p-lg-5 d-flex flex-column justify-content-between">
                <div>
                    <span class="badge bg-warning text-dark mb-3">Candidate Portal</span>
                    <h4 class="fw-bold mb-2">Student Login</h4>
                    <p class="small text-white-50 mb-0">
                        Sign in using your registered Application Number or Email Address to continue your UG CAP application and check allotment results.
                    </p>
                </div>
                <div class="pt-4 border-top border-light border-opacity-10 small">
                    <div class="text-white-50 mb-1">New applicant?</div>
                    <a href="<?= e(url('auth/student_register.php')) ?>" class="text-warning fw-semibold text-decoration-none">
                        Create Student Account <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
            <div class="col-md-7 p-4 p-lg-5">
                <h5 class="fw-bold mb-3">Sign in to your account</h5>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger small"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($error) ?></div>
                <?php endif; ?>
                <form method="post" class="needs-validation" novalidate data-loading>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Application Number or Email</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                            <input type="text" name="identifier" class="form-control" required autofocus value="<?= e($identifier) ?>" placeholder="e.g. MGU26CAP00001 or email">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" name="password" class="form-control" required placeholder="Enter your password">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
                    </button>
                </form>
                <div class="mt-4 pt-3 border-top d-flex justify-content-between small">
                    <a href="<?= e(url('auth/college_login.php')) ?>" class="text-decoration-none text-success">College Login</a>
                    <a href="<?= e(url('auth/admin_login.php')) ?>" class="text-decoration-none text-dark">Admin Login</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
