<?php
require __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../app/controllers/AuthController.php';

if (current_user() !== null) {
    redirect_to('dashboard.php');
}

$authController = new AuthController($pdo);
$errors = [];
$old = [
    'full_name' => '',
    'username' => '',
    'email' => '',
    'phone' => '',
    'position' => '',
    'department' => '',
];
$departments = staff_departments();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $result = $authController->registerStaff($_POST);
    $old = $result['old'];
    $errors = $result['errors'];

    if ($result['created']) {
        set_flash('Your staff account has been created. You can now sign in.');
        redirect_to('login.php');
    }
}

$pageTitle = 'Register';
require __DIR__ . '/../app/views/auth/register.php';
?>
