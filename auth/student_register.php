<?php
require_once __DIR__ . '/../includes/auth_check.php';

if (is_logged_in()) {
    redirect(role_dashboard_url(current_user()['role']));
}

$settings = get_settings();
$regOpen = is_registration_open($settings);
$errors = [];
$old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (!$regOpen) {
        $errors[] = 'Student registration is currently closed by the administrator.';
    }

    $fields = [
        'full_name', 'dob', 'gender', 'email', 'mobile', 'address', 'district', 'pincode',
        'religion', 'category', 'caste_community', 'reservation_details',
        'plus_two_board', 'plus_two_register_number', 'plus_two_passing_year',
        'guardian_name', 'guardian_mobile', 'plus_two_stream', 'school_name',
    ];
    foreach ($fields as $f) {
        $old[$f] = clean_input($_POST[$f] ?? '');
    }
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if ($old['full_name'] === '' || strlen($old['full_name']) < 3) {
        $errors[] = 'Full name must be at least 3 characters.';
    }
    if ($old['dob'] === '' || !strtotime($old['dob'])) {
        $errors[] = 'Please enter a valid date of birth.';
    }
    if (!in_array($old['gender'], ['Male', 'Female', 'Transgender', 'Other'], true)) {
        $errors[] = 'Please select a valid gender.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (!preg_match('/^[6-9]\d{9}$/', $old['mobile'])) {
        $errors[] = 'Please enter a valid 10-digit Indian mobile number.';
    }
    if ($old['address'] === '') {
        $errors[] = 'Permanent address is required.';
    }
    if ($old['religion'] === '') {
        $errors[] = 'Religion is required.';
    }
    if (!in_array($old['category'], ['General', 'OBC', 'SEBC', 'EWS', 'SC', 'ST'], true)) {
        $errors[] = 'Please select a valid category/community.';
    }
    if (!in_array($old['plus_two_board'], ['Kerala HSE', 'VHSE', 'CBSE', 'ICSE', 'Other'], true)) {
        $errors[] = 'Please select a valid Plus Two board.';
    }
    if ($old['plus_two_register_number'] === '') {
        $errors[] = 'Plus Two register number is required.';
    }
    $year = (int)$old['plus_two_passing_year'];
    if ($year < 2000 || $year > (int)date('Y') + 1) {
        $errors[] = 'Please enter a valid year of passing.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $pdo = getDB();
        // Check duplicate email
        $chk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $chk->execute([$old['email']]);
        if ((int)$chk->fetchColumn() > 0) {
            $errors[] = 'An account with this email address is already registered.';
        }
    }

    if (empty($errors)) {
        $pdo = getDB();
        try {
            $pdo->beginTransaction();

            $appNo = generate_application_number($pdo);
            $pwHash = password_hash($password, PASSWORD_DEFAULT);

            $stmtUser = $pdo->prepare(
                "INSERT INTO users (username, email, password_hash, role, status)
                 VALUES (?, ?, ?, 'student', 'active')"
            );
            $stmtUser->execute([$appNo, $old['email'], $pwHash]);
            $userId = (int)$pdo->lastInsertId();

            $stmtStudent = $pdo->prepare(
                "INSERT INTO students (
                    user_id, application_number, full_name, dob, gender, email, mobile,
                    address, district, pincode, guardian_name, guardian_mobile,
                    religion, category, caste_community, reservation_details,
                    plus_two_board, plus_two_register_number, plus_two_passing_year,
                    plus_two_stream, school_name
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmtStudent->execute([
                $userId, $appNo, $old['full_name'], $old['dob'], $old['gender'], $old['email'], $old['mobile'],
                $old['address'], $old['district'] ?: null, $old['pincode'] ?: null,
                $old['guardian_name'] ?: null, $old['guardian_mobile'] ?: null,
                $old['religion'], $old['category'], $old['caste_community'] ?: null,
                $old['reservation_details'] ?: null, $old['plus_two_board'],
                $old['plus_two_register_number'], $year,
                $old['plus_two_stream'] ?: null, $old['school_name'] ?: null,
            ]);
            $studentId = (int)$pdo->lastInsertId();

            // Create initial draft application record
            $stmtApp = $pdo->prepare(
                "INSERT INTO applications (student_id, application_number, status, is_submitted, payment_status)
                 VALUES (?, ?, 'draft', 0, 'pending')"
            );
            $stmtApp->execute([$studentId, $appNo]);

            // Registration notification
            create_notification(
                $userId,
                'student',
                'Registration Successful',
                "Welcome {$old['full_name']}! Your CAP registration is complete. Your unique Application Number is {$appNo}. Please log in to complete academic marks, preferences, documents, fee payment, and final submission.",
                'success',
                false,
                null
            );

            $pdo->commit();

            // Auto-login newly registered student
            login_user(
                ['id' => $userId, 'username' => $appNo, 'email' => $old['email'], 'role' => 'student'],
                $studentId,
                $old['full_name']
            );
            set_flash('success', "Registration successful! Your unique Application Number is {$appNo}. Please note it for future login.");
            redirect('student/dashboard.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[CAP Student Registration Error] ' . $e->getMessage());
            $errors[] = 'Registration failed due to a system error. Please try again.';
        }
    }
}

$pageTitle = 'Student Registration';
$layoutMode = 'auth';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-xl-10">
        <div class="auth-card">
            <div class="p-4 auth-banner d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h4 class="fw-bold mb-1"><i class="bi bi-person-plus-fill me-2 text-warning"></i>New Student Registration</h4>
                    <p class="small text-white-50 mb-0">MG University CAP UG Admissions &bull; AY <?= e($settings['academic_year']) ?></p>
                </div>
                <a href="<?= e(url('auth/student_login.php')) ?>" class="btn btn-outline-light btn-sm">Already registered? Login</a>
            </div>
            <div class="p-4 p-lg-5">
                <?php if (!$regOpen): ?>
                    <div class="alert alert-danger">
                        <i class="bi bi-lock-fill me-2"></i>Online student registration is currently closed. Please check the portal schedule or contact the administrator.
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 ps-3 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" class="needs-validation" novalidate data-loading>
                    <?= csrf_field() ?>

                    <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">1. Personal &amp; Contact Information</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Full Name (as in SSLC/+2) *</label>
                            <input type="text" name="full_name" class="form-control" required value="<?= e($old['full_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Date of Birth *</label>
                            <input type="date" name="dob" class="form-control" required value="<?= e($old['dob'] ?? '') ?>" max="<?= date('Y-m-d', strtotime('-14 years')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Gender *</label>
                            <select name="gender" class="form-select" required>
                                <option value="">Select Gender</option>
                                <?php foreach (['Male', 'Female', 'Transgender', 'Other'] as $g): ?>
                                    <option value="<?= e($g) ?>" <?= ($old['gender'] ?? '') === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Email Address *</label>
                            <input type="email" name="email" class="form-control" required value="<?= e($old['email'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Mobile Number *</label>
                            <input type="tel" name="mobile" class="form-control" pattern="[6-9][0-9]{9}" maxlength="10" required placeholder="10-digit mobile" value="<?= e($old['mobile'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">District</label>
                            <select name="district" class="form-select">
                                <option value="">Select District</option>
                                <?php foreach (get_kerala_districts() as $d): ?>
                                    <option value="<?= e($d) ?>" <?= ($old['district'] ?? '') === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-9">
                            <label class="form-label small fw-semibold">Permanent Address *</label>
                            <textarea name="address" class="form-control" rows="2" required><?= e($old['address'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">PIN Code</label>
                            <input type="text" name="pincode" class="form-control" maxlength="6" pattern="[0-9]{6}" value="<?= e($old['pincode'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Parent / Guardian Name</label>
                            <input type="text" name="guardian_name" class="form-control" value="<?= e($old['guardian_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Parent / Guardian Mobile</label>
                            <input type="tel" name="guardian_mobile" class="form-control" maxlength="10" value="<?= e($old['guardian_mobile'] ?? '') ?>">
                        </div>
                    </div>

                    <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">2. Community &amp; Reservation Details</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Religion *</label>
                            <input type="text" name="religion" class="form-control" required placeholder="e.g. Hindu / Christian / Muslim" value="<?= e($old['religion'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Category / Community *</label>
                            <select name="category" class="form-select" required>
                                <option value="">Select Category</option>
                                <?php foreach (['General', 'OBC', 'SEBC', 'EWS', 'SC', 'ST'] as $c): ?>
                                    <option value="<?= e($c) ?>" <?= ($old['category'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Caste / Sub-Community</label>
                            <input type="text" name="caste_community" class="form-control" value="<?= e($old['caste_community'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Reservation Details</label>
                            <input type="text" name="reservation_details" class="form-control" placeholder="e.g. PwD, Sports, None" value="<?= e($old['reservation_details'] ?? '') ?>">
                        </div>
                    </div>

                    <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">3. Plus Two (+2) Examination Details</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Board of Examination *</label>
                            <select name="plus_two_board" class="form-select" required>
                                <option value="">Select Board</option>
                                <?php foreach (['Kerala HSE', 'VHSE', 'CBSE', 'ICSE', 'Other'] as $b): ?>
                                    <option value="<?= e($b) ?>" <?= ($old['plus_two_board'] ?? '') === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Register Number *</label>
                            <input type="text" name="plus_two_register_number" class="form-control" required value="<?= e($old['plus_two_register_number'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Year of Passing *</label>
                            <input type="number" name="plus_two_passing_year" class="form-control" required min="2000" max="<?= date('Y') + 1 ?>" value="<?= e($old['plus_two_passing_year'] ?? date('Y')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Plus Two Stream</label>
                            <input type="text" name="plus_two_stream" class="form-control" placeholder="e.g. Science / Commerce / Humanities" value="<?= e($old['plus_two_stream'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">School Name</label>
                            <input type="text" name="school_name" class="form-control" value="<?= e($old['school_name'] ?? '') ?>">
                        </div>
                    </div>

                    <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">4. Account Password</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Create Password (min. 8 characters) *</label>
                            <input type="password" name="password" class="form-control" minlength="8" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Confirm Password *</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-2 border-top">
                        <div class="small text-muted">
                            A unique <strong>Application Number</strong> will be generated automatically upon registration.
                        </div>
                        <button type="submit" class="btn btn-primary btn-lg px-4" <?= !$regOpen ? 'disabled' : '' ?>>
                            <i class="bi bi-check2-circle me-2"></i>Register &amp; Generate Application No.
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
