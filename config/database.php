<?php
/**
 * Centralized Admission Portal (CAP) – MG University
 * PDO Database Connection Layer
 */

require_once __DIR__ . '/config.php';

/**
 * Returns a shared PDO database instance configured with strict security defaults.
 *
 * @return PDO
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+05:30'",
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        error_log('[CAP DB Connection Error] ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Database connection failed. Check config/config.php and ensure MySQL is running.\n");
            exit(1);
        }
        http_response_code(503);
        die(
            '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Database Unavailable</title>'
            . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
            . '<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">'
            . '<div class="card shadow-sm border-0 p-4" style="max-width:520px">'
            . '<h4 class="text-danger mb-2">Database Connection Unavailable</h4>'
            . '<p class="text-muted mb-3">Unable to connect to the CAP MySQL database (<code>'
            . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</code>). '
            . 'Please verify that MySQL is started in XAMPP, import <code>database/cap_database.sql</code> via phpMyAdmin, '
            . 'and confirm credentials in <code>config/config.php</code>.</p>'
            . '<a href="javascript:location.reload()" class="btn btn-primary btn-sm">Retry Connection</a>'
            . '</div></body></html>'
        );
    }

    return $pdo;
}
