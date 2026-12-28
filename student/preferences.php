<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_student();
$student = $auth['student'];
$studentId = (int)$student['id'];
$pdo = getDB();
$settings = get_settings();
$maxPrefs = (int)($settings['max_preferences'] ?? 10);

$appStmt = $pdo->prepare('SELECT * FROM applications WHERE student_id = ? LIMIT 1');
$appStmt->execute([$studentId]);
$app = $appStmt->fetch();
$appId = (int)$app['id'];
$isLocked = !empty($app['is_submitted']) && empty($app['allow_edit']) && empty($settings['allow_edit_after_submission']);

$acStmt = $pdo->prepare('SELECT * FROM student_academic_details WHERE student_id = ? LIMIT 1');
$acStmt->execute([$studentId]);
$academic = $acStmt->fetch();

// Helper to re-sequence priority_order cleanly from 1..N
function resequence_preferences(PDO $pdo, int $appId): void
{
    $rows = $pdo->prepare('SELECT id FROM application_preferences WHERE application_id = ? ORDER BY priority_order ASC, id ASC');
    $rows->execute([$appId]);
    $ids = $rows->fetchAll(PDO::FETCH_COLUMN);
    // Use temporary offset to avoid UNIQUE constraint collision
    $updTemp = $pdo->prepare('UPDATE application_preferences SET priority_order = ? WHERE id = ?');
    foreach ($ids as $i => $pid) {
        $updTemp->execute([1000 + $i, $pid]);
    }
    foreach ($ids as $i => $pid) {
        $updTemp->execute([$i + 1, $pid]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if ($isLocked) {
        set_flash('warning', 'Preferences cannot be modified after final submission.');
        redirect('student/preferences.php');
    }

    $action = clean_input($_POST['action'] ?? '');

    if ($action === 'add') {
        $collegeId = (int)($_POST['college_id'] ?? 0);
        $courseId = (int)($_POST['course_id'] ?? 0);

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM application_preferences WHERE application_id = ?');
        $cntStmt->execute([$appId]);
        $currentCount = (int)$cntStmt->fetchColumn();

        if ($currentCount >= $maxPrefs) {
            set_flash('danger', "Maximum limit of {$maxPrefs} preferences reached.");
        } elseif ($collegeId <= 0 || $courseId <= 0) {
            set_flash('danger', 'Please select both a college and a course.');
        } else {
            // Confirm mapping exists & active
            $chkMap = $pdo->prepare(
                "SELECT co.* FROM college_courses cc
                 INNER JOIN courses co ON co.id = cc.course_id
                 INNER JOIN colleges cl ON cl.id = cc.college_id
                 WHERE cc.college_id = ? AND cc.course_id = ? AND cc.status = 'active' AND co.status = 'active' AND cl.status = 'active'"
            );
            $chkMap->execute([$collegeId, $courseId]);
            $courseRow = $chkMap->fetch();

            if (!$courseRow) {
                set_flash('danger', 'Selected course is not available at the chosen college.');
            } else {
                $dup = $pdo->prepare('SELECT COUNT(*) FROM application_preferences WHERE application_id = ? AND college_id = ? AND course_id = ?');
                $dup->execute([$appId, $collegeId, $courseId]);
                if ((int)$dup->fetchColumn() > 0) {
                    set_flash('warning', 'This college and course combination is already in your preference list.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO application_preferences (application_id, college_id, course_id, priority_order)
                         VALUES (?, ?, ?, ?)'
                    )->execute([$appId, $collegeId, $courseId, $currentCount + 1]);
                    $eligMsg = '';
                    if ($academic) {
                        $elig = check_course_eligibility($student, $academic, $courseRow);
                        if (!$elig['eligible']) {
                            $eligMsg = ' Note: ' . $elig['reason'];
                        }
                    }
                    set_flash('success', 'Preference added at priority #' . ($currentCount + 1) . '.' . $eligMsg);
                }
            }
        }
    } elseif ($action === 'delete') {
        $prefId = (int)($_POST['pref_id'] ?? 0);
        $pdo->prepare('DELETE FROM application_preferences WHERE id = ? AND application_id = ?')->execute([$prefId, $appId]);
        resequence_preferences($pdo, $appId);
        set_flash('info', 'Preference removed and priorities updated.');
    } elseif ($action === 'move_up' || $action === 'move_down') {
        $prefId = (int)($_POST['pref_id'] ?? 0);
        $stmtP = $pdo->prepare('SELECT id, priority_order FROM application_preferences WHERE id = ? AND application_id = ?');
        $stmtP->execute([$prefId, $appId]);
        $curr = $stmtP->fetch();
        if ($curr) {
            $targetOrder = $action === 'move_up' ? ((int)$curr['priority_order'] - 1) : ((int)$curr['priority_order'] + 1);
            $stmtSwap = $pdo->prepare('SELECT id, priority_order FROM application_preferences WHERE application_id = ? AND priority_order = ?');
            $stmtSwap->execute([$appId, $targetOrder]);
            $other = $stmtSwap->fetch();
            if ($other) {
                $pdo->beginTransaction();
                $upd = $pdo->prepare('UPDATE application_preferences SET priority_order = ? WHERE id = ?');
                $upd->execute([9999, $curr['id']]);
                $upd->execute([(int)$curr['priority_order'], $other['id']]);
                $upd->execute([$targetOrder, $curr['id']]);
                $pdo->commit();
            }
        }
    }
    redirect('student/preferences.php');
}

$colleges = $pdo->query("SELECT id, college_code, name, district FROM colleges WHERE status = 'active' ORDER BY name ASC")->fetchAll();

$prefsStmt = $pdo->prepare("
    SELECT ap.*, cl.name AS college_name, cl.college_code, cl.district,
           co.name AS course_name, co.course_code, co.min_percentage, co.eligible_boards, co.required_subjects,
           COALESCE(sm.cap_seats, 0) AS cap_seats, COALESCE(sm.available_cap_seats, 0) AS available_cap_seats
    FROM application_preferences ap
    INNER JOIN colleges cl ON cl.id = ap.college_id
    INNER JOIN courses co ON co.id = ap.course_id
    LEFT JOIN seat_matrix sm ON sm.college_id = ap.college_id AND sm.course_id = ap.course_id
    WHERE ap.application_id = ?
    ORDER BY ap.priority_order ASC
");
$prefsStmt->execute([$appId]);
$prefs = $prefsStmt->fetchAll();

$pageTitle = 'College & Course Preferences';
$activeNav = 'preferences';
include __DIR__ . '/../includes/header.php';
?>

<?php if (!$academic): ?>
    <div class="alert alert-warning small">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        Please enter your <a href="<?= e(url('student/academic_details.php')) ?>" class="alert-link">Plus Two Academic Marks</a> first so eligibility can be verified accurately.
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Add Preference Form -->
    <?php if (!$isLocked): ?>
    <div class="col-lg-5">
        <div class="cap-card p-4">
            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">
                <i class="bi bi-plus-circle me-2"></i>Add Preference (<?= count($prefs) ?> / <?= $maxPrefs ?>)
            </h6>
            <form method="post" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Select College *</label>
                    <select name="college_id" id="prefCollegeSelect" class="form-select" required>
                        <option value="">-- Choose Affiliated College --</option>
                        <?php foreach ($colleges as $cl): ?>
                            <option value="<?= (int)$cl['id'] ?>"><?= e($cl['name']) ?> (<?= e($cl['district']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Select Course *</label>
                    <select name="course_id" id="prefCourseSelect" class="form-select" required disabled>
                        <option value="">-- Select a college first --</option>
                    </select>
                    <div id="courseInfoBox" class="form-text mt-2"></div>
                </div>
                <button type="submit" class="btn btn-primary w-100" <?= count($prefs) >= $maxPrefs ? 'disabled' : '' ?>>
                    <i class="bi bi-plus-lg me-1"></i>Add to Preference List
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Selected Preferences List -->
    <div class="<?= $isLocked ? 'col-12' : 'col-lg-7' ?>">
        <div class="cap-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-list-ol me-2 text-primary"></i>Your Priority Order (Higher # = Higher Priority)</span>
                <span class="badge bg-primary-subtle text-primary"><?= count($prefs) ?> Selected</span>
            </div>
            <div class="table-responsive">
                <table class="table table-cap table-hover">
                    <thead>
                        <tr>
                            <th style="width:65px">Priority</th>
                            <th>College &amp; Course</th>
                            <th>CAP Seats</th>
                            <th>Eligibility</th>
                            <?php if (!$isLocked): ?><th class="text-end">Reorder / Remove</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($prefs)): ?>
                            <tr><td colspan="<?= $isLocked ? 4 : 5 ?>" class="text-center py-4 text-muted">No preferences added yet. Add your desired college &amp; course combinations.</td></tr>
                        <?php else: ?>
                            <?php foreach ($prefs as $idx => $p): ?>
                                <?php $elig = $academic ? check_course_eligibility($student, $academic, $p) : ['eligible' => true, 'reason' => 'Pending marks']; ?>
                                <tr>
                                    <td><span class="badge bg-primary fs-6">#<?= (int)$p['priority_order'] ?></span></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($p['course_name']) ?></div>
                                        <div class="small text-muted"><?= e($p['college_name']) ?> &bull; <?= e($p['district']) ?></div>
                                    </td>
                                    <td class="small"><strong><?= (int)$p['available_cap_seats'] ?></strong> / <?= (int)$p['cap_seats'] ?></td>
                                    <td>
                                        <?php if ($elig['eligible']): ?>
                                            <span class="badge bg-success-subtle text-success">Eligible</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger" title="<?= e($elig['reason']) ?>">Not Eligible</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if (!$isLocked): ?>
                                        <td class="text-end text-nowrap">
                                            <form method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="pref_id" value="<?= (int)$p['id'] ?>">
                                                <button type="submit" name="action" value="move_up" class="btn btn-sm btn-outline-secondary" <?= $idx === 0 ? 'disabled' : '' ?> title="Move Up"><i class="bi bi-arrow-up"></i></button>
                                                <button type="submit" name="action" value="move_down" class="btn btn-sm btn-outline-secondary" <?= $idx === count($prefs) - 1 ? 'disabled' : '' ?> title="Move Down"><i class="bi bi-arrow-down"></i></button>
                                                <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger" data-confirm="Remove this preference?"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top d-flex justify-content-between">
                <a href="<?= e(url('student/academic_details.php')) ?>" class="btn btn-sm btn-outline-secondary">&larr; Back</a>
                <a href="<?= e(url('student/documents.php')) ?>" class="btn btn-sm btn-primary">Next: Upload Documents &rarr;</a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const colSel = document.getElementById('prefCollegeSelect');
    const crsSel = document.getElementById('prefCourseSelect');
    const infoBox = document.getElementById('courseInfoBox');
    let loadedCourses = [];

    if (!colSel || !crsSel) return;

    colSel.addEventListener('change', async () => {
        const cid = colSel.value;
        infoBox.innerHTML = '';
        if (!cid) {
            crsSel.innerHTML = '<option value="">-- Select a college first --</option>';
            crsSel.disabled = true;
            return;
        }
        crsSel.innerHTML = '<option value="">Loading courses...</option>';
        crsSel.disabled = true;
        try {
            const data = await capFetch('<?= e(url('student/ajax_courses.php')) ?>?college_id=' + encodeURIComponent(cid));
            loadedCourses = data.courses || [];
            if (loadedCourses.length === 0) {
                crsSel.innerHTML = '<option value="">No active courses assigned</option>';
                return;
            }
            crsSel.innerHTML = '<option value="">-- Choose Course --</option>' + loadedCourses.map(c =>
                `<option value="${c.id}">${c.course_code} – ${c.name} (${c.available_cap_seats}/${c.cap_seats} CAP seats)${c.eligible ? '' : ' [Not Eligible]'}</option>`
            ).join('');
            crsSel.disabled = false;
        } catch (err) {
            crsSel.innerHTML = '<option value="">Error loading courses</option>';
        }
    });

    crsSel.addEventListener('change', () => {
        const c = loadedCourses.find(item => String(item.id) === String(crsSel.value));
        if (!c) {
            infoBox.innerHTML = '';
            return;
        }
        const badge = c.eligible
            ? '<span class="badge bg-success-subtle text-success me-1">Eligible</span>'
            : '<span class="badge bg-danger-subtle text-danger me-1">Ineligible</span>';
        infoBox.innerHTML = `${badge} <span>${c.reason} &bull; CAP Seats Available: <strong>${c.available_cap_seats}</strong> of ${c.cap_seats}</span>`;
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
