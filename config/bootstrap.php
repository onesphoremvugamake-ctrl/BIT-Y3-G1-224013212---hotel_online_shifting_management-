<?php

$scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$baseUrl = rtrim($scriptDirectory, '/');
if ($baseUrl === '.' || $baseUrl === '/') {
    $baseUrl = '';
}

if (!defined('APP_BASE_URL')) {
    define('APP_BASE_URL', $baseUrl);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => APP_BASE_URL !== '' ? APP_BASE_URL . '/' : '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

try {
    $pdo = require __DIR__ . '/connection.php';
} catch (PDOException $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('The database is not available. Check config/database.php and make sure MySQL is running.');
}

try {
    $departmentColumn = $pdo->query("SHOW COLUMNS FROM staff LIKE 'department'");
    if ($departmentColumn->fetch() === false) {
        $pdo->exec(
            'ALTER TABLE staff
             ADD COLUMN department VARCHAR(100) NULL AFTER role'
        );
    }

    $positionTable = $pdo->query("SHOW TABLES LIKE 'staff_positions'");
    if ($positionTable->fetch() === false) {
        $pdo->exec(
            'CREATE TABLE staff_positions (
                position_id INT AUTO_INCREMENT PRIMARY KEY,
                department VARCHAR(100) NOT NULL,
                position_name VARCHAR(80) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_staff_position UNIQUE (department, position_name)
            )'
        );
    }
} catch (PDOException $exception) {
    error_log('Department schema setup failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('The database schema is incomplete. Import database/schema.sql or run the department migration.');
}

require_once __DIR__ . '/../app/helpers/web.php';
require_once __DIR__ . '/../app/helpers/profile_image.php';
