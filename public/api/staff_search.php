<?php
require __DIR__ . '/../../config/bootstrap.php';
require_once __DIR__ . '/../../app/controllers/StaffController.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if (current_user() === null) {
    http_response_code(401);
    echo json_encode(['error' => 'Sign in to search staff.']);
    exit;
}
if (!is_manager()) {
    http_response_code(403);
    echo json_encode(['error' => 'Manager access is required.']);
    exit;
}

$query = $_GET['q'] ?? '';
if (!is_string($query)) {
    http_response_code(400);
    echo json_encode(['error' => 'Search query must be text.']);
    exit;
}

$query = trim($query);
if (strlen($query) > 100) {
    http_response_code(400);
    echo json_encode(['error' => 'Search query must be 100 characters or fewer.']);
    exit;
}
if (strlen($query) < 2) {
    echo json_encode(['results' => []]);
    exit;
}

try {
    $controller = new StaffController();
    $results = [];
    foreach ($controller->search($pdo, $query) as $member) {
        $results[] = [
            'staff_id' => (int) $member['staff_id'],
            'full_name' => $member['full_name'],
            'role' => $member['role'],
            'email' => $member['email'],
        ];
    }

    echo json_encode(['results' => $results], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
} catch (PDOException $exception) {
    error_log('Staff search failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Staff search is temporarily unavailable.']);
}
