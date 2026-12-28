<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_admin();
$pdo = getDB();

$id = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;
$college = [
    'name' => '', 'college_code' => '', 'college_type' => 'Aided', 'district' => 'Kottayam',
    'address' => '', 'pincode' => '', 'email' => '', 'phone' => '', 'website' => '',
    'principal_name' => '', 'accreditation' => '', 'description' => '', 'status' => 'active',
];
$assignedCourseIds = [];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM colleges WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('danger', 'College not found.');
        redirect('admin/colleges/index.php');
    }
    $college = $row;

    $cStmt = $pdo->prepare("SELECT course_id FROM college_courses WHERE college_id = ? AND status = 'active'");
    $cStmt->execute([$id]);
    $assignedCourseIds = array_map('intval', $cStmt->fetchAll(PDO::FETCH_COLUMN));
}

$allCourses = $pdo->query("SELECT * FROM courses WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    foreach (['name', 'college_type', 'district', 'address', 'pincode', 'email', 'phone', 'website', 'principal_name', 'accreditation', 'description', 'status'] as $f) {
        $college[$f] = clean_input($_POST[$f] ?? '');
    }
    $selectedCourses = array_map('intval', $_POST['courses'] ?? []);
    $customPassword = (string)($_POST['password'] ?? '');

    if ($college['name'] === '') $errors[] = 'College name is required.';
    if (!filter_var($college['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid official email is required.';
    if ($college['phone'] === '') $errors[] = 'Phone number is required.';
    if ($college['address'] === '') $errors[] = 'Address is required.';
    if (!in_array($college['college_type'], ['Government', 'Aided', 'Self-Financing', 'Autonomous'], true)) $errors[] = 'Invalid college type.';
    if (!in_array($college['status'], ['active', 'inactive'], true)) $college['status'] = 'active';

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                $pdo->prepare(
                    "UPDATE colleges SET name = ?, college_type = ?, district = ?, address = ?, pincode = ?,
                     email = ?, phone = ?, website = ?, principal_name = ?, accreditation = ?, description = ?, status = ?
                     WHERE id = ?"
                )->execute([
                    $college['name'], $college['college_type'], $college['district'], $college['address'],
                    $college['pincode'] ?: null, $college['email'], $college['phone'], $college['website'] ?: null,
                    $college['principal_name'] ?: null, $college['accreditation'] ?: null,
                    $college['description'] ?: null, $college['status'], $id,
                ]);
                $pdo->prepare('UPDATE users SET email = ?, status = ? WHERE id = ?')
                    ->execute([$college['email'], $college['status'], $college['user_id']]);
                if ($customPassword !== '' && strlen($customPassword) >= 8) {
                    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                        ->execute([password_hash($customPassword, PASSWORD_DEFAULT), $college['user_id']]);
                }
                $collegeId = $id;
            } else {
                // Check unique email
                $chk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
                $chk->execute([$college['email']]);
                if ((int)$chk->fetchColumn() > 0) {
                    $pdo->rollBack();
                    $errors[] = 'A user account with this email address already exists.';
                } else {
                    $code = generate_college_code($pdo);
                    $plainPw = $customPassword !== '' ? $customPassword : generate_random_password(10);
                    $pdo->prepare(
                        "INSERT INTO users (username, email, password_hash, role, status)
                         VALUES (?, ?, ?, 'college', ?)"
                    )->execute([$code, $college['email'], password_hash($plainPw, PASSWORD_DEFAULT), $college['status']]);
                    $userId = (int)$pdo->lastInsertId();

                    $pdo->prepare(
                        "INSERT INTO colleges (user_id, college_code, name, college_type, district, address, pincode,
                         email, phone, website, principal_name, accreditation, description, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    )->execute([
                        $userId, $code, $college['name'], $college['college_type'], $college['district'],
                        $college['address'], $college['pincode'] ?: null, $college['email'], $college['phone'],
                        $college['website'] ?: null, $college['principal_name'] ?: null,
                        $college['accreditation'] ?: null, $college['description'] ?: null, $college['status'],
                    ]);
                    $collegeId = (int)$pdo->lastInsertId();

                    $_SESSION['generated_college_cred'] = [
                        'code'     => $code,
                        'name'     => $college['name'],
                        'password' => $plainPw,
                    ];
                }
            }

            if (empty($errors)) {
                // Sync assigned courses
                $pdo->prepare("UPDATE college_courses SET status = 'inactive' WHERE college_id = ?")->execute([$collegeId]);
                $upCC = $pdo->prepare(
                    "INSERT INTO college_courses (college_id, course_id, status)
                     VALUES (?, ?, 'active')
                     ON DUPLICATE KEY UPDATE status = 'active'"
                );
                $insSM = $pdo->prepare(
                    "INSERT IGNORE INTO seat_matrix (college_id, course_id, total_seats, cap_seats, remaining_seats, allotted_cap_seats, confirmed_cap_seats, available_cap_seats)
                     VALUES (?, ?, 0, 0, 0, 0, 0, 0)"
                );
                foreach ($selectedCourses as $cid) {
                    $upCC->execute([$collegeId, $cid]);
                    $insSM->execute([$collegeId, $cid]);
                }

                $pdo->commit();
                set_flash('success', $isEdit ? 'College updated successfully.' : 'College created with unique login credentials.');
                redirect('admin/colleges/index.php');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[CAP College Form Error] ' . $e->getMessage());
            $errors[] = 'Failed to save college details.';
        }
    }
    $assignedCourseIds = $selectedCourses;
}

$pageTitle = $isEdit ? 'Edit College' : 'Add New College';
$activeNav = 'colleges';
include __DIR__ . '/../../includes/header.php';
?>

<div class="cap-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-building-add me-2 text-primary"></i><?= e($pageTitle) ?> <?= $isEdit ? '(' . e($college['college_code']) . ')' : '' ?></span>
        <a href="<?= e(url('admin/colleges/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Back to Colleges</a>
    </div>
    <form method="post" class="p-4 needs-validation" novalidate data-loading>
        <?= csrf_field() ?>
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger small"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label small fw-semibold">College Name *</label>
                <input type="text" name="name" class="form-control" required value="<?= e($college['name']) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">College Type *</label>
                <select name="college_type" class="form-select" required>
                    <?php foreach (['Government', 'Aided', 'Self-Financing', 'Autonomous'] as $t): ?>
                        <option value="<?= e($t) ?>" <?= $college['college_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">District *</label>
                <select name="district" class="form-select" required>
                    <?php foreach (get_kerala_districts() as $d): ?>
                        <option value="<?= e($d) ?>" <?= $college['district'] === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Official Email *</label>
                <input type="email" name="email" class="form-control" required value="<?= e($college['email']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Phone *</label>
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
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Accreditation</label>
                <input type="text" name="accreditation" class="form-control" placeholder="e.g. NAAC A+" value="<?= e($college['accreditation']) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Status</label>
                <select name="status" class="form-select">
                    <option value="active" <?= $college['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $college['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Website</label>
                <input type="url" name="website" class="form-control" placeholder="https://..." value="<?= e($college['website']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold"><?= $isEdit ? 'New Password (leave blank to keep current)' : 'Login Password (leave blank to auto-generate)' ?></label>
                <input type="password" name="password" class="form-control" minlength="8" placeholder="Min 8 chars or leave blank">
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Description</label>
                <textarea name="description" class="form-control" rows="2"><?= e($college['description']) ?></textarea>
            </div>

            <div class="col-12 mt-4">
                <h6 class="fw-bold text-primary border-bottom pb-2">Assign UG Courses to this College</h6>
                <p class="small text-muted mb-2">Checked courses will be linked to the college. Configure seat counts in <strong>Seat Matrix (50%)</strong> after saving.</p>
                <div class="row g-2">
                    <?php foreach ($allCourses as $co): ?>
                        <div class="col-md-6 col-lg-4">
                            <label class="border rounded p-2 d-flex align-items-center gap-2 bg-light h-100" style="cursor:pointer">
                                <input class="form-check-input mt-0" type="checkbox" name="courses[]" value="<?= (int)$co['id'] ?>" <?= in_array((int)$co['id'], $assignedCourseIds, true) ? 'checked' : '' ?>>
                                <span class="small">
                                    <strong><?= e($co['course_code']) ?></strong> &ndash; <?= e($co['name']) ?>
                                    <span class="d-block text-muted" style="font-size:0.74rem"><?= e($co['stream']) ?></span>
                                </span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="mt-4 pt-3 border-top d-flex justify-content-end gap-2">
            <a href="<?= e(url('admin/colleges/index.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-2"></i><?= $isEdit ? 'Update College' : 'Create College & Credentials' ?></button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
