<?php
/**
 * Centralized Admission Portal (CAP) – MG University
 * Core Reusable Helpers, Security Utilities & Database Helpers
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/index_calculator.php';

/**
 * Escapes output safely for HTML context (XSS prevention).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Returns a clean application URL relative to BASE_URL.
 */
function url(string $path = ''): string
{
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

/**
 * Redirects safely to an internal path or absolute URL.
 */
function redirect(string $path): never
{
    $target = (str_starts_with($path, 'http://') || str_starts_with($path, 'https://'))
        ? $path
        : url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Stores a flash message in the session.
 */
function set_flash(string $type, string $message): void
{
    if (!in_array($type, ['success', 'danger', 'warning', 'info'], true)) {
        $type = 'info';
    }
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

/**
 * Retrieves and clears all queued flash messages.
 *
 * @return array<int, array{type: string, message: string}>
 */
function get_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);

    // Backward-compatibility for timeout flash
    if (!empty($_SESSION['flash_warning'])) {
        $flashes[] = ['type' => 'warning', 'message' => $_SESSION['flash_warning']];
        unset($_SESSION['flash_warning']);
    }

    return $flashes;
}

/**
 * Renders Bootstrap 5 dismissible flash alerts.
 */
function render_flashes(): void
{
    foreach (get_flashes() as $flash) {
        $icon = match ($flash['type']) {
            'success' => 'bi-check-circle-fill',
            'danger'  => 'bi-exclamation-triangle-fill',
            'warning' => 'bi-exclamation-circle-fill',
            default   => 'bi-info-circle-fill',
        };
        echo '<div class="alert alert-' . e($flash['type']) . ' alert-dismissible fade show d-flex align-items-center shadow-sm" role="alert">';
        echo '<i class="bi ' . $icon . ' me-2 fs-5"></i>';
        echo '<div>' . e($flash['message']) . '</div>';
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        echo '</div>';
    }
}

/**
 * Generates or retrieves the session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Returns a hidden HTML input element carrying the CSRF token.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verifies the submitted CSRF token using constant-time comparison.
 */
function verify_csrf(?string $token = null): bool
{
    $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = $_SESSION['csrf_token'] ?? '';
    return ($expected !== '' && is_string($submitted) && hash_equals($expected, $submitted));
}

/**
 * Enforces CSRF check for POST requests; aborts with 403 on mismatch.
 */
function require_csrf(): void
{
    if (!verify_csrf()) {
        if (is_ajax_request()) {
            json_response(['success' => false, 'message' => 'Invalid or expired security token. Please refresh the page.'], 403);
        }
        set_flash('danger', 'Security validation failed (invalid CSRF token). Please try again.');
        $ref = $_SERVER['HTTP_REFERER'] ?? url('index.php');
        header('Location: ' . $ref);
        exit;
    }
}

/**
 * Detects whether the current request is an AJAX / fetch JSON request.
 */
function is_ajax_request(): bool
{
    $xhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    $accept = strtolower($_SERVER['HTTP_ACCEPT'] ?? '');
    return ($xhr === 'xmlhttprequest') || str_contains($accept, 'application/json');
}

/**
 * Sends a clean JSON response and terminates.
 */
function json_response(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Trims and sanitizes string input (without double-encoding for DB storage).
 */
function clean_input(mixed $value): string
{
    return trim(str_replace("\0", '', (string)($value ?? '')));
}

/**
 * Loads global admission settings from DB (cached per request).
 */
function get_settings(bool $refresh = false): array
{
    static $settings = null;
    if ($settings !== null && !$refresh) {
        return $settings;
    }
    $pdo = getDB();
    $stmt = $pdo->query('SELECT * FROM admission_settings ORDER BY id ASC LIMIT 1');
    $row = $stmt->fetch();
    if (!$row) {
        $row = [
            'id'                          => 1,
            'academic_year'               => date('Y') . '-' . substr((string)(date('Y') + 1), -2),
            'portal_title'                => 'Centralized Admission Portal (CAP) – MG University',
            'registration_open'           => 1,
            'registration_start_date'     => date('Y-m-d'),
            'registration_end_date'       => date('Y-m-d', strtotime('+30 days')),
            'application_start_date'      => date('Y-m-d'),
            'application_end_date'        => date('Y-m-d', strtotime('+35 days')),
            'allow_edit_after_submission' => 0,
            'current_round'               => 0,
            'max_rounds'                  => 4,
            'max_preferences'             => 10,
            'application_fee_general'     => 450.00,
            'application_fee_scst'        => 200.00,
            'max_grace_marks'             => 15.00,
            'cap_seat_percentage'         => 50.00,
            'allotment_published_round'   => 0,
            'admission_instructions'      => 'Report to the allotted college with original certificates and allotment memo before the deadline.',
        ];
    }
    $settings = $row;
    return $settings;
}

/**
 * Determines whether student registration is currently open based on flag and dates.
 */
function is_registration_open(?array $settings = null): bool
{
    $s = $settings ?? get_settings();
    if (empty($s['registration_open'])) {
        return false;
    }
    $today = date('Y-m-d');
    if (!empty($s['registration_start_date']) && $today < $s['registration_start_date']) {
        return false;
    }
    if (!empty($s['registration_end_date']) && $today > $s['registration_end_date']) {
        return false;
    }
    return true;
}

/**
 * Determines whether application submission is currently open.
 */
function is_submission_open(?array $settings = null): bool
{
    $s = $settings ?? get_settings();
    $today = date('Y-m-d');
    if (!empty($s['application_start_date']) && $today < $s['application_start_date']) {
        return false;
    }
    if (!empty($s['application_end_date']) && $today > $s['application_end_date']) {
        return false;
    }
    return true;
}

/**
 * Computes applicable application fee based on student category (flat fee with SC/ST concession).
 *
 * @return array{amount: float, fee_category: string}
 */
function get_application_fee(string $category, ?array $settings = null): array
{
    $s = $settings ?? get_settings();
    $cat = strtoupper(trim($category));
    if (in_array($cat, ['SC', 'ST'], true)) {
        return [
            'amount'       => (float)($s['application_fee_scst'] ?? 200.00),
            'fee_category' => $cat . ' (Concessional)',
        ];
    }
    return [
        'amount'       => (float)($s['application_fee_general'] ?? 450.00),
        'fee_category' => 'General / Other',
    ];
}

/**
 * Computes the 50% CAP seat split from total seats.
 * Always guarantees cap_seats + remaining_seats === total_seats.
 *
 * @return array{cap_seats: int, remaining_seats: int}
 */
function calculate_cap_split(int $totalSeats, ?float $capPercentage = null): array
{
    $totalSeats = max(0, $totalSeats);
    if ($capPercentage === null) {
        $s = get_settings();
        $capPercentage = (float)($s['cap_seat_percentage'] ?? 50.0);
    }
    $capPercentage = max(0.0, min(100.0, $capPercentage));
    $capSeats = (int)floor(($totalSeats * $capPercentage) / 100);
    $remainingSeats = $totalSeats - $capSeats;
    return [
        'cap_seats'       => $capSeats,
        'remaining_seats' => $remainingSeats,
    ];
}

/**
 * Generates a unique sequential application number (e.g. MGU26CAP00001).
 */
function generate_application_number(PDO $pdo): string
{
    $year = date('y');
    $prefix = 'MGU' . $year . 'CAP';
    $stmt = $pdo->prepare('SELECT application_number FROM students WHERE application_number LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();
    $seq = 1;
    if ($last && preg_match('/(\d{5})$/', $last, $m)) {
        $seq = ((int)$m[1]) + 1;
    }
    do {
        $candidate = sprintf('%s%05d', $prefix, $seq);
        $chk = $pdo->prepare('SELECT COUNT(*) FROM students WHERE application_number = ?');
        $chk->execute([$candidate]);
        if ((int)$chk->fetchColumn() === 0) {
            return $candidate;
        }
        $seq++;
    } while ($seq < 999999);

    return $prefix . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
}

/**
 * Generates a unique college login ID / code (e.g. MGUCLG101).
 */
function generate_college_code(PDO $pdo): string
{
    $prefix = 'MGUCLG';
    $stmt = $pdo->query("SELECT college_code FROM colleges WHERE college_code LIKE 'MGUCLG%' ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetchColumn();
    $seq = 101;
    if ($last && preg_match('/(\d+)$/', $last, $m)) {
        $seq = max(101, ((int)$m[1]) + 1);
    }
    do {
        $code = $prefix . $seq;
        $chk = $pdo->prepare('SELECT COUNT(*) FROM colleges WHERE college_code = ?');
        $chk->execute([$code]);
        if ((int)$chk->fetchColumn() === 0) {
            return $code;
        }
        $seq++;
    } while (true);
}

/**
 * Generates a strong readable random password for newly provisioned college accounts.
 */
function generate_random_password(int $length = 10): string
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnopqrstuvwxyz';
    $digits = '23456789';
    $symbols = '@#$%';
    $all = $upper . $lower . $digits . $symbols;

    $pw = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $symbols[random_int(0, strlen($symbols) - 1)],
    ];
    for ($i = 4; $i < $length; $i++) {
        $pw[] = $all[random_int(0, strlen($all) - 1)];
    }
    shuffle($pw);
    return implode('', $pw);
}

/**
 * Generates a unique transaction reference for simulated payments.
 */
function generate_txn_ref(): string
{
    return 'CAPTXN' . date('YmdHis') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
}

/**
 * Generates a unique allotment memo number.
 */
function generate_memo_number(int $round, int $studentId): string
{
    return sprintf('MGU-MEMO-R%d-%s-%04d', $round, date('y'), $studentId);
}

/**
 * Generates a unique college admission confirmation number.
 */
function generate_admission_number(int $collegeId, int $studentId): string
{
    return sprintf('MGU-ADM-%s-C%03d-%04d', date('y'), $collegeId, $studentId);
}

/**
 * Creates an internal notification record.
 */
function create_notification(
    ?int $userId,
    string $targetRole,
    string $title,
    string $message,
    string $category = 'info',
    bool $isPublic = false,
    ?int $createdBy = null
): bool {
    $allowedRoles = ['all', 'admin', 'college', 'student'];
    $allowedCats = ['info', 'success', 'warning', 'danger', 'announcement'];
    if (!in_array($targetRole, $allowedRoles, true)) {
        $targetRole = 'all';
    }
    if (!in_array($category, $allowedCats, true)) {
        $category = 'info';
    }

    $pdo = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, target_role, title, message, category, is_public, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    return $stmt->execute([
        $userId,
        $targetRole,
        mb_substr(trim($title), 0, 180),
        trim($message),
        $category,
        $isPublic ? 1 : 0,
        $createdBy,
    ]);
}

/**
 * Fetches notifications visible to a given user and role.
 */
function get_user_notifications(int $userId, string $role, int $limit = 15): array
{
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT * FROM notifications
         WHERE user_id = ?
            OR (user_id IS NULL AND (target_role = ? OR target_role = \'all\'))
         ORDER BY created_at DESC
         LIMIT ?'
    );
    $stmt->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt->bindValue(2, $role, PDO::PARAM_STR);
    $stmt->bindValue(3, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Counts unread personal notifications for a user.
 */
function get_unread_notification_count(int $userId, string $role): int
{
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications
         WHERE is_read = 0 AND (user_id = ? OR (user_id IS NULL AND (target_role = ? OR target_role = \'all\')))'
    );
    $stmt->execute([$userId, $role]);
    return (int)$stmt->fetchColumn();
}

/**
 * Validates and securely stores an uploaded student document.
 *
 * @return array{success: bool, message: string, data?: array}
 */
function handle_document_upload(array $file, int $studentId, string $docType): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'message' => 'Invalid file upload request.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds the server upload limit.',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds the maximum allowed size (2 MB).',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded. Please retry.',
            UPLOAD_ERR_NO_FILE    => 'Please select a file to upload.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary folder missing.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
        ];
        return ['success' => false, 'message' => $errorMessages[$file['error']] ?? 'File upload failed.'];
    }

    if ($file['size'] <= 0 || $file['size'] > MAX_UPLOAD_SIZE_BYTES) {
        return ['success' => false, 'message' => 'File size must be between 1 byte and 2 MB.'];
    }

    $originalName = basename((string)$file['name']);
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_UPLOAD_EXTENSIONS, true)) {
        return ['success' => false, 'message' => 'Invalid file type. Allowed formats: PDF, JPG, JPEG, PNG.'];
    }

    // Verify actual MIME type via finfo
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: '';
    if (!in_array($mime, ALLOWED_UPLOAD_MIMES, true)) {
        return ['success' => false, 'message' => 'File content does not match an allowed format (PDF/JPG/PNG).'];
    }

    // Ensure extension matches MIME
    $mimeExtMap = [
        'application/pdf' => ['pdf'],
        'image/jpeg'      => ['jpg', 'jpeg'],
        'image/png'       => ['png'],
    ];
    if (!in_array($ext, $mimeExtMap[$mime] ?? [], true)) {
        return ['success' => false, 'message' => 'File extension does not match its content type.'];
    }

    $studentDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'students' . DIRECTORY_SEPARATOR . $studentId;
    if (!is_dir($studentDir) && !mkdir($studentDir, 0755, true) && !is_dir($studentDir)) {
        return ['success' => false, 'message' => 'Unable to create upload directory on the server.'];
    }

    $safeType = preg_replace('/[^a-z0-9_]/', '', strtolower($docType)) ?: 'doc';
    $storedName = sprintf('%s_%s_%s.%s', $safeType, date('YmdHis'), bin2hex(random_bytes(4)), $ext);
    $destPath = $studentDir . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['success' => false, 'message' => 'Failed to save the uploaded file.'];
    }

    $relativePath = 'uploads/students/' . $studentId . '/' . $storedName;

    return [
        'success' => true,
        'message' => 'Document uploaded successfully.',
        'data'    => [
            'original_filename' => mb_substr($originalName, 0, 250),
            'stored_filename'   => $storedName,
            'file_path'         => $relativePath,
            'mime_type'         => $mime,
            'file_size'         => (int)$file['size'],
        ],
    ];
}

/**
 * Returns human-readable file size.
 */
function format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

/**
 * Formats a date string nicely.
 */
function format_date(?string $date, string $format = 'd M Y'): string
{
    if (empty($date) || $date === '0000-00-00') {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : '—';
}

/**
 * Formats a datetime string nicely.
 */
function format_datetime(?string $datetime, string $format = 'd M Y, h:i A'): string
{
    if (empty($datetime) || $datetime === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime($datetime);
    return $ts ? date($format, $ts) : '—';
}

/**
 * Formats INR currency value.
 */
function format_currency(float|int|string $amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

/**
 * Renders a Bootstrap status badge for portal entities.
 */
function status_badge(?string $status): string
{
    $s = strtolower(trim((string)$status));
    $map = [
        'active'             => ['success', 'Active'],
        'inactive'           => ['secondary', 'Inactive'],
        'suspended'          => ['danger', 'Suspended'],
        'draft'              => ['secondary', 'Draft'],
        'submitted'          => ['primary', 'Submitted'],
        'under_verification' => ['warning', 'Under Verification'],
        'verified'           => ['success', 'Verified'],
        'returned'           => ['warning', 'Returned for Edit'],
        'rejected'           => ['danger', 'Rejected'],
        'pending'            => ['warning', 'Pending'],
        'paid'               => ['success', 'Paid'],
        'success'            => ['success', 'Success'],
        'failed'             => ['danger', 'Failed'],
        'allotted'           => ['info', 'Allotted'],
        'upgraded'           => ['primary', 'Upgraded'],
        'fresh_allotment'    => ['info', 'Fresh Allotment'],
        'retained'           => ['secondary', 'Retained'],
        'confirmed'          => ['success', 'Confirmed'],
        'declined'           => ['danger', 'Declined'],
        'cancelled'          => ['dark', 'Cancelled'],
        'not_allotted'       => ['secondary', 'Not Allotted'],
    ];
    [$color, $label] = $map[$s] ?? ['secondary', ucwords(str_replace('_', ' ', $s ?: 'N/A'))];
    return '<span class="badge bg-' . $color . ($color === 'warning' || $color === 'info' ? ' text-dark' : '') . ' badge-soft">' . e($label) . '</span>';
}

/**
 * Human-readable document type label.
 */
function document_type_label(string $type): string
{
    $map = [
        'plus_two_certificate'  => 'Plus Two (+2) Certificate',
        'mark_sheet'            => 'Plus Two Mark Sheet',
        'sslc_certificate'      => 'SSLC / 10th Certificate',
        'community_certificate' => 'Community / Caste Certificate',
        'income_certificate'    => 'Income / EWS Certificate',
        'grace_certificate'     => 'Grace Mark Certificate (NCC/NSS/Sports)',
        'photo'                 => 'Passport Size Photograph',
        'other'                 => 'Other Supporting Certificate',
    ];
    return $map[$type] ?? ucwords(str_replace('_', ' ', $type));
}

/**
 * Calculates pagination metadata.
 */
function paginate(int $totalItems, int $currentPage, int $perPage = ITEMS_PER_PAGE): array
{
    $totalPages = max(1, (int)ceil($totalItems / max(1, $perPage)));
    $currentPage = max(1, min($currentPage, $totalPages));
    $offset = ($currentPage - 1) * $perPage;
    return [
        'total_items'  => $totalItems,
        'per_page'     => $perPage,
        'current_page' => $currentPage,
        'total_pages'  => $totalPages,
        'offset'       => $offset,
    ];
}

/**
 * Renders Bootstrap 5 pagination links preserving current query parameters.
 */
function render_pagination(array $meta): string
{
    if (($meta['total_pages'] ?? 1) <= 1) {
        return '';
    }
    $params = $_GET;
    $current = (int)$meta['current_page'];
    $total = (int)$meta['total_pages'];

    $html = '<nav aria-label="Pagination"><ul class="pagination pagination-sm justify-content-end mb-0">';
    $prevDisabled = $current <= 1 ? ' disabled' : '';
    $params['page'] = max(1, $current - 1);
    $html .= '<li class="page-item' . $prevDisabled . '"><a class="page-link" href="?' . e(http_build_query($params)) . '">Previous</a></li>';

    $start = max(1, $current - 2);
    $end = min($total, $current + 2);
    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $current ? ' active' : '';
        $params['page'] = $i;
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="?' . e(http_build_query($params)) . '">' . $i . '</a></li>';
    }

    $nextDisabled = $current >= $total ? ' disabled' : '';
    $params['page'] = min($total, $current + 1);
    $html .= '<li class="page-item' . $nextDisabled . '"><a class="page-link" href="?' . e(http_build_query($params)) . '">Next</a></li>';
    $html .= '</ul></nav>';
    return $html;
}

/**
 * Kerala districts list for dropdowns.
 */
function get_kerala_districts(): array
{
    return [
        'Alappuzha', 'Ernakulam', 'Idukki', 'Kannur', 'Kasaragod',
        'Kollam', 'Kottayam', 'Kozhikode', 'Malappuram', 'Palakkad',
        'Pathanamthitta', 'Thiruvananthapuram', 'Thrissur', 'Wayanad',
    ];
}
