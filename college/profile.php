<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_college();
$college = $auth['college'];
$collegeId = (int)$college['id'];
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $phone = clean_input($_POST['phone'] ?? '');
    $website = clean_input($_POST['website'] ?? '');
    $principalName = clean_input($_POST['principal_name'] ?? '');
    $address = clean_input($_POST['address'] ?? '');
    $pincode = clean_input($_POST['pincode'] ?? '');
    $description = clean_input($_POST['description'] ?? '');

    if ($phone === '' || $address === '') {
        set_flash('danger', 'Phone number and address are required.');
    } else {
        $pdo->prepare(
            'UPDATE colleges SET phone = ?, website = ?, principal_name = ?, address = ?, pincode = ?, description = ?
             WHERE id = ?'
        )->execute([$phone, $website ?: null, $principalName ?: null, $address, $pincode ?: null, $description ?: null, $collegeId]);
        set_flash('success', 'College profile updated successfully.');
    }
    redirect('college/profile.php');
}

$stmt = $pdo->prepare('SELECT * FROM colleges WHERE id = ?');
$stmt->execute([$collegeId]);
$college = $stmt->fetch();

$pageTitle = 'College Profile';
$activeNav = 'profile';
include __DIR__ . '/../includes/header.php';
?>

<div class="cap-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-building-gear me-2 text-success"></i>Institution Profile</span>
        <span class="badge bg-success-subtle text-success fs-6">ID: <?= e($college['college_code']) ?></span>
    </div>
    <form method="post" class="p-4" data-loading>
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label small fw-semibold">College Name (Read-only)</label>
                <input type="text" class="form-control bg-light" value="<?= e($college['name']) ?>" readonly>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">College ID (Read-only)</label>
                <input type="text" class="form-control bg-light" value="<?= e($college['college_code']) ?>" readonly>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Type &amp; District</label>
                <input type="text" class="form-control bg-light" value="<?= e($college['college_type'] . ' • ' . $college['district']) ?>" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Official Email (Read-only)</label>
                <input type="email" class="form-control bg-light" value="<?= e($college['email']) ?>" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Phone Number *</label>
                <input type="text" name="phone" class="form-control" required value="<?= e($college['phone']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Principal Name</label>
                <input type="text" name="principal_name" class="form-control" value="<?= e($college['principal_name']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Address *</label>
                <input type="text" name="address" class="form-control" required value="<?= e($college['address']) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">PIN Code</label>
                <input type="text" name="pincode" class="form-control" maxlength="6" value="<?= e($college['pincode']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Website</label>
                <input type="url" name="website" class="form-control" value="<?= e($college['website']) ?>">
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Institution Description</label>
                <textarea name="description" class="form-control" rows="3"><?= e($college['description']) ?></textarea>
            </div>
        </div>
        <div class="mt-4 pt-3 border-top d-flex justify-content-between align-items-center">
            <span class="small text-muted">To change college name, code, or email, please contact the MG University Administrator.</span>
            <button type="submit" class="btn btn-success px-4"><i class="bi bi-save me-2"></i>Update Profile</button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
