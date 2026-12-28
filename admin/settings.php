<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_admin();

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $academicYear = clean_input($_POST['academic_year'] ?? '2026-27');
    $portalTitle = clean_input($_POST['portal_title'] ?? 'Centralized Admission Portal (CAP) – MG University');
    $regOpen = isset($_POST['registration_open']) ? 1 : 0;
    $regStart = clean_input($_POST['registration_start_date'] ?? '') ?: null;
    $regEnd = clean_input($_POST['registration_end_date'] ?? '') ?: null;
    $appStart = clean_input($_POST['application_start_date'] ?? '') ?: null;
    $appEnd = clean_input($_POST['application_end_date'] ?? '') ?: null;
    $allowEdit = isset($_POST['allow_edit_after_submission']) ? 1 : 0;
    $maxRounds = max(1, min(10, (int)($_POST['max_rounds'] ?? 4)));
    $maxPrefs = max(1, min(30, (int)($_POST['max_preferences'] ?? 10)));
    $feeGeneral = max(0, (float)($_POST['application_fee_general'] ?? 450));
    $feeScSt = max(0, (float)($_POST['application_fee_scst'] ?? 200));
    $maxGrace = max(0, min(50, (float)($_POST['max_grace_marks'] ?? 15)));
    $capPct = max(1, min(100, (float)($_POST['cap_seat_percentage'] ?? 50)));
    $instructions = clean_input($_POST['admission_instructions'] ?? '');

    $stmt = $pdo->prepare(
        "UPDATE admission_settings SET
            academic_year = ?, portal_title = ?, registration_open = ?,
            registration_start_date = ?, registration_end_date = ?,
            application_start_date = ?, application_end_date = ?,
            allow_edit_after_submission = ?, max_rounds = ?, max_preferences = ?,
            application_fee_general = ?, application_fee_scst = ?,
            max_grace_marks = ?, cap_seat_percentage = ?, admission_instructions = ?
         WHERE id = 1"
    );
    $stmt->execute([
        $academicYear, $portalTitle, $regOpen,
        $regStart, $regEnd, $appStart, $appEnd,
        $allowEdit, $maxRounds, $maxPrefs,
        $feeGeneral, $feeScSt, $maxGrace, $capPct, $instructions,
    ]);

    set_flash('success', 'Admission settings updated successfully.');
    redirect('admin/settings.php');
}

$settings = get_settings(true);
$pageTitle = 'Admission Settings';
$activeNav = 'settings';
include __DIR__ . '/../includes/header.php';
?>

<div class="cap-card">
    <div class="card-header"><i class="bi bi-sliders me-2 text-primary"></i>Global Admission Portal Configuration</div>
    <form method="post" class="p-4" data-loading>
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Academic Year</label>
                <input type="text" name="academic_year" class="form-control" required value="<?= e($settings['academic_year']) ?>">
            </div>
            <div class="col-md-8">
                <label class="form-label small fw-semibold">Portal Title</label>
                <input type="text" name="portal_title" class="form-control" required value="<?= e($settings['portal_title']) ?>">
            </div>

            <div class="col-12 mt-4">
                <h6 class="fw-bold text-primary border-bottom pb-2">Registration &amp; Submission Schedule</h6>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Registration Start Date</label>
                <input type="date" name="registration_start_date" class="form-control" value="<?= e($settings['registration_start_date']) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Registration End Date</label>
                <input type="date" name="registration_end_date" class="form-control" value="<?= e($settings['registration_end_date']) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Application Start Date</label>
                <input type="date" name="application_start_date" class="form-control" value="<?= e($settings['application_start_date']) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Application End Date</label>
                <input type="date" name="application_end_date" class="form-control" value="<?= e($settings['application_end_date']) ?>">
            </div>
            <div class="col-md-6">
                <div class="form-check form-switch mt-2">
                    <input class="form-check-input" type="checkbox" id="regOpen" name="registration_open" value="1" <?= !empty($settings['registration_open']) ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="regOpen">Open Student Registration</label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-check form-switch mt-2">
                    <input class="form-check-input" type="checkbox" id="allowEdit" name="allow_edit_after_submission" value="1" <?= !empty($settings['allow_edit_after_submission']) ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="allowEdit">Allow All Students to Edit After Submission</label>
                </div>
            </div>

            <div class="col-12 mt-4">
                <h6 class="fw-bold text-primary border-bottom pb-2">Rules, Quotas &amp; Fee Settings</h6>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Max Allotment Rounds</label>
                <input type="number" name="max_rounds" class="form-control" min="1" max="10" required value="<?= (int)$settings['max_rounds'] ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Max Preferences</label>
                <input type="number" name="max_preferences" class="form-control" min="1" max="30" required value="<?= (int)$settings['max_preferences'] ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">CAP Seat %</label>
                <input type="number" name="cap_seat_percentage" class="form-control" step="0.5" min="1" max="100" required value="<?= e($settings['cap_seat_percentage']) ?>">
                <div class="form-text">Default: 50%</div>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Max Grace Marks</label>
                <input type="number" name="max_grace_marks" class="form-control" step="0.5" min="0" max="50" required value="<?= e($settings['max_grace_marks']) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Fee: General (₹)</label>
                <input type="number" name="application_fee_general" class="form-control" step="1" min="0" required value="<?= e($settings['application_fee_general']) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Fee: SC/ST (₹)</label>
                <input type="number" name="application_fee_scst" class="form-control" step="1" min="0" required value="<?= e($settings['application_fee_scst']) ?>">
            </div>

            <div class="col-12">
                <label class="form-label small fw-semibold">Admission Instructions (Displayed on Allotment Memo)</label>
                <textarea name="admission_instructions" class="form-control" rows="5"><?= e($settings['admission_instructions']) ?></textarea>
            </div>
        </div>
        <div class="mt-4 pt-3 border-top d-flex justify-content-end">
            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-2"></i>Save Settings</button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
