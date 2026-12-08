<?php

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function staff_departments()
{
    return ['Front Office', 'Back Office', 'Room Division', 'Maintenance', 'Concierge'];
}

function app_url($path = '')
{
    return APP_BASE_URL . ($path !== '' ? '/' . ltrim($path, '/') : '/');
}

function redirect_to($path)
{
    header('Location: ' . app_url($path));
    exit;
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_input()
{
    echo '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf()
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        exit('This form expired. Go back, refresh the page, and try again.');
    }
}

function set_flash($message, $type = 'success')
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash()
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return $flash;
}

function current_user()
{
    return $_SESSION['user'] ?? null;
}

function require_login()
{
    if (current_user() === null) {
        set_flash('Please sign in to continue.', 'error');
        redirect_to('login.php');
    }

    global $pdo;
    $statement = $pdo->prepare('SELECT user_id FROM users WHERE user_id = :user_id');
    $statement->execute(['user_id' => current_user()['user_id']]);
    if ($statement->fetchColumn() === false) {
        unset($_SESSION['user']);
        set_flash('This account is no longer available. Please sign in with an active account.', 'error');
        redirect_to('login.php');
    }
}

function is_manager()
{
    $user = current_user();

    return $user !== null && in_array($user['role'], ['admin', 'manager'], true);
}

function require_manager()
{
    require_login();
    if (!is_manager()) {
        http_response_code(403);
        exit('This page is only available to managers.');
    }
}

function require_staff()
{
    require_login();
    if (is_manager()) {
        http_response_code(403);
        exit('This page is only available to staff members.');
    }
}

function valid_date($value)
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function valid_time($value)
{
    return is_string($value) && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
}
