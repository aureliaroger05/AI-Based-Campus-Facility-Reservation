<?php
require_once __DIR__ . '/config.php';

$pdo = getDB();

// Get current date/time in Manila timezone
$manilaTZ = new DateTimeZone('Asia/Manila');
$now = new DateTimeImmutable('now', $manilaTZ);
$today = $now->format('Y-m-d');
$currentTime = $now->format('H:i:s');

echo "Running at: $today $currentTime\n";

// 1. Reservations that are "on going" and end time has passed → "used"
$stmt1 = $pdo->prepare("
    UPDATE reservations 
    SET status = 'used', usage_confirmed = 1
    WHERE status = 'on going' 
    AND reserve_date <= ?
    AND (end_time IS NOT NULL AND end_time != '00:00:00')
    AND (reserve_date < ? OR (reserve_date = ? AND end_time <= ?))
");
$stmt1->execute([$today, $today, $today, $currentTime]);
$usedCount = $stmt1->rowCount();
echo "Updated $usedCount reservations from 'on going' to 'used'\n";

// 2. Reservations that are "confirmed" but end time has passed (QR never scanned) → "unused"
$stmt2 = $pdo->prepare("
    UPDATE reservations 
    SET status = 'unused', usage_confirmed = 0
    WHERE status = 'confirmed' 
    AND reserve_date <= ?
    AND (end_time IS NOT NULL AND end_time != '00:00:00')
    AND (reserve_date < ? OR (reserve_date = ? AND end_time <= ?))
");
$stmt2->execute([$today, $today, $today, $currentTime]);
$unusedCount = $stmt2->rowCount();
echo "Updated $unusedCount reservations from 'confirmed' to 'unused'\n";

// 3. Also handle "completed" status - if end time passed and still completed, keep as used
$stmt3 = $pdo->prepare("
    UPDATE reservations 
    SET status = 'used', usage_confirmed = 1
    WHERE status = 'completed' 
    AND reserve_date <= ?
    AND (end_time IS NOT NULL AND end_time != '00:00:00')
    AND (reserve_date < ? OR (reserve_date = ? AND end_time <= ?))
");
$stmt3->execute([$today, $today, $today, $currentTime]);
$completedCount = $stmt3->rowCount();
echo "Updated $completedCount reservations from 'completed' to 'used'\n";

echo "Done.\n";