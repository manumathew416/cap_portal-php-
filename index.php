<?php
require_once __DIR__ . '/includes/auth_check.php';

$pdo = getDB();
$settings = get_settings();
$regOpen = is_registration_open($settings);

// Live portal statistics from MySQL
$stats = [
    'colleges' => (int)$pdo->query("SELECT COUNT(*) FROM colleges WHERE status = 'active'")->fetchColumn(),
    'courses'  => (int)$pdo->query("SELECT COUNT(*) FROM courses WHERE status = 'active'")->fetchColumn(),
    'capSeats' => (int)$pdo->query("SELECT COALESCE(SUM(cap_seats), 0) FROM seat_matrix")->fetchColumn(),
    'students' => (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn(),
];

// Latest public notifications
$publicNotifs = $pdo->query(
    "SELECT title, message, category, created_at
     FROM notifications
     WHERE is_public = 1
     ORDER BY created_at DESC
     LIMIT 6"
)->fetchAll();

// Sample colleges overview
$colleges = $pdo->query(
    "SELECT c.college_code, c.name, c.college_type, c.district, c.accreditation,
            COUNT(DISTINCT cc.course_id) AS course_count,
            COALESCE(SUM(sm.cap_seats), 0) AS cap_seats
     FROM colleges c
     LEFT JOIN college_courses cc ON cc.college_id = c.id AND cc.status = 'active'
     LEFT JOIN seat_matrix sm ON sm.college_id = c.id
     WHERE c.status = 'active'
     GROUP BY c.id
     ORDER BY c.name ASC
     LIMIT 8"
)->fetchAll();

$pageTitle = 'Home – Undergraduate Admissions';
$layoutMode = 'public';
include __DIR__ . '/includes/header.php';
?>

<!-- HERO SECTION -->
<section id="home" class="hero-section">
    <div class="container position-relative" style="z-index:2">
        <?php render_flashes(); ?>
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <div class="hero-badge mb-3">
                    <i class="bi bi-patch-check-fill"></i>
                    Academic Year <?= e($settings['academic_year']) ?> &bull; UG Admissions
                    <?php if ($regOpen): ?>
                        <span class="badge bg-success ms-1">Open</span>
                    <?php else: ?>
                        <span class="badge bg-danger ms-1">Closed</span>
                    <?php endif; ?>
                </div>
                <h1 class="display-5 fw-bold serif-heading mb-3">
                    Centralized Admission Portal (CAP)
                </h1>
                <p class="lead text-white-50 mb-4">
                    Official single-window online admission platform for Undergraduate Programmes in colleges affiliated to
                    <strong class="text-white">Mahatma Gandhi University, Kottayam</strong>. Apply once, rank your preferred colleges and courses, and track centralized merit allotment transparently.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <?php if ($regOpen): ?>
                        <a href="<?= e(url('auth/student_register.php')) ?>" class="btn btn-warning btn-lg fw-semibold px-4 shadow">
                            <i class="bi bi-person-plus-fill me-2"></i>New Student Registration
                        </a>
                    <?php else: ?>
                        <span class="btn btn-secondary btn-lg disabled px-4">Registration Closed</span>
                    <?php endif; ?>
                    <a href="<?= e(url('auth/student_login.php')) ?>" class="btn btn-outline-light btn-lg px-4">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Candidate Login
                    </a>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="hero-card">
                    <h5 class="fw-bold mb-1">Portal Access</h5>
                    <p class="text-muted small mb-3">Select your role to sign in to the MG University CAP system.</p>
                    <div class="d-grid gap-2 mb-4">
                        <a href="<?= e(url('auth/student_login.php')) ?>" class="btn btn-primary d-flex align-items-center justify-content-between py-2 px-3">
                            <span><i class="bi bi-person-badge me-2"></i>Student Portal</span>
                            <i class="bi bi-arrow-right"></i>
                        </a>
                        <a href="<?= e(url('auth/college_login.php')) ?>" class="btn btn-success d-flex align-items-center justify-content-between py-2 px-3">
                            <span><i class="bi bi-building me-2"></i>College Portal</span>
                            <i class="bi bi-arrow-right"></i>
                        </a>
                        <a href="<?= e(url('auth/admin_login.php')) ?>" class="btn btn-dark d-flex align-items-center justify-content-between py-2 px-3">
                            <span><i class="bi bi-shield-lock me-2"></i>Administrator Console</span>
                            <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                    <div class="row g-2 text-center border-top pt-3">
                        <div class="col-4">
                            <div class="fw-bold fs-4 text-primary"><?= number_format($stats['colleges']) ?></div>
                            <div class="small text-muted">Colleges</div>
                        </div>
                        <div class="col-4 border-start border-end">
                            <div class="fw-bold fs-4 text-success"><?= number_format($stats['courses']) ?></div>
                            <div class="small text-muted">Courses</div>
                        </div>
                        <div class="col-4">
                            <div class="fw-bold fs-4 text-dark"><?= number_format($stats['capSeats']) ?></div>
                            <div class="small text-muted">CAP Seats</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ABOUT CAP -->
<section id="about" class="py-5 bg-white">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-6">
                <span class="text-primary fw-semibold small text-uppercase">About the System</span>
                <h2 class="fw-bold mt-1 mb-3">Transparent Single-Window UG Admissions</h2>
                <p class="text-muted">
                    The Centralized Admission Portal (CAP) streamlines undergraduate admissions under Mahatma Gandhi University by bringing registration, academic verification, course-college option entry, merit ranking, seat allotment, and college admission confirmation onto one secure digital platform.
                </p>
                <div class="row g-3 mt-2">
                    <div class="col-sm-6">
                        <div class="d-flex gap-3">
                            <span class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-calculator"></i></span>
                            <div>
                                <h6 class="fw-bold mb-1">4-Subject Index Mark</h6>
                                <p class="small text-muted mb-0">Calculated from core 4 Plus Two subject percentage + approved grace marks.</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="d-flex gap-3">
                            <span class="stat-icon bg-success-subtle text-success"><i class="bi bi-pie-chart-fill"></i></span>
                            <div>
                                <h6 class="fw-bold mb-1">50% CAP Seat Pool</h6>
                                <p class="small text-muted mb-0">Strictly 50% of sanctioned seats per college &amp; course are allotted via CAP.</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="d-flex gap-3">
                            <span class="stat-icon bg-warning-subtle text-warning"><i class="bi bi-diagram-3-fill"></i></span>
                            <div>
                                <h6 class="fw-bold mb-1">Multi-Round Upgrades</h6>
                                <p class="small text-muted mb-0">Higher-preference upgrades enabled in Round 2+ until admission confirmation.</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="d-flex gap-3">
                            <span class="stat-icon bg-info-subtle text-info"><i class="bi bi-shield-check"></i></span>
                            <div>
                                <h6 class="fw-bold mb-1">Secure &amp; Verified</h6>
                                <p class="small text-muted mb-0">Role-based access, document verification, and atomic allotment transactions.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div id="dates" class="cap-card p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h5 class="fw-bold mb-0"><i class="bi bi-calendar-event text-primary me-2"></i>Important Dates &amp; Fee Details</h5>
                        <span class="badge bg-primary-subtle text-primary">AY <?= e($settings['academic_year']) ?></span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-borderless align-middle mb-3">
                            <tbody class="border-top">
                                <tr class="border-bottom">
                                    <td class="py-2 text-muted">Online Registration Window</td>
                                    <td class="py-2 text-end fw-semibold"><?= e(format_date($settings['registration_start_date'])) ?> &ndash; <?= e(format_date($settings['registration_end_date'])) ?></td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="py-2 text-muted">Application Submission Window</td>
                                    <td class="py-2 text-end fw-semibold"><?= e(format_date($settings['application_start_date'])) ?> &ndash; <?= e(format_date($settings['application_end_date'])) ?></td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="py-2 text-muted">Current Allotment Round</td>
                                    <td class="py-2 text-end fw-semibold">
                                        <?= (int)$settings['allotment_published_round'] > 0 ? 'Round ' . (int)$settings['allotment_published_round'] . ' Published' : ((int)$settings['current_round'] > 0 ? 'Round ' . (int)$settings['current_round'] . ' Processed' : 'Awaiting Round 1') ?>
                                    </td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="py-2 text-muted">Application Fee (General / Other)</td>
                                    <td class="py-2 text-end fw-semibold"><?= e(format_currency($settings['application_fee_general'])) ?></td>
                                </tr>
                                <tr>
                                    <td class="py-2 text-muted">Application Fee (SC / ST)</td>
                                    <td class="py-2 text-end fw-semibold text-success"><?= e(format_currency($settings['application_fee_scst'])) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="alert alert-light border small mb-0">
                        <i class="bi bi-info-circle text-primary me-1"></i>
                        Maximum grace mark cap: <strong><?= e(number_format((float)$settings['max_grace_marks'], 2)) ?></strong> points &bull;
                        Maximum preferences per candidate: <strong><?= (int)$settings['max_preferences'] ?></strong>.
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- NOTIFICATIONS & INSTRUCTIONS -->
<section id="notifications" class="py-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-7">
                <h3 class="fw-bold mb-3"><i class="bi bi-megaphone-fill text-warning me-2"></i>Admission Notifications</h3>
                <div class="d-flex flex-column gap-3">
                    <?php if (empty($publicNotifs)): ?>
                        <div class="cap-card p-4 empty-state">
                            <i class="bi bi-bell-slash"></i>
                            <p class="mb-0">No public notifications published yet.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($publicNotifs as $n): ?>
                            <div class="cap-card p-3">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <h6 class="fw-bold mb-0"><?= e($n['title']) ?></h6>
                                    <span class="badge bg-light text-muted border small"><?= e(format_date($n['created_at'])) ?></span>
                                </div>
                                <p class="small text-muted mb-0"><?= nl2br(e($n['message'])) ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-5" id="instructions">
                <h3 class="fw-bold mb-3"><i class="bi bi-list-check text-primary me-2"></i>How to Apply</h3>
                <div class="cap-card p-4">
                    <ol class="ps-3 mb-0 small d-flex flex-column gap-2 text-muted">
                        <li><strong class="text-dark">Register Online:</strong> Create a student account with your Plus Two board details to generate a unique CAP Application Number.</li>
                        <li><strong class="text-dark">Enter Personal &amp; Academic Marks:</strong> Provide Plus Two marks for Language 1, Language 2, and 4 core subjects. Only the 4 core subjects + grace marks determine your index mark.</li>
                        <li><strong class="text-dark">Select Preferences:</strong> Choose and prioritize your preferred colleges and UG courses (up to <?= (int)$settings['max_preferences'] ?>).</li>
                        <li><strong class="text-dark">Upload Documents:</strong> Upload Plus Two certificate, Mark Sheet, SSLC certificate, and applicable reservation/grace certificates (PDF/JPG/PNG, max 2 MB).</li>
                        <li><strong class="text-dark">Pay Application Fee &amp; Submit:</strong> Complete the simulated fee payment and lock your final application to generate your printable receipt.</li>
                        <li><strong class="text-dark">Track Allotment &amp; Confirm Admission:</strong> Download your Allotment Memo upon publication and report to the allotted college for confirmation.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- AFFILIATED COLLEGES -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-4 gap-2">
            <div>
                <span class="text-success fw-semibold small text-uppercase">Participating Institutions</span>
                <h3 class="fw-bold mb-0">Affiliated Colleges Under CAP</h3>
            </div>
            <span class="text-muted small">Showing <?= count($colleges) ?> active institutions</span>
        </div>
        <div class="row g-3">
            <?php foreach ($colleges as $cl): ?>
                <div class="col-md-6 col-lg-3">
                    <div class="cap-card p-3 h-100 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge bg-success-subtle text-success"><?= e($cl['college_code']) ?></span>
                            <span class="small text-muted"><?= e($cl['district']) ?></span>
                        </div>
                        <h6 class="fw-bold mb-1"><?= e($cl['name']) ?></h6>
                        <div class="small text-muted mb-3"><?= e($cl['college_type']) ?><?= $cl['accreditation'] ? ' &bull; ' . e($cl['accreditation']) : '' ?></div>
                        <div class="mt-auto pt-2 border-top d-flex justify-content-between small">
                            <span><strong><?= (int)$cl['course_count'] ?></strong> Courses</span>
                            <span class="text-primary"><strong><?= (int)$cl['cap_seats'] ?></strong> CAP Seats</span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
