<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_admin();
$pdo = getDB();

$tab = clean_input($_GET['tab'] ?? 'summary');
$validTabs = ['summary', 'students', 'colleges', 'courses', 'allotments'];
if (!in_array($tab, $validTabs, true)) $tab = 'summary';

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="mgu_cap_' . $tab . '_report_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');

    if ($tab === 'students') {
        fputcsv($out, ['Application No', 'Name', 'DOB', 'Gender', 'Category', 'Board', 'Email', 'Mobile', 'Index Mark', 'Payment', 'App Status']);
        $rows = $pdo->query("SELECT a.application_number, s.full_name, s.dob, s.gender, s.category, s.plus_two_board, s.email, s.mobile, a.index_mark_snapshot, a.payment_status, a.status FROM students s LEFT JOIN applications a ON a.student_id = s.id ORDER BY s.created_at DESC")->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as $r) fputcsv($out, $r);
    } elseif ($tab === 'colleges') {
        fputcsv($out, ['College Code', 'Name', 'Type', 'District', 'Total Seats', 'CAP Seats (50%)', 'Remaining Seats', 'Allotted', 'Confirmed', 'Available CAP']);
        $rows = $pdo->query("SELECT c.college_code, c.name, c.college_type, c.district, COALESCE(SUM(sm.total_seats),0), COALESCE(SUM(sm.cap_seats),0), COALESCE(SUM(sm.remaining_seats),0), COALESCE(SUM(sm.allotted_cap_seats),0), COALESCE(SUM(sm.confirmed_cap_seats),0), COALESCE(SUM(sm.available_cap_seats),0) FROM colleges c LEFT JOIN seat_matrix sm ON sm.college_id = c.id GROUP BY c.id ORDER BY c.name ASC")->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as $r) fputcsv($out, $r);
    } elseif ($tab === 'courses') {
        fputcsv($out, ['Course Code', 'Course Name', 'Stream', 'Colleges', 'CAP Seats', 'Preference Selections', 'Allotted']);
        $rows = $pdo->query("SELECT co.course_code, co.name, co.stream, (SELECT COUNT(*) FROM college_courses cc WHERE cc.course_id = co.id AND cc.status='active'), (SELECT COALESCE(SUM(sm.cap_seats),0) FROM seat_matrix sm WHERE sm.course_id = co.id), (SELECT COUNT(*) FROM application_preferences ap WHERE ap.course_id = co.id), (SELECT COUNT(*) FROM allotments al WHERE al.course_id = co.id AND al.status NOT IN ('cancelled','declined')) FROM courses co ORDER BY co.name ASC")->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as $r) fputcsv($out, $r);
    } else {
        fputcsv($out, ['Memo No', 'Round', 'Rank', 'Application No', 'Student', 'College', 'Course', 'Index Mark', 'Status']);
        $rows = $pdo->query("SELECT al.memo_number, al.round_number, al.merit_position, s.application_number, s.full_name, cl.name, co.name, al.index_mark, al.status FROM allotments al INNER JOIN students s ON s.id = al.student_id INNER JOIN colleges cl ON cl.id = al.college_id INNER JOIN courses co ON co.id = al.course_id ORDER BY al.merit_position ASC")->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as $r) fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

// Fetch report data
$summary = [
    'total_students'  => (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn(),
    'submitted_apps'  => (int)$pdo->query('SELECT COUNT(*) FROM applications WHERE is_submitted = 1')->fetchColumn(),
    'verified_apps'   => (int)$pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'verified'")->fetchColumn(),
    'paid_apps'       => (int)$pdo->query("SELECT COUNT(*) FROM applications WHERE payment_status = 'paid'")->fetchColumn(),
    'total_cap_seats' => (int)$pdo->query('SELECT COALESCE(SUM(cap_seats),0) FROM seat_matrix')->fetchColumn(),
    'total_allotted'  => (int)$pdo->query("SELECT COUNT(*) FROM allotments WHERE status NOT IN ('cancelled','declined')")->fetchColumn(),
    'total_confirmed' => (int)$pdo->query("SELECT COUNT(*) FROM admissions WHERE status = 'confirmed'")->fetchColumn(),
    'revenue'         => (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'success'")->fetchColumn(),
];

$pageTitle = 'Reports & Admission Statistics';
$activeNav = 'reports';
include __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <ul class="nav nav-pills gap-1">
        <li class="nav-item"><a class="nav-link <?= $tab === 'summary' ? 'active' : '' ?>" href="?tab=summary">Statistics</a></li>
        <li class="nav-item"><a class="nav-link <?= $tab === 'students' ? 'active' : '' ?>" href="?tab=students">Student Report</a></li>
        <li class="nav-item"><a class="nav-link <?= $tab === 'colleges' ? 'active' : '' ?>" href="?tab=colleges">College Report</a></li>
        <li class="nav-item"><a class="nav-link <?= $tab === 'courses' ? 'active' : '' ?>" href="?tab=courses">Course-Wise Report</a></li>
        <li class="nav-item"><a class="nav-link <?= $tab === 'allotments' ? 'active' : '' ?>" href="?tab=allotments">Allotment Report</a></li>
    </ul>
    <div class="d-flex gap-2">
        <?php if ($tab !== 'summary'): ?>
            <a href="?tab=<?= e($tab) ?>&export=csv" class="btn btn-sm btn-success"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV</a>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-outline-dark" data-print><i class="bi bi-printer me-1"></i>Print Report</button>
    </div>
</div>

<div class="cap-card p-4">
    <div class="d-none d-print-block mb-3 border-bottom pb-2">
        <h4 class="fw-bold mb-0"><?= e(UNIVERSITY_NAME) ?> &ndash; CAP Report (<?= e(ucfirst($tab)) ?>)</h4>
        <div class="small text-muted">Generated on <?= date('d M Y, h:i A') ?></div>
    </div>

    <?php if ($tab === 'summary'): ?>
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="small text-muted">Registered Students</div><div class="fs-3 fw-bold"><?= $summary['total_students'] ?></div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="small text-muted">Submitted Applications</div><div class="fs-3 fw-bold text-primary"><?= $summary['submitted_apps'] ?></div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="small text-muted">Verified Applications</div><div class="fs-3 fw-bold text-success"><?= $summary['verified_apps'] ?></div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="small text-muted">Paid Applications</div><div class="fs-3 fw-bold"><?= $summary['paid_apps'] ?></div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="small text-muted">Total CAP Seats (50%)</div><div class="fs-3 fw-bold"><?= $summary['total_cap_seats'] ?></div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="small text-muted">Active Allotments</div><div class="fs-3 fw-bold text-info"><?= $summary['total_allotted'] ?></div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="small text-muted">Confirmed Admissions</div><div class="fs-3 fw-bold text-success"><?= $summary['total_confirmed'] ?></div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="small text-muted">Simulated Fee Total</div><div class="fs-4 fw-bold text-dark"><?= e(format_currency($summary['revenue'])) ?></div></div></div>
        </div>
        <div class="row g-4">
            <div class="col-md-6">
                <h6 class="fw-bold mb-2">Board-wise Applicants</h6>
                <?php $boards = $pdo->query('SELECT plus_two_board, COUNT(*) AS cnt FROM students GROUP BY plus_two_board ORDER BY cnt DESC')->fetchAll(); ?>
                <table class="table table-sm table-bordered small">
                    <thead class="table-light"><tr><th>Board</th><th class="text-end">Candidates</th></tr></thead>
                    <tbody><?php if (!$boards): ?><tr><td colspan="2" class="text-center text-muted">No data</td></tr><?php endif; foreach ($boards as $b): ?><tr><td><?= e($b['plus_two_board']) ?></td><td class="text-end fw-semibold"><?= (int)$b['cnt'] ?></td></tr><?php endforeach; ?></tbody>
                </table>
            </div>
            <div class="col-md-6">
                <h6 class="fw-bold mb-2">Category-wise Applicants</h6>
                <?php $cats = $pdo->query('SELECT category, COUNT(*) AS cnt FROM students GROUP BY category ORDER BY cnt DESC')->fetchAll(); ?>
                <table class="table table-sm table-bordered small">
                    <thead class="table-light"><tr><th>Category</th><th class="text-end">Candidates</th></tr></thead>
                    <tbody><?php if (!$cats): ?><tr><td colspan="2" class="text-center text-muted">No data</td></tr><?php endif; foreach ($cats as $c): ?><tr><td><?= e($c['category']) ?></td><td class="text-end fw-semibold"><?= (int)$c['cnt'] ?></td></tr><?php endforeach; ?></tbody>
                </table>
            </div>
        </div>

    <?php elseif ($tab === 'students'): ?>
        <?php $rows = $pdo->query("SELECT a.application_number, s.full_name, s.category, s.plus_two_board, s.email, s.mobile, a.index_mark_snapshot, a.payment_status, a.status FROM students s LEFT JOIN applications a ON a.student_id = s.id ORDER BY a.index_mark_snapshot DESC")->fetchAll(); ?>
        <div class="table-responsive"><table class="table table-cap table-hover"><thead><tr><th>App No</th><th>Name</th><th>Category</th><th>Board</th><th>Contact</th><th>Index Mark</th><th>Payment</th><th>Status</th></tr></thead><tbody>
            <?php if (!$rows): ?><tr><td colspan="8" class="text-center py-4 text-muted">No students yet.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?><tr><td><code><?= e($r['application_number']) ?></code></td><td><?= e($r['full_name']) ?></td><td><?= e($r['category']) ?></td><td><?= e($r['plus_two_board']) ?></td><td class="small"><?= e($r['email']) ?><br><?= e($r['mobile']) ?></td><td><?= $r['index_mark_snapshot'] !== null ? number_format((float)$r['index_mark_snapshot'], 3) : '—' ?></td><td><?= status_badge($r['payment_status']) ?></td><td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>

    <?php elseif ($tab === 'colleges'): ?>
        <?php $rows = $pdo->query("SELECT c.college_code, c.name, c.college_type, c.district, COALESCE(SUM(sm.total_seats),0) AS tot, COALESCE(SUM(sm.cap_seats),0) AS cap, COALESCE(SUM(sm.remaining_seats),0) AS rem, COALESCE(SUM(sm.allotted_cap_seats),0) AS alloted, COALESCE(SUM(sm.confirmed_cap_seats),0) AS conf, COALESCE(SUM(sm.available_cap_seats),0) AS avail FROM colleges c LEFT JOIN seat_matrix sm ON sm.college_id = c.id GROUP BY c.id ORDER BY c.name ASC")->fetchAll(); ?>
        <div class="table-responsive"><table class="table table-cap table-hover"><thead><tr><th>Code</th><th>College</th><th>Type</th><th>District</th><th class="text-center">Total</th><th class="text-center">CAP (50%)</th><th class="text-center">Remaining</th><th class="text-center">Allotted</th><th class="text-center">Confirmed</th><th class="text-center">Available</th></tr></thead><tbody>
            <?php foreach ($rows as $r): ?><tr><td><code><?= e($r['college_code']) ?></code></td><td class="fw-semibold"><?= e($r['name']) ?></td><td><?= e($r['college_type']) ?></td><td><?= e($r['district']) ?></td><td class="text-center"><?= (int)$r['tot'] ?></td><td class="text-center text-primary fw-bold"><?= (int)$r['cap'] ?></td><td class="text-center"><?= (int)$r['rem'] ?></td><td class="text-center"><?= (int)$r['alloted'] ?></td><td class="text-center text-success fw-bold"><?= (int)$r['conf'] ?></td><td class="text-center"><?= (int)$r['avail'] ?></td></tr><?php endforeach; ?>
        </tbody></table></div>

    <?php elseif ($tab === 'courses'): ?>
        <?php $rows = $pdo->query("SELECT co.course_code, co.name, co.stream, (SELECT COUNT(*) FROM college_courses cc WHERE cc.course_id = co.id AND cc.status='active') AS clgs, (SELECT COALESCE(SUM(sm.cap_seats),0) FROM seat_matrix sm WHERE sm.course_id = co.id) AS cap, (SELECT COUNT(*) FROM application_preferences ap WHERE ap.course_id = co.id) AS prefs, (SELECT COUNT(*) FROM allotments al WHERE al.course_id = co.id AND al.status NOT IN ('cancelled','declined')) AS allotted FROM courses co ORDER BY prefs DESC, co.name ASC")->fetchAll(); ?>
        <div class="table-responsive"><table class="table table-cap table-hover"><thead><tr><th>Code</th><th>Course Name</th><th>Stream</th><th class="text-center">Colleges</th><th class="text-center">CAP Seats</th><th class="text-center">Applications (Prefs)</th><th class="text-center">Allotted</th></tr></thead><tbody>
            <?php foreach ($rows as $r): ?><tr><td><code><?= e($r['course_code']) ?></code></td><td class="fw-semibold"><?= e($r['name']) ?></td><td><?= e($r['stream']) ?></td><td class="text-center"><?= (int)$r['clgs'] ?></td><td class="text-center"><?= (int)$r['cap'] ?></td><td class="text-center fw-bold text-primary"><?= (int)$r['prefs'] ?></td><td class="text-center text-success fw-bold"><?= (int)$r['allotted'] ?></td></tr><?php endforeach; ?>
        </tbody></table></div>

    <?php elseif ($tab === 'allotments'): ?>
        <?php $rows = $pdo->query("SELECT al.*, s.application_number, s.full_name, cl.name AS college_name, co.name AS course_name FROM allotments al INNER JOIN students s ON s.id = al.student_id INNER JOIN colleges cl ON cl.id = al.college_id INNER JOIN courses co ON co.id = al.course_id ORDER BY al.merit_position ASC")->fetchAll(); ?>
        <div class="table-responsive"><table class="table table-cap table-hover"><thead><tr><th>Memo</th><th>Round</th><th>Rank</th><th>Candidate</th><th>College</th><th>Course</th><th>Index Mark</th><th>Status</th></tr></thead><tbody>
            <?php if (!$rows): ?><tr><td colspan="8" class="text-center py-4 text-muted">No allotments generated yet.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?><tr><td><code><?= e($r['memo_number']) ?></code></td><td>R<?= (int)$r['round_number'] ?></td><td>#<?= (int)$r['merit_position'] ?></td><td><?= e($r['full_name']) ?> <small class="text-muted">(<?= e($r['application_number']) ?>)</small></td><td><?= e($r['college_name']) ?></td><td><?= e($r['course_name']) ?></td><td class="fw-bold"><?= number_format((float)$r['index_mark'], 3) ?></td><td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
