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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if ($isLocked) {
        set_flash('warning', 'Your application is already submitted and locked for editing.');
        redirect('student/profile.php');
    }

    $fullName = clean_input($_POST['full_name'] ?? '');
    $dob = clean_input($_POST['dob'] ?? '');
    $gender = clean_input($_POST['gender'] ?? '');
    $mobile = clean_input($_POST['mobile'] ?? '');
    $address = clean_input($_POST['address'] ?? '');
    $district = clean_input($_POST['district'] ?? '');
    $pincode = clean_input($_POST['pincode'] ?? '');
    $guardianName = clean_input($_POST['guardian_name'] ?? '');
    $guardianMobile = clean_input($_POST['guardian_mobile'] ?? '');
    $religion = clean_input($_POST['religion'] ?? '');
    $caste = clean_input($_POST['caste_community'] ?? '');
    $reservation = clean_input($_POST['reservation_details'] ?? '');
    $stream = clean_input($_POST['plus_two_stream'] ?? '');
    $school = clean_input($_POST['school_name'] ?? '');

    if ($fullName === '' || $mobile === '' || $address === '' || $religion === '') {
        set_flash('danger', 'Please complete all required fields.');
    } elseif (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
        set_flash('danger', 'Please enter a valid 10-digit mobile number.');
    } else {
        $pdo->prepare(
            "UPDATE students SET full_name = ?, dob = ?, gender = ?, mobile = ?, address = ?, district = ?,
             pincode = ?, guardian_name = ?, guardian_mobile = ?, religion = ?, caste_community = ?,
             reservation_details = ?, plus_two_stream = ?, school_name = ?
             WHERE id = ?"
        )->execute([
            $fullName, $dob, $gender, $mobile, $address, $district ?: null, $pincode ?: null,
            $guardianName ?: null, $guardianMobile ?: null, $religion, $caste ?: null,
            $reservation ?: null, $stream ?: null, $school ?: null, $studentId,
        ]);
        $_SESSION['display_name'] = $fullName;
        set_flash('success', 'Personal profile updated successfully.');
    }
    redirect('student/profile.php');
}

$stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
$stmt->execute([$studentId]);
$student = $stmt->fetch();

$pageTitle = 'Personal Information';
$activeNav = 'profile';
include __DIR__ . '/../includes/header.php';
?>

<?php if ($isLocked): ?>
    <div class="alert alert-warning small"><i class="bi bi-lock-fill me-2"></i>Your application has been submitted. Editing is locked unless enabled by the MG University administrator.</div>
<?php endif; ?>

<div class="cap-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-person-vcard-fill me-2 text-primary"></i>Step 1: Personal Profile</span>
        <code class="fs-6"><?= e($student['application_number']) ?></code>
    </div>
    <form method="post" class="p-4" data-loading>
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-md-5"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="full_name" class="form-control" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['full_name']) ?>"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold">Date of Birth *</label><input type="date" name="dob" class="form-control" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['dob']) ?>"></div>
            <div class="col-md-4"><label class="form-label small fw-semibold">Gender *</label><select name="gender" class="form-select" <?= $isLocked ? 'disabled' : '' ?>><?php foreach (['Male', 'Female', 'Transgender', 'Other'] as $g): ?><option value="<?= e($g) ?>" <?= $student['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4"><label class="form-label small fw-semibold">Email (Read-only)</label><input type="email" class="form-control bg-light" value="<?= e($student['email']) ?>" readonly></div>
            <div class="col-md-4"><label class="form-label small fw-semibold">Mobile *</label><input type="tel" name="mobile" class="form-control" required maxlength="10" <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['mobile']) ?>"></div>
            <div class="col-md-4"><label class="form-label small fw-semibold">District</label><select name="district" class="form-select" <?= $isLocked ? 'disabled' : '' ?>><option value="">Select</option><?php foreach (get_kerala_districts() as $d): ?><option value="<?= e($d) ?>" <?= $student['district'] === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-9"><label class="form-label small fw-semibold">Address *</label><textarea name="address" class="form-control" rows="2" required <?= $isLocked ? 'readonly' : '' ?>><?= e($student['address']) ?></textarea></div>
            <div class="col-md-3"><label class="form-label small fw-semibold">PIN Code</label><input type="text" name="pincode" class="form-control" maxlength="6" <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['pincode']) ?>"></div>
            <div class="col-md-6"><label class="form-label small fw-semibold">Guardian Name</label><input type="text" name="guardian_name" class="form-control" <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['guardian_name']) ?>"></div>
            <div class="col-md-6"><label class="form-label small fw-semibold">Guardian Mobile</label><input type="tel" name="guardian_mobile" class="form-control" maxlength="10" <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['guardian_mobile']) ?>"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold">Religion *</label><input type="text" name="religion" class="form-control" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['religion']) ?>"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold">Category (Locked)</label><input type="text" class="form-control bg-light" value="<?= e($student['category']) ?>" readonly></div>
            <div class="col-md-3"><label class="form-label small fw-semibold">Caste / Community</label><input type="text" name="caste_community" class="form-control" <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['caste_community']) ?>"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold">Reservation Details</label><input type="text" name="reservation_details" class="form-control" <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['reservation_details']) ?>"></div>
            <div class="col-md-4"><label class="form-label small fw-semibold">Plus Two Board</label><input type="text" class="form-control bg-light" value="<?= e($student['plus_two_board']) ?>" readonly></div>
            <div class="col-md-4"><label class="form-label small fw-semibold">Register Number</label><input type="text" class="form-control bg-light" value="<?= e($student['plus_two_register_number']) ?>" readonly></div>
            <div class="col-md-4"><label class="form-label small fw-semibold">Year of Passing</label><input type="text" class="form-control bg-light" value="<?= e($student['plus_two_passing_year']) ?>" readonly></div>
            <div class="col-md-6"><label class="form-label small fw-semibold">Plus Two Stream</label><input type="text" name="plus_two_stream" class="form-control" <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['plus_two_stream']) ?>"></div>
            <div class="col-md-6"><label class="form-label small fw-semibold">School Name</label><input type="text" name="school_name" class="form-control" <?= $isLocked ? 'readonly' : '' ?> value="<?= e($student['school_name']) ?>"></div>
        </div>
        <div class="mt-4 pt-3 border-top d-flex justify-content-between">
            <a href="<?= e(url('student/academic_details.php')) ?>" class="btn btn-outline-primary">Next: Academic Details &rarr;</a>
            <?php if (!$isLocked): ?>
                <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-2"></i>Save Profile</button>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
