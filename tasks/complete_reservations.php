<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';

$pdo = getDB();
$localNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));

// Reservations that were checked in (used) and end time passed -> 'used'
$usedStatement = $pdo->prepare(
    "UPDATE reservations
     SET status = 'used'
     WHERE status = 'on going'
       AND end_time > '00:00:00'
       AND TIMESTAMP(reserve_date, end_time) <= ?"
);
$usedStatement->execute([$localNow->format('Y-m-d H:i:s')]);

// Reservations that passed their date without being used -> 'unused'
$unusedStatement = $pdo->prepare(
    "UPDATE reservations
     SET status = 'unused'
     WHERE status = 'confirmed'
       AND (usage_confirmed IS NULL OR usage_confirmed = 0)
       AND TIMESTAMP(reserve_date, COALESCE(NULLIF(end_time, '00:00:00'), '23:59:59')) <= ?"
);
$unusedStatement->execute([$localNow->format('Y-m-d H:i:s')]);

if ($usedStatement->rowCount() > 0) {
    error_log('Reservation auto-completion updated ' . $usedStatement->rowCount() . " reservation(s) to 'used'.");
}
if ($unusedStatement->rowCount() > 0) {
    error_log('Reservation auto-completion updated ' . $unusedStatement->rowCount() . " reservation(s) to 'unused'.");
}
