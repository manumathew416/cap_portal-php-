<?php
/**
 * Centralized Admission Portal (CAP) – MG University
 * Application Configuration
 */

// Prevent direct access
if (!defined('CAP_INIT')) {
    define('CAP_INIT', true);
}

// Error reporting (set display_errors to 0 in production)
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Application Identity
define('APP_NAME', 'Centralized Admission Portal (CAP)');
define('UNIVERSITY_NAME', 'Mahatma Gandhi University, Kottayam');
define('UNIVERSITY_SHORT', 'MG University');
define('APP_VERSION', '1.0.0');

// Base URL auto-detection (works seamlessly on http://localhost/cap_portal or custom vhost)
if (!defined('BASE_URL')) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
    $subPath = '';
    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $subPath = trim(substr($appRoot, strlen($docRoot)), '/');
    }
    define('BASE_URL', $scheme . '://' . $host . ($subPath !== '' ? '/' . $subPath : ''));
}

// Filesystem Paths
define('ROOT_PATH', realpath(__DIR__ . '/..'));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('UPLOAD_URL', BASE_URL . '/uploads');

// File Upload Constraints
define('MAX_UPLOAD_SIZE_BYTES', 2 * 1024 * 1024); // 2 MB
define('ALLOWED_UPLOAD_EXTENSIONS', ['pdf', 'jpg', 'jpeg', 'png']);
define('ALLOWED_UPLOAD_MIMES', [
    'application/pdf',
    'image/jpeg',
    'image/png',
]);

// Session Security Configuration
define('SESSION_NAME', 'MGU_CAP_SESSID');
define('SESSION_TIMEOUT', 1800); // 30 minutes inactivity timeout

// Pagination
define('ITEMS_PER_PAGE', 15);

// Default Development Database Settings (override via environment variables if set)
define('DB_HOST', getenv('CAP_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('CAP_DB_PORT') ?: '3306');
define('DB_NAME', getenv('CAP_DB_NAME') ?: 'cap_mgu');
define('DB_USER', getenv('CAP_DB_USER') ?: 'root');
define('DB_PASS', getenv('CAP_DB_PASS') !== false ? getenv('CAP_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

// Start secure session if not already started
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Enforce session inactivity timeout
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        session_start();
        $_SESSION['flash_warning'] = 'Your session expired due to inactivity. Please sign in again.';
    }
    $_SESSION['last_activity'] = time();
}
