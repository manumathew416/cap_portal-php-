<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_admin();

$pdo = getDB();
$settings = get_settings();

$stats = [
    'students'      => (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn(),
    'colleges'      => (int)$pdo->query("SELECT COUNT(*) FROM colleges WHERE status = 'active'")->fetchColumn(),
    'courses'       => (int)$pdo->query("SELECT COUNT(*) FROM courses WHERE status = 'active'")->fetchColumn(),
    'applications'  => (int)$pdo->query('SELECT COUNT(*) FROM applications')->fetchColumn(),
    'submitted'     => (int)$pdo->query('SELECT COUNT(*) FROM applications WHERE is_submitted = 1')->fetchColumn(),
    'allotments'    => (int)$pdo->query("SELECT COUNT(*) FROM allotments WHERE status NOT IN ('cancelled','declined')")->fetchColumn(),
    'confirmed'     => (int)$pdo->query("SELECT COUNT(*) FROM admissions WHERE status = 'confirmed'")->fetchColumn(),
    'cap_total'     => (int)$pdo->query('SELECT COALESCE(SUM(cap_seats), 0) FROM seat_matrix')->fetchColumn(),
    'cap_available' => (int)$pdo->query('SELECT COALESCE(SUM(available_cap_seats), 0) FROM seat_matrix')->fetchColumn(),
    'paid_fees'     => (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'success'")->fetchColumn(),
];

$recentApps = $pdo->query("
    SELECT a.id, a.application_number, a.status, a.payment_status, a.is_submitted,
           a.index_mark_snapshot, a.submitted_at, a.created_at,
           s.full_name, s.category, s.plus_two_board
    FROM applications a
    INNER JOIN students s ON s.id = a.student_id
    ORDER BY a.updated_at DESC
    LIMIT 8
")->fetchAll();

$catStats = $pdo->query("
    SELECT category, COUNT(*) AS total
    FROM students
    GROUP BY category
    ORDER BY total DESC
")->fetchAll();

$roundStats = $pdo->query("
    SELECT round_number,
           COUNT(*) AS total,
           SUM(action_type = 'fresh_allotment') AS fresh,
           SUM(action_type = 'upgraded') AS upgraded,
           SUM(action_type = 'retained') AS retained,
           MAX(is_published) AS is_published
    FROM allotment_history
    GROUP BY round_number
    ORDER BY round_number DESC
")->fetchAll();

$pageTitle = 'Administrator Dashboard';
$activeNav = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>

<!-- Status Banner -->
<div class="cap-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex flex-wrap align-items-center gap-3">
        <span class="badge <?= is_registration_open($settings) ? 'bg-success' : 'bg-danger' ?> px-3 py-2">
            <i class="bi bi-door-open me-1"></i>Registration: <?= is_registration_open($settings) ? 'OPEN' : 'CLOSED' ?>
        </span>
        <span class="small text-muted">
            Current Round: <strong class="text-dark"><?= (int)$settings['current_round'] ?> / <?= (int)$settings['max_rounds'] ?></strong>
        </span>
        <span class="small text-muted">
            Published Round: <strong class="text-dark"><?= (int)$settings['allotment_published_round'] > 0 ? 'Round ' . (int)$settings['allotment_published_round'] : 'None' ?></strong>
        </span>
        <span class="small text-muted">
            Simulated Fee Collected: <strong class="text-success"><?= e(format_currency($stats['paid_fees'])) ?></strong>
        </span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('admin/settings.php')) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-sliders me-1"></i>Settings</a>
        <a href="<?= e(url('admin/allotments/index.php')) ?>" class="btn btn-sm btn-dark"><i class="bi bi-diagram-3 me-1"></i>Run Allotment</a>
    </div>
</div>

<!-- KPI Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Registered Students</div>
                <div class="stat-value"><?= number_format($stats['students']) ?></div>
            </div>
            <span class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-people-fill"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Active Colleges</div>
                <div class="stat-value"><?= number_format($stats['colleges']) ?></div>
            </div>
            <span class="stat-icon bg-success-subtle text-success"><i class="bi bi-buildings-fill"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Active Courses</div>
                <div class="stat-value"><?= number_format($stats['courses']) ?></div>
            </div>
            <span class="stat-icon bg-info-subtle text-info"><i class="bi bi-book-half"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Submitted / Total Apps</div>
                <div class="stat-value"><?= number_format($stats['submitted']) ?> <span class="fs-6 text-muted fw-normal">/ <?= number_format($stats['applications']) ?></span></div>
            </div>
            <span class="stat-icon bg-warning-subtle text-warning"><i class="bi bi-file-earmark-check-fill"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Active Allotments</div>
                <div class="stat-value"><?= number_format($stats['allotments']) ?></div>
            </div>
            <span class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-award-fill"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Confirmed Admissions</div>
                <div class="stat-value text-success"><?= number_format($stats['confirmed']) ?></div>
            </div>
            <span class="stat-icon bg-success-subtle text-success"><i class="bi bi-patch-check-fill"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Total CAP Seats (50%)</div>
                <div class="stat-value"><?= number_format($stats['cap_total']) ?></div>
            </div>
            <span class="stat-icon bg-dark-subtle text-dark"><i class="bi bi-grid-3x3-gap-fill"></i></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Available CAP Seats</div>
                <div class="stat-value text-primary"><?= number_format($stats['cap_available']) ?></div>
            </div>
            <span class="stat-icon bg-info-subtle text-info"><i class="bi bi-check2-square"></i></span>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Recent Applications -->
    <div class="col-lg-8">
        <div class="cap-card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-clock-history me-2 text-primary"></i>Recent Applications</span>
                <a href="<?= e(url('admin/applications/index.php')) ?>" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-cap table-hover">
                    <thead>
                        <tr>
                            <th>Application No.</th>
                            <th>Student</th>
                            <th>Category</th>
                            <th>Index Mark</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentApps)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    No student applications submitted yet. Registered applicants will appear here.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentApps as $app): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($app['application_number']) ?></td>
                                    <td>
                                        <div><?= e($app['full_name']) ?></div>
                                        <div class="small text-muted"><?= e($app['plus_two_board']) ?></div>
                                    </td>
                                    <td><?= e($app['category']) ?></td>
                                    <td><?= $app['index_mark_snapshot'] !== null ? number_format((float)$app['index_mark_snapshot'], 3) : '—' ?></td>
                                    <td><?= status_badge($app['payment_status']) ?></td>
                                    <td><?= status_badge($app['status']) ?></td>
                                    <td class="text-end">
                                        <a href="<?= e(url('admin/applications/view.php?id=' . (int)$app['id'])) ?>" class="btn btn-sm btn-light">Review</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Admission Statistics -->
    <div class="col-lg-4 d-flex flex-column gap-4">
        <div class="cap-card">
            <div class="card-header"><i class="bi bi-pie-chart-fill me-2 text-success"></i>Applicants by Category</div>
            <div class="p-3">
                <?php if (empty($catStats)): ?>
                    <p class="small text-muted mb-0 text-center py-2">No student records yet.</p>
                <?php else: ?>
                    <?php $totalStu = max(1, $stats['students']); ?>
                    <?php foreach ($catStats as $cs): ?>
                        <?php $pct = round(($cs['total'] / $totalStu) * 100, 1); ?>
                        <div class="mb-2">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="fw-semibold"><?= e($cs['category']) ?></span>
                                <span><?= (int)$cs['total'] ?> (<?= $pct ?>%)</span>
                            </div>
                            <div class="progress" style="height:7px">
                                <div class="progress-bar bg-primary" style="width:<?= $pct ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="cap-card">
            <div class="card-header"><i class="bi bi-layers-fill me-2 text-warning"></i>Allotment Rounds Summary</div>
            <div class="p-3">
                <?php if (empty($roundStats)): ?>
                    <p class="small text-muted mb-0 text-center py-2">No allotment rounds executed yet.</p>
                <?php else: ?>
                    <?php foreach ($roundStats as $rs): ?>
                        <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                            <div>
                                <div class="fw-semibold small">Round <?= (int)$rs['round_number'] ?></div>
                                <div class="text-muted" style="font-size:0.75rem">
                                    Fresh: <?= (int)$rs['fresh'] ?> &bull; Upgraded: <?= (int)$rs['upgraded'] ?> &bull; Retained: <?= (int)$rs['retained'] ?>
                                </div>
                            </div>
                            <span class="badge <?= $rs['is_published'] ? 'bg-success' : 'bg-warning text-dark' ?>">
                                <?= $rs['is_published'] ? 'Published' : 'Draft' ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
