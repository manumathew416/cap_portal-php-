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
        $error = 'Please enter your College ID / Email and password.';
    } else {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT u.*, c.id AS college_id, c.name AS college_name, c.college_code, c.status AS college_status
             FROM users u
             INNER JOIN colleges c ON c.user_id = u.id
             WHERE u.role = 'college'
               AND (u.username = ? OR u.email = ? OR c.college_code = ?)
             LIMIT 1"
        );
        $stmt->execute([$identifier, $identifier, $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid College ID or password.';
        } elseif ($user['status'] !== 'active' || $user['college_status'] !== 'active') {
            $error = 'This college account is inactive. Please contact MG University CAP Admin.';
        } else {
            login_user($user, (int)$user['college_id'], $user['college_name']);
            set_flash('success', 'Welcome, ' . $user['college_name'] . '.');
            redirect('college/dashboard.php');
        }
    }
}

$pageTitle = 'College Login';
$layoutMode = 'auth';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-9 col-xl-8">
        <div class="auth-card row g-0">
            <div class="col-md-5 auth-banner auth-banner-college p-4 p-lg-5 d-flex flex-column justify-content-between">
                <div>
                    <span class="badge bg-light text-success mb-3">Affiliated Institutions</span>
                    <h4 class="fw-bold mb-2">College Portal Login</h4>
                    <p class="small text-white-50 mb-0">
                        Manage assigned UG courses, inspect 50% CAP seat availability, verify allotted candidate documents, and confirm admissions.
                    </p>
                </div>
                <div class="pt-4 border-top border-light border-opacity-10 small text-white-50">
                    College accounts are created and managed exclusively by the MG University CAP Administrator.
                </div>
            </div>
            <div class="col-md-7 p-4 p-lg-5">
                <h5 class="fw-bold mb-3">Institution Sign In</h5>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger small"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($error) ?></div>
                <?php endif; ?>
                <form method="post" class="needs-validation" novalidate data-loading>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">College ID / Official Email</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-building"></i></span>
                            <input type="text" name="identifier" class="form-control" required autofocus value="<?= e($identifier) ?>" placeholder="e.g. MGUCLG101">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-key"></i></span>
                            <input type="password" name="password" class="form-control" required placeholder="Enter college password">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-success w-100 py-2 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In to College Portal
                    </button>
                </form>
                <div class="mt-4 pt-3 border-top d-flex justify-content-between small">
                    <a href="<?= e(url('auth/student_login.php')) ?>" class="text-decoration-none text-primary">Student Login</a>
                    <a href="<?= e(url('auth/admin_login.php')) ?>" class="text-decoration-none text-dark">Admin Login</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
