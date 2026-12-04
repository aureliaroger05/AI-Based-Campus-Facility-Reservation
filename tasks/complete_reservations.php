<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';

$pdo = getDB();
$localNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));

// Reservations that were checked in (used) get 'completed'.
$completedStatement = $pdo->prepare(
    "UPDATE reservations
     SET status = 'completed'
     WHERE status = 'confirmed'
       AND usage_confirmed = 1
       AND end_time > '00:00:00'
       AND TIMESTAMP(reserve_date, end_time) <= ?"
);
$completedStatement->execute([$localNow->format('Y-m-d H:i:s')]);

// Reservations that passed their date without being used get 'unused'.
$unusedStatement = $pdo->prepare(
    "UPDATE reservations
     SET status = 'unused'
     WHERE status = 'confirmed'
       AND (usage_confirmed IS NULL OR usage_confirmed = 0)
       AND TIMESTAMP(reserve_date, COALESCE(NULLIF(end_time, '00:00:00'), '23:59:59')) <= ?"
);
$unusedStatement->execute([$localNow->format('Y-m-d H:i:s')]);

if ($completedStatement->rowCount() > 0) {
    error_log('Reservation auto-completion updated ' . $completedStatement->rowCount() . " reservation(s) to 'completed'.");
}
if ($unusedStatement->rowCount() > 0) {
    error_log('Reservation auto-completion updated ' . $unusedStatement->rowCount() . " reservation(s) to 'unused'.");
}
