<?php
require __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../app/controllers/AuthController.php';

if (current_user() !== null) {
    redirect_to('dashboard.php');
}

$authController = new AuthController($pdo);
$firstManagerNeeded = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('admin', 'manager')")->fetchColumn() === 0;
$error = '';
$identifier = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = is_string($_POST['identifier'] ?? null) ? trim($_POST['identifier']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $user = $authController->authenticate($identifier, $password);

    if ($user !== null) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'user_id' => (int) $user['user_id'],
            'staff_id' => $user['staff_id'] !== null ? (int) $user['staff_id'] : null,
            'username' => $user['username'],
            'full_name' => $user['full_name'] ?? '',
            'role' => $user['role'],
            'profile_image' => $user['profile_image'] ?? null,
        ];
        redirect_to('dashboard.php');
    }

    $error = 'The username/email or password is incorrect.';
}

$pageTitle = 'Sign in';
require __DIR__ . '/../app/views/auth/login.php';
?>
