<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/allotment_engine.php';
$admin = require_admin();
$pdo = getDB();
$settings = get_settings(true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = clean_input($_POST['action'] ?? '');

    if ($action === 'recalculate_merit') {
        $count = recalculate_merit_list($pdo);
        set_flash('success', "Index marks recalculated and merit list ranked for {$count} submitted & paid candidate(s).");
    } elseif ($action === 'run_allotment') {
        $roundNo = (int)($_POST['round_number'] ?? ((int)$settings['current_round'] + 1));
        $result = run_allotment_round($pdo, $roundNo, $admin['id']);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
    } elseif ($action === 'publish_round') {
        $roundNo = (int)($_POST['round_number'] ?? 0);
        $result = publish_allotment_round($pdo, $roundNo, $admin['id']);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
    }
    redirect('admin/allotments/index.php');
}

$settings = get_settings(true);
$nextRound = (int)$settings['current_round'] + 1;

// Merit list
$meritList = fetch_merit_candidates($pdo);

// Round summary
$rounds = $pdo->query("
    SELECT round_number,
           COUNT(*) AS total,
           SUM(action_type = 'fresh_allotment') AS fresh_count,
           SUM(action_type = 'upgraded') AS upgraded_count,
           SUM(action_type = 'retained') AS retained_count,
           MAX(is_published) AS is_published,
           MIN(created_at) AS run_at
    FROM allotment_history
    GROUP BY round_number
    ORDER BY round_number DESC
")->fetchAll();

$selectedRound = (int)($_GET['round'] ?? ($settings['current_round'] ?: 0));
$historyRows = [];
if ($selectedRound > 0) {
    $hStmt = $pdo->prepare("
        SELECT ah.*, s.full_name, s.application_number, s.category,
               cl.name AS college_name, co.name AS course_name,
               pcl.name AS prev_college_name, pco.name AS prev_course_name
        FROM allotment_history ah
        INNER JOIN students s ON s.id = ah.student_id
        INNER JOIN colleges cl ON cl.id = ah.college_id
        INNER JOIN courses co ON co.id = ah.course_id
        LEFT JOIN colleges pcl ON pcl.id = ah.previous_college_id
        LEFT JOIN courses pco ON pco.id = ah.previous_course_id
        WHERE ah.round_number = ?
        ORDER BY ah.merit_position ASC
    ");
    $hStmt->execute([$selectedRound]);
    $historyRows = $hStmt->fetchAll();
}

$pageTitle = 'Centralized Allotment Engine';
$activeNav = 'allotments';
include __DIR__ . '/../../includes/header.php';
?>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="cap-card p-4 h-100">
            <h5 class="fw-bold mb-2"><i class="bi bi-diagram-3-fill text-primary me-2"></i>Run Allotment Round</h5>
            <p class="small text-muted mb-3">
                Processes all submitted &amp; paid applications atomically inside a database transaction. Ranks strictly by <strong>Index Mark</strong> (tie-breakers: core %, older DOB, total marks, submission time), checks eligibility and 50% CAP seat availability, and allows <strong>higher-preference upgrades</strong> for unconfirmed candidates.
            </p>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <form method="post" class="d-inline" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="recalculate_merit">
                    <button type="submit" class="btn btn-outline-primary">
                        <i class="bi bi-calculator me-1"></i>Generate / Refresh Merit List
                    </button>
                </form>

                <?php if ($nextRound <= (int)$settings['max_rounds']): ?>
                    <form method="post" class="d-inline" data-loading>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="run_allotment">
                        <input type="hidden" name="round_number" value="<?= $nextRound ?>">
                        <button type="submit" class="btn btn-dark" data-confirm="Execute Centralized Allotment Round <?= $nextRound ?> now? This will update CAP seat counts inside a database transaction.">
                            <i class="bi bi-play-circle-fill me-1"></i>Execute Round <?= $nextRound ?> Allotment
                        </button>
                    </form>
                <?php else: ?>
                    <span class="badge bg-secondary py-2 px-3">Maximum rounds (<?= (int)$settings['max_rounds'] ?>) reached</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="cap-card p-4 h-100">
            <h6 class="fw-bold mb-3"><i class="bi bi-broadcast text-success me-2"></i>Processed Rounds</h6>
            <?php if (empty($rounds)): ?>
                <p class="small text-muted mb-0">No allotment rounds have been executed yet.</p>
            <?php else: ?>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($rounds as $rd): ?>
                        <div class="border rounded p-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="small">
                                <a href="?round=<?= (int)$rd['round_number'] ?>" class="fw-bold text-decoration-none">Round <?= (int)$rd['round_number'] ?></a>
                                <div class="text-muted">F: <?= (int)$rd['fresh_count'] ?> &bull; U: <?= (int)$rd['upgraded_count'] ?> &bull; R: <?= (int)$rd['retained_count'] ?></div>
                            </div>
                            <div>
                                <?php if ($rd['is_published']): ?>
                                    <span class="badge bg-success">Published</span>
                                <?php else: ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="publish_round">
                                        <input type="hidden" name="round_number" value="<?= (int)$rd['round_number'] ?>">
                                        <button type="submit" class="btn btn-sm btn-success" data-confirm="Publish Round <?= (int)$rd['round_number'] ?> results and notify all students?">Publish</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Round History Table -->
<?php if ($selectedRound > 0): ?>
<div class="cap-card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clock-history me-2 text-primary"></i>Allotment History &ndash; Round <?= $selectedRound ?> (<?= count($historyRows) ?>)</span>
        <input type="text" class="form-control form-control-sm w-auto" placeholder="Quick filter..." data-table-filter="#historyTable">
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover" id="historyTable">
            <thead>
                <tr>
                    <th>Rank</th>
                    <th>Application No.</th>
                    <th>Candidate</th>
                    <th>Index Mark</th>
                    <th>Allotted College &amp; Course</th>
                    <th>Pref #</th>
                    <th>Action</th>
                    <th>Memo No.</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($historyRows)): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">No records in Round <?= $selectedRound ?>.</td></tr>
                <?php else: ?>
                    <?php foreach ($historyRows as $hr): ?>
                        <tr>
                            <td class="fw-bold">#<?= (int)$hr['merit_position'] ?></td>
                            <td><code><?= e($hr['application_number']) ?></code></td>
                            <td><?= e($hr['full_name']) ?> <span class="small text-muted">(<?= e($hr['category']) ?>)</span></td>
                            <td class="fw-semibold text-primary"><?= number_format((float)$hr['index_mark'], 3) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($hr['course_name']) ?></div>
                                <div class="small text-muted"><?= e($hr['college_name']) ?></div>
                            </td>
                            <td>#<?= (int)$hr['preference_order'] ?></td>
                            <td><?= status_badge($hr['action_type']) ?></td>
                            <td class="small"><code><?= e($hr['memo_number']) ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Merit List Preview -->
<div class="cap-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-trophy-fill me-2 text-warning"></i>Eligible Merit List (<?= count($meritList) ?> candidates)</span>
        <input type="text" class="form-control form-control-sm w-auto" placeholder="Search candidate..." data-table-filter="#meritTable">
    </div>
    <div class="table-responsive">
        <table class="table table-cap table-hover" id="meritTable">
            <thead>
                <tr>
                    <th>Rank</th>
                    <th>Application No.</th>
                    <th>Candidate</th>
                    <th>Board / Category</th>
                    <th>Core %</th>
                    <th>Grace</th>
                    <th>Index Mark</th>
                    <th>DOB</th>
                    <th>Total Marks</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($meritList)): ?>
                    <tr><td colspan="9" class="text-center py-4 text-muted">No submitted &amp; paid applications available yet.</td></tr>
                <?php else: ?>
                    <?php $rank = 1; foreach ($meritList as $mc): ?>
                        <?php $grace = $mc['grace_verified'] ? $mc['grace_marks_approved'] : $mc['grace_marks_claimed']; ?>
                        <tr>
                            <td class="fw-bold"><?= $rank++ ?></td>
                            <td><code><?= e($mc['application_number']) ?></code></td>
                            <td class="fw-semibold"><?= e($mc['full_name']) ?></td>
                            <td class="small"><?= e($mc['plus_two_board']) ?> / <?= e($mc['category']) ?></td>
                            <td><?= number_format((float)$mc['core_percentage'], 3) ?>%</td>
                            <td><?= number_format((float)$grace, 2) ?></td>
                            <td class="fw-bold text-primary"><?= number_format((float)$mc['index_mark'], 3) ?></td>
                            <td class="small"><?= e(format_date($mc['dob'])) ?></td>
                            <td class="small"><?= e($mc['total_marks']) ?> / <?= e($mc['total_max_marks']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
