<?php
/**
 * Shared Footer & JavaScript Loader
 */
$layoutMode = $layoutMode ?? (is_logged_in() ? 'dashboard' : 'public');
?>
<?php if ($layoutMode === 'dashboard'): ?>
        </main>
        <footer class="cap-footer">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted">
                <span>&copy; <?= date('Y') ?> <?= e(UNIVERSITY_NAME) ?> &mdash; Centralized Admission Portal (CAP)</span>
                <span>Core PHP &bull; MySQL &bull; Bootstrap 5</span>
            </div>
        </footer>
    </div><!-- /.cap-main -->
</div><!-- /.cap-shell -->
<?php elseif ($layoutMode === 'auth'): ?>
    </div><!-- /.container -->
</main>
<footer class="public-footer py-3 text-center small text-white-50">
    &copy; <?= date('Y') ?> <?= e(UNIVERSITY_NAME) ?> &mdash; CAP Admission Portal. All rights reserved.
</footer>
<?php else: ?>
<footer class="public-footer pt-5 pb-4">
    <div class="container">
        <div class="row g-4 pb-4 border-bottom border-light border-opacity-10">
            <div class="col-lg-5">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="brand-emblem"><i class="bi bi-mortarboard-fill"></i></span>
                    <span class="fw-bold text-white fs-5">MG University CAP</span>
                </div>
                <p class="small text-white-50 mb-0">
                    Centralized Admission Portal for Undergraduate Programmes under Mahatma Gandhi University,
                    Priyadarsini Hills P.O., Kottayam, Kerala &ndash; 686560.
                </p>
            </div>
            <div class="col-6 col-lg-3">
                <h6 class="text-white fw-semibold mb-3">Quick Links</h6>
                <ul class="list-unstyled small footer-links">
                    <li><a href="<?= e(url('index.php#about')) ?>">About CAP</a></li>
                    <li><a href="<?= e(url('index.php#dates')) ?>">Important Dates</a></li>
                    <li><a href="<?= e(url('index.php#notifications')) ?>">Notifications</a></li>
                    <li><a href="<?= e(url('index.php#instructions')) ?>">Instructions</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-4">
                <h6 class="text-white fw-semibold mb-3">Portal Access</h6>
                <ul class="list-unstyled small footer-links">
                    <li><a href="<?= e(url('auth/student_register.php')) ?>">New Student Registration</a></li>
                    <li><a href="<?= e(url('auth/student_login.php')) ?>">Student Candidate Login</a></li>
                    <li><a href="<?= e(url('auth/college_login.php')) ?>">Affiliated College Login</a></li>
                    <li><a href="<?= e(url('auth/admin_login.php')) ?>">Administrator Login</a></li>
                </ul>
            </div>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center pt-3 small text-white-50">
            <span>&copy; <?= date('Y') ?> <?= e(UNIVERSITY_NAME) ?>. Development Edition.</span>
            <span>Simulated payment mode enabled for testing &amp; demonstration.</span>
        </div>
    </div>
</footer>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
