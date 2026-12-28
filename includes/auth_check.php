<?php
/**
 * Centralized Admission Portal (CAP) – MG University
 * Session Authentication & Role-Based Access Control (RBAC)
 */

require_once __DIR__ . '/functions.php';

/**
 * Returns true if a user is authenticated in the current session.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['user_role']);
}

/**
 * Returns basic authenticated user metadata from the session.
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }
    return [
        'id'         => (int)$_SESSION['user_id'],
        'username'   => (string)($_SESSION['username'] ?? ''),
        'email'      => (string)($_SESSION['user_email'] ?? ''),
        'role'       => (string)$_SESSION['user_role'],
        'name'       => (string)($_SESSION['display_name'] ?? $_SESSION['username'] ?? ''),
        'student_id' => isset($_SESSION['student_id']) ? (int)$_SESSION['student_id'] : null,
        'college_id' => isset($_SESSION['college_id']) ? (int)$_SESSION['college_id'] : null,
    ];
}

/**
 * Initializes an authenticated session with session ID regeneration.
 */
function login_user(array $user, ?int $entityId = null, string $displayName = ''): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['username'] = (string)$user['username'];
    $_SESSION['user_email'] = (string)$user['email'];
    $_SESSION['user_role'] = (string)$user['role'];
    $_SESSION['display_name'] = $displayName !== '' ? $displayName : (string)$user['username'];
    $_SESSION['last_activity'] = time();

    // Rotate CSRF token on privilege elevation
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    unset($_SESSION['student_id'], $_SESSION['college_id']);
    if ($user['role'] === 'student' && $entityId !== null) {
        $_SESSION['student_id'] = $entityId;
    } elseif ($user['role'] === 'college' && $entityId !== null) {
        $_SESSION['college_id'] = $entityId;
    }

    // Update last login timestamp
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
        $stmt->execute([(int)$user['id']]);
    } catch (Throwable $e) {
        error_log('[CAP Login Timestamp Error] ' . $e->getMessage());
    }
}

/**
 * Destroys the current session cleanly.
 */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Enforces authentication and role restriction.
 */
function require_role(string $expectedRole): array
{
    $loginUrls = [
        'admin'   => 'auth/admin_login.php',
        'college' => 'auth/college_login.php',
        'student' => 'auth/student_login.php',
    ];

    if (!is_logged_in()) {
        if (is_ajax_request()) {
            json_response(['success' => false, 'message' => 'Authentication required. Please log in.'], 401);
        }
        set_flash('warning', 'Please sign in to continue.');
        redirect($loginUrls[$expectedRole] ?? 'index.php');
    }

    $user = current_user();
    if ($user['role'] !== $expectedRole) {
        if (is_ajax_request()) {
            json_response(['success' => false, 'message' => 'Access denied. Insufficient permissions.'], 403);
        }
        set_flash('danger', 'You are not authorized to access that section.');
        $homeUrls = [
            'admin'   => 'admin/dashboard.php',
            'college' => 'college/dashboard.php',
            'student' => 'student/dashboard.php',
        ];
        redirect($homeUrls[$user['role']] ?? 'index.php');
    }

    return $user;
}

/**
 * Requires an active Administrator session.
 */
function require_admin(): array
{
    return require_role('admin');
}

/**
 * Requires an active College session and verifies the college record is active.
 */
function require_college(): array
{
    $user = require_role('college');
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT c.*, u.status AS user_status
         FROM colleges c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.user_id = ? LIMIT 1'
    );
    $stmt->execute([$user['id']]);
    $college = $stmt->fetch();

    if (!$college || $college['status'] !== 'active' || $college['user_status'] !== 'active') {
        logout_user();
        set_flash('danger', 'Your college account is inactive. Please contact the MG University CAP administrator.');
        redirect('auth/college_login.php');
    }

    $_SESSION['college_id'] = (int)$college['id'];
    $user['college_id'] = (int)$college['id'];
    $user['college'] = $college;
    return $user;
}

/**
 * Requires an active Student session and loads the student profile.
 */
function require_student(): array
{
    $user = require_role('student');
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT s.*, u.status AS user_status
         FROM students s
         INNER JOIN users u ON u.id = s.user_id
         WHERE s.user_id = ? LIMIT 1'
    );
    $stmt->execute([$user['id']]);
    $student = $stmt->fetch();

    if (!$student || $student['user_status'] !== 'active') {
        logout_user();
        set_flash('danger', 'Your student account is unavailable. Please contact the CAP helpdesk.');
        redirect('auth/student_login.php');
    }

    $_SESSION['student_id'] = (int)$student['id'];
    $user['student_id'] = (int)$student['id'];
    $user['student'] = $student;
    return $user;
}

/**
 * Returns the dashboard URL for a given role.
 */
function role_dashboard_url(string $role): string
{
    return match ($role) {
        'admin'   => url('admin/dashboard.php'),
        'college' => url('college/dashboard.php'),
        'student' => url('student/dashboard.php'),
        default   => url('index.php'),
    };
}
