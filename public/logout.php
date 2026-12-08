<?php
require __DIR__ . '/../config/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

verify_csrf();
$_SESSION = [];
session_regenerate_id(true);
set_flash('You have been signed out.');
redirect_to('login.php');
