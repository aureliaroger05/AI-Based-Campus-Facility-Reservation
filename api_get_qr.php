<?php
require_once 'config.php';
require_once 'auth.php';

header('Content-Type: application/json');

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing reservation ID']);
    exit;
}

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare("SELECT r.*, u.username, u.full_name, f.name FROM reservations r JOIN users u ON r.user_id = u.id JOIN facilities f ON r.facility_id = f.id WHERE r.id = ?");
$stmt->execute([$id]);
$res = $stmt->fetch();

if (!$res) {
    http_response_code(404);
    echo json_encode(['error' => 'Reservation not found']);
    exit;
}

// Check authorization: admin or owner
if (!isAdmin() && (int)$res['user_id'] !== (int)$_SESSION['user_id']) {
    http_response_code(403);
    echo json_encode(['error' => 'Not authorized']);
    exit;
}

// Generate/check QR code
if (
    !empty($res['qr_code_path']) &&
    $_SERVER['REQUEST_METHOD'] === 'GET'
) {
    // Ensure checkin_token exists (needed for QR generation)
    if (empty($res['checkin_token']) && isLoggedIn() && (isAdmin() || (int)$res['user_id'] === (int)$_SESSION['user_id'])) {
        $res['checkin_token'] = bin2hex(random_bytes(32));
        $saveToken = $pdo->prepare('UPDATE reservations SET checkin_token = ? WHERE id = ? AND checkin_token IS NULL');
        $saveToken->execute([$res['checkin_token'], $id]);
        if ($saveToken->rowCount() === 0) {
            $readToken = $pdo->prepare('SELECT checkin_token FROM reservations WHERE id = ?');
            $readToken->execute([$id]);
            $res['checkin_token'] = (string)$readToken->fetchColumn();
        }
    }

    if (!empty($res['checkin_token'])) {
        require_once __DIR__ . '/qrcode.php';
        $qrFilePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $res['qr_code_path']);
        if (generateReservationQR($id, $qrFilePath, $res['checkin_token'])) {
            $res['qr_code_path'] = str_replace('\\', '/', $res['qr_code_path']);
        }
    }
}

$qrFilePath = !empty($res['qr_code_path'])
    ? __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $res['qr_code_path'])
    : '';
$qrAssetUrl = $res['qr_code_path'] ?? '';
// Use path that works from admin/ directory
if ($qrFilePath !== '' && is_file($qrFilePath)) {
    $qrAssetUrl = '../' . $res['qr_code_path'] . '?v=' . (int)filemtime($qrFilePath);
}

$reservationStart = $res['start_time'] ?? '';
if ($reservationStart === '' || $reservationStart === '00:00:00') {
    $reservationStart = $res['reserve_time'] ?? '';
}
$reservationEnd = $res['end_time'] ?? '';
$reservationStartLabel = $reservationStart !== '' ? date('g:i A', strtotime($reservationStart)) : '—';
$reservationEndLabel = $reservationEnd !== '' && $reservationEnd !== '00:00:00'
    ? date('g:i A', strtotime($reservationEnd))
    : '—';

$reserverName = trim((string)($res['full_name'] ?? ''));
if ($reserverName === '') {
    $reserverName = (string)$res['username'];
}

echo json_encode([
    'id' => (int)$res['id'],
    'facility' => $res['name'],
    'date' => $res['reserve_date'] ?? '',
    'date_formatted' => DateTimeImmutable::createFromFormat('!Y-m-d', (string)($res['reserve_date'] ?? ''))->format('F j, Y') ?? (string)($res['reserve_date'] ?? '—'),
    'start_time' => $reservationStartLabel,
    'end_time' => $reservationEndLabel,
    'purpose' => $res['reason'] ?? '—',
    'status' => $res['status'],
    'username' => $res['username'],
    'full_name' => $reserverName,
    'qr_code_url' => $qrAssetUrl,
    'has_qr' => !empty($res['qr_code_path']),
]);