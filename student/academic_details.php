<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_student();
$student = $auth['student'];
$studentId = (int)$student['id'];
$pdo = getDB();
$settings = get_settings();
$maxGrace = (float)($settings['max_grace_marks'] ?? 15.0);

$appStmt = $pdo->prepare('SELECT * FROM applications WHERE student_id = ? LIMIT 1');
$appStmt->execute([$studentId]);
$app = $appStmt->fetch();
$isLocked = !empty($app['is_submitted']) && empty($app['allow_edit']) && empty($settings['allow_edit_after_submission']);

$stmt = $pdo->prepare('SELECT * FROM student_academic_details WHERE student_id = ? LIMIT 1');
$stmt->execute([$studentId]);
$academic = $stmt->fetch() ?: [
    'board' => $student['plus_two_board'],
    'register_number' => $student['plus_two_register_number'],
    'passing_year' => $student['plus_two_passing_year'],
    'exam_attempt' => 'First Chance',
    'language_1_name' => 'English', 'language_1_mark' => '', 'language_1_max' => 100,
    'language_2_name' => 'Malayalam', 'language_2_mark' => '', 'language_2_max' => 100,
    'subject_1_name' => '', 'subject_1_mark' => '', 'subject_1_max' => 100,
    'subject_2_name' => '', 'subject_2_mark' => '', 'subject_2_max' => 100,
    'subject_3_name' => '', 'subject_3_mark' => '', 'subject_3_max' => 100,
    'subject_4_name' => '', 'subject_4_mark' => '', 'subject_4_max' => 100,
    'grace_mark_category' => 'None',
    'grace_marks_claimed' => 0,
    'grace_marks_approved' => 0,
    'grace_verified' => 0,
    'total_marks' => 0, 'total_max_marks' => 600,
    'core_percentage' => 0, 'index_mark' => 0,
];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if ($isLocked) {
        set_flash('warning', 'Application is submitted and locked. Contact administrator to enable editing.');
        redirect('student/academic_details.php');
    }

    $data = [
        'board'               => clean_input($_POST['board'] ?? $student['plus_two_board']),
        'register_number'     => clean_input($_POST['register_number'] ?? $student['plus_two_register_number']),
        'passing_year'        => (int)($_POST['passing_year'] ?? $student['plus_two_passing_year']),
        'exam_attempt'        => clean_input($_POST['exam_attempt'] ?? 'First Chance'),
        'language_1_name'     => clean_input($_POST['language_1_name'] ?? ''),
        'language_1_mark'     => (float)($_POST['language_1_mark'] ?? 0),
        'language_1_max'      => max(1, (float)($_POST['language_1_max'] ?? 100)),
        'language_2_name'     => clean_input($_POST['language_2_name'] ?? ''),
        'language_2_mark'     => (float)($_POST['language_2_mark'] ?? 0),
        'language_2_max'      => max(1, (float)($_POST['language_2_max'] ?? 100)),
        'subject_1_name'      => clean_input($_POST['subject_1_name'] ?? ''),
        'subject_1_mark'      => (float)($_POST['subject_1_mark'] ?? 0),
        'subject_1_max'       => max(1, (float)($_POST['subject_1_max'] ?? 100)),
        'subject_2_name'      => clean_input($_POST['subject_2_name'] ?? ''),
        'subject_2_mark'      => (float)($_POST['subject_2_mark'] ?? 0),
        'subject_2_max'       => max(1, (float)($_POST['subject_2_max'] ?? 100)),
        'subject_3_name'      => clean_input($_POST['subject_3_name'] ?? ''),
        'subject_3_mark'      => (float)($_POST['subject_3_mark'] ?? 0),
        'subject_3_max'       => max(1, (float)($_POST['subject_3_max'] ?? 100)),
        'subject_4_name'      => clean_input($_POST['subject_4_name'] ?? ''),
        'subject_4_mark'      => (float)($_POST['subject_4_mark'] ?? 0),
        'subject_4_max'       => max(1, (float)($_POST['subject_4_max'] ?? 100)),
        'grace_mark_category' => clean_input($_POST['grace_mark_category'] ?? 'None'),
        'grace_marks_claimed' => max(0.0, (float)($_POST['grace_marks_claimed'] ?? 0)),
        'grace_marks_approved'=> 0.0,
        'grace_verified'      => 0,
    ];

    if ($data['grace_marks_claimed'] > $maxGrace) {
        $errors[] = "Grace marks claimed cannot exceed the configured maximum ({$maxGrace}).";
    }
    foreach (['language_1', 'language_2', 'subject_1', 'subject_2', 'subject_3', 'subject_4'] as $pfx) {
        if ($data["{$pfx}_name"] === '') {
            $errors[] = 'Please enter names for both languages and all 4 core subjects.';
            break;
        }
        if ($data["{$pfx}_mark"] < 0 || $data["{$pfx}_mark"] > $data["{$pfx}_max"]) {
            $errors[] = sprintf('Marks obtained for %s cannot exceed its maximum marks.', $data["{$pfx}_name"]);
        }
    }

    if (empty($errors)) {
        // Server-side authoritative Index Mark calculation (Languages 1 & 2 strictly excluded!)
        $calc = calculate_index_mark($data, $maxGrace, false);

        $pdo->prepare("
            INSERT INTO student_academic_details (
                student_id, board, register_number, passing_year, exam_attempt,
                language_1_name, language_1_mark, language_1_max,
                language_2_name, language_2_mark, language_2_max,
                subject_1_name, subject_1_mark, subject_1_max,
                subject_2_name, subject_2_mark, subject_2_max,
                subject_3_name, subject_3_mark, subject_3_max,
                subject_4_name, subject_4_mark, subject_4_max,
                grace_mark_category, grace_marks_claimed, grace_marks_approved, grace_verified,
                total_marks, total_max_marks, core_percentage, index_mark
            ) VALUES (
                ?, ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, 0, 0,
                ?, ?, ?, ?
            )
            ON DUPLICATE KEY UPDATE
                board = VALUES(board), register_number = VALUES(register_number),
                passing_year = VALUES(passing_year), exam_attempt = VALUES(exam_attempt),
                language_1_name = VALUES(language_1_name), language_1_mark = VALUES(language_1_mark), language_1_max = VALUES(language_1_max),
                language_2_name = VALUES(language_2_name), language_2_mark = VALUES(language_2_mark), language_2_max = VALUES(language_2_max),
                subject_1_name = VALUES(subject_1_name), subject_1_mark = VALUES(subject_1_mark), subject_1_max = VALUES(subject_1_max),
                subject_2_name = VALUES(subject_2_name), subject_2_mark = VALUES(subject_2_mark), subject_2_max = VALUES(subject_2_max),
                subject_3_name = VALUES(subject_3_name), subject_3_mark = VALUES(subject_3_mark), subject_3_max = VALUES(subject_3_max),
                subject_4_name = VALUES(subject_4_name), subject_4_mark = VALUES(subject_4_mark), subject_4_max = VALUES(subject_4_max),
                grace_mark_category = VALUES(grace_mark_category), grace_marks_claimed = VALUES(grace_marks_claimed),
                grace_verified = 0, grace_marks_approved = 0,
                total_marks = VALUES(total_marks), total_max_marks = VALUES(total_max_marks),
                core_percentage = VALUES(core_percentage), index_mark = VALUES(index_mark)
        ")->execute([
            $studentId, $data['board'], $data['register_number'], $data['passing_year'], $data['exam_attempt'],
            $data['language_1_name'], $data['language_1_mark'], $data['language_1_max'],
            $data['language_2_name'], $data['language_2_mark'], $data['language_2_max'],
            $data['subject_1_name'], $data['subject_1_mark'], $data['subject_1_max'],
            $data['subject_2_name'], $data['subject_2_mark'], $data['subject_2_max'],
            $data['subject_3_name'], $data['subject_3_mark'], $data['subject_3_max'],
            $data['subject_4_name'], $data['subject_4_mark'], $data['subject_4_max'],
            $data['grace_mark_category'], $data['grace_marks_claimed'],
            $calc['total_marks'], $calc['total_max_marks'], $calc['core_percentage'], $calc['index_mark'],
        ]);

        // Update application snapshot
        $pdo->prepare('UPDATE applications SET index_mark_snapshot = ? WHERE student_id = ?')
            ->execute([$calc['index_mark'], $studentId]);

        set_flash('success', sprintf('Academic details saved! Calculated Index Mark: %.3f (Core 4-subject percentage: %.3f%% + %.2f grace).', $calc['index_mark'], $calc['core_percentage'], $calc['effective_grace']));
        redirect('student/academic_details.php');
    }
    $academic = array_merge($academic, $data);
}

$pageTitle = 'Academic Details & Index Mark';
$activeNav = 'academic';
include __DIR__ . '/../includes/header.php';
?>

<div class="alert alert-info small shadow-sm">
    <i class="bi bi-info-circle-fill me-2"></i>
    <strong>Index Mark Rule:</strong> Calculated strictly as the <strong>percentage of the 4 core Plus Two subjects</strong> out of their maximum marks + applicable grace marks (max <?= e($maxGrace) ?>). <strong>Language 1 and Language 2 are excluded</strong> from the index mark calculation.
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger small"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" id="academicMarksForm" data-max-grace="<?= e($maxGrace) ?>" data-loading>
    <?= csrf_field() ?>
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="cap-card p-4">
                <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">Step 2: Plus Two (+2) Examination &amp; Marks</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Board</label>
                        <input type="text" name="board" class="form-control" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic['board']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Register Number</label>
                        <input type="text" name="register_number" class="form-control" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic['register_number']) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Year</label>
                        <input type="number" name="passing_year" class="form-control" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic['passing_year']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Attempt</label>
                        <select name="exam_attempt" class="form-select" <?= $isLocked ? 'disabled' : '' ?>>
                            <?php foreach (['First Chance', 'SAY / Improvement', 'Compartment'] as $at): ?>
                                <option value="<?= e($at) ?>" <?= ($academic['exam_attempt'] ?? '') === $at ? 'selected' : '' ?>><?= e($at) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <h6 class="small fw-bold text-muted text-uppercase mb-2">Languages (Excluded from Index Mark)</h6>
                <div class="row g-2 mb-4">
                    <?php foreach ([1 => 'Language 1', 2 => 'Language 2'] as $num => $lbl): ?>
                        <div class="col-md-6">
                            <input type="text" name="language_<?= $num ?>_name" class="form-control form-control-sm" placeholder="<?= $lbl ?> Name" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic["language_{$num}_name"]) ?>">
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.5" min="0" name="language_<?= $num ?>_mark" class="form-control form-control-sm" placeholder="Marks Obtained" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic["language_{$num}_mark"]) ?>">
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="1" min="1" name="language_<?= $num ?>_max" class="form-control form-control-sm" placeholder="Max Marks" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic["language_{$num}_max"]) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>

                <h6 class="small fw-bold text-success text-uppercase mb-2">Four Core Subjects (Included in Index Mark)</h6>
                <div class="row g-2 mb-4">
                    <?php for ($s = 1; $s <= 4; $s++): ?>
                        <div class="col-md-6">
                            <input type="text" name="subject_<?= $s ?>_name" class="form-control form-control-sm" placeholder="Subject <?= $s ?> (e.g. Physics, Mathematics, Accountancy)" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic["subject_{$s}_name"]) ?>">
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.5" min="0" name="subject_<?= $s ?>_mark" class="form-control form-control-sm" placeholder="Obtained" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic["subject_{$s}_mark"]) ?>">
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="1" min="1" name="subject_<?= $s ?>_max" class="form-control form-control-sm" placeholder="Max (e.g. 100/200)" required <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic["subject_{$s}_max"]) ?>">
                        </div>
                    <?php endfor; ?>
                </div>

                <h6 class="small fw-bold text-primary text-uppercase mb-2">Grace Marks (Optional, Subject to Verification)</h6>
                <div class="row g-2">
                    <div class="col-md-7">
                        <select name="grace_mark_category" class="form-select form-select-sm" <?= $isLocked ? 'disabled' : '' ?>>
                            <?php foreach (get_grace_mark_categories() as $cat => $cap): ?>
                                <option value="<?= e($cat) ?>" <?= ($academic['grace_mark_category'] ?? 'None') === $cat ? 'selected' : '' ?>><?= e($cat) ?><?= $cap > 0 ? " (up to {$cap})" : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <input type="number" step="0.5" min="0" max="<?= e($maxGrace) ?>" name="grace_marks_claimed" class="form-control form-control-sm" placeholder="Grace marks claimed" <?= $isLocked ? 'readonly' : '' ?> value="<?= e($academic['grace_marks_claimed']) ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- Live Calculation Summary -->
        <div class="col-lg-4">
            <div class="cap-card p-4 position-sticky" style="top:86px">
                <h6 class="fw-bold mb-3"><i class="bi bi-calculator-fill text-primary me-2"></i>Live Index Mark Preview</h6>
                <div class="bg-light border rounded p-3 mb-3 text-center">
                    <div class="small text-muted text-uppercase fw-semibold">Calculated Index Mark</div>
                    <div class="display-6 fw-bold text-primary my-1" id="previewIndexMark"><?= number_format((float)$academic['index_mark'], 3) ?></div>
                    <div class="text-muted" style="font-size:0.75rem">Formula: (4 Core Subjects %) + Grace</div>
                </div>
                <table class="table table-sm small mb-3">
                    <tr><td class="text-muted">4 Core Subjects Total</td><td class="text-end fw-semibold"><span id="previewCoreObt">0</span> / <span id="previewCoreMax">400</span></td></tr>
                    <tr><td class="text-muted">Core 4-Subject %</td><td class="text-end fw-semibold text-success" id="previewCorePct">0.000%</td></tr>
                    <tr><td class="text-muted">Grace Marks (capped)</td><td class="text-end fw-semibold">+<span id="previewGrace">0.00</span></td></tr>
                    <tr class="border-top"><td class="text-muted">Grand Total (All 6)</td><td class="text-end fw-semibold"><span id="previewTotalObt">0</span> / <span id="previewTotalMax">600</span></td></tr>
                </table>
                <?php if (!$isLocked): ?>
                    <button type="submit" class="btn btn-primary w-100 mb-2"><i class="bi bi-save me-2"></i>Save &amp; Calculate Index Mark</button>
                <?php endif; ?>
                <a href="<?= e(url('student/preferences.php')) ?>" class="btn btn-outline-primary w-100">Next: Select Preferences &rarr;</a>
            </div>
        </div>
    </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
