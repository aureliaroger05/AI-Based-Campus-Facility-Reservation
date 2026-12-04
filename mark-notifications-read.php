<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/notifications.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentication is required.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$reservationIds = $input['reservation_ids'] ?? [];

if (!is_array($reservationIds) || empty($reservationIds)) {
    http_response_code(400);
    echo json_encode(['error' => 'No reservation IDs provided.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $marked = markNotificationsAsRead((int)($_SESSION['user_id'] ?? 0), array_map('intval', $reservationIds));
    echo json_encode(['success' => true, 'marked' => $marked], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    error_log('Mark notifications read failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not mark notifications as read.'], JSON_UNESCAPED_UNICODE);
}