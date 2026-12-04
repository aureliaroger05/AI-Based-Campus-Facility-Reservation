<?php $page_title = 'Manage Reservations - Admin';
$body_class = 'admin-reservations-page';
require '../auth.php';
if (!isAdmin()) {
    header('Location: ../login.php');
    exit;
}

require '../header.php';

$pdo = getDB();
?>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top">
    <div class="container">
        <img src="../images/aclc logo.png" alt="ACLC Logo" class="navbar-aclc-logo"><a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-building me-2"></i>ACLC Reservation</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
<div class="collapse navbar-collapse" id="navbarNav">
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="../index.php"><i class="bi bi-house"></i> Home</a>
                <a class="nav-link" href="../profile.php"><i class="bi bi-person"></i> Profile</a>
                <a class="nav-link" href="index.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
                <a class="nav-link" href="ai-forecast.php"><i class="bi bi-graph-up"></i> Forecast</a>
                <a class="nav-link active" href="reservations.php"><i class="bi bi-clipboard-check"></i> Reservations</a>

                <a class="nav-link" href="../logout.php" data-confirm="Are you sure you want to log out?"><i class="bi bi-box-arrow-right"></i> Logout (<?php echo htmlspecialchars($_SESSION['username']); ?>)</a>
            </div>
        </div>
        </div>
    </div>
</nav>

<?php
// Handle confirm/cancel actions
$manilaTimezone = new DateTimeZone('Asia/Manila');
$now = new DateTimeImmutable('now', $manilaTimezone);
$currentHour = (int)$now->format('H');
$isWorkingHours = $currentHour >= 8 && $currentHour < 17;

if (isset($_POST['confirm'])) {
    if (!$isWorkingHours) {
        echo '<div class="alert alert-warning">Reservation approval is only available during working hours (8:00 AM - 5:00 PM, Manila time).</div>';
    } else {
        $stmt = $pdo->prepare("UPDATE reservations SET status = 'confirmed' WHERE id = ? AND status = 'pending'");
        $stmt->execute([$_POST['res_id']]);
        echo '<div class="alert alert-success">Reservation confirmed.</div>';
    }
}

if (isset($_POST['cancel'])) {
    $stmt = $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ? AND status IN ('pending', 'confirmed')");
    $stmt->execute([$_POST['res_id']]);
    echo $stmt->rowCount() > 0
        ? '<div class="alert alert-info">Reservation cancelled.</div>'
        : '<div class="alert alert-warning">Only pending or confirmed reservations can be cancelled.</div>';
}


$stmt = $pdo->query(
    "SELECT 
        r.*, 
        u.username, 
        f.name as facility
     FROM reservations r 
     JOIN users u ON r.user_id = u.id 
     JOIN facilities f ON r.facility_id = f.id
     ORDER BY r.created_at DESC"
);
$reservations = $stmt->fetchAll();
$allReservations = $reservations;
$groupReservationsByMonth = function (array $items, $newestFirst = false) {
    $groups = [];
    foreach ($items as $item) {
        $reserveDate = (string)($item['reserve_date'] ?? '');
        $monthKey = preg_match('/^\d{4}-\d{2}/', $reserveDate) ? substr($reserveDate, 0, 7) : 'unknown';
        $groups[$monthKey][] = $item;
    }

    foreach ($groups as &$monthItems) {
        usort($monthItems, function ($left, $right) use ($newestFirst) {
            $dateOrder = strcmp((string)($left['reserve_date'] ?? ''), (string)($right['reserve_date'] ?? ''));
            if ($dateOrder === 0) {
                $leftTime = (string)($left['start_time'] ?? $left['reserve_time'] ?? '');
                $rightTime = (string)($right['start_time'] ?? $right['reserve_time'] ?? '');
                $dateOrder = strcmp($leftTime, $rightTime);
            }
            return $newestFirst ? -$dateOrder : $dateOrder;
        });
    }
    unset($monthItems);

    if ($newestFirst) {
        krsort($groups);
    } else {
        ksort($groups);
    }
    return $groups;
};
$reservationsByMonth = $groupReservationsByMonth($allReservations);
$reservationHistoryByMonth = [];

// Month filter: default to current month (or first available month)
$availableMonths = array_keys($reservationsByMonth);
$currentMonthKey = date('Y-m');
if (!in_array($currentMonthKey, $availableMonths, true) && !empty($availableMonths)) {
    $currentMonthKey = $availableMonths[0];
}
$selectedMonth = isset($_GET['month']) ? (string)$_GET['month'] : $currentMonthKey;
if (!isset($reservationsByMonth[$selectedMonth])) {
    $selectedMonth = !empty($availableMonths) ? $availableMonths[0] : $currentMonthKey;
}
$selectedMonthReservations = $reservationsByMonth[$selectedMonth] ?? [];
$selectedMonthLabel = $selectedMonth === 'unknown'
    ? 'Date not set'
    : (new DateTimeImmutable($selectedMonth . '-01'))->format('F Y');

// Partial AJAX response: render only the reservations table
if (isset($_GET['partial'])) {
    header('Content-Type: text/html; charset=UTF-8');
    if (empty($reservationsByMonth)) {
        echo '<p class="text-muted text-center py-3 mb-0">There are no current or upcoming reservations.</p>';
        exit;
    }
    if (empty($selectedMonthReservations)) {
        echo '<p class="text-muted text-center py-3 mb-0">No reservations for the selected month.</p>';
        exit;
    }
    echo '<section class="card reservation-month-group"><div class="card-header forecast-report-month-heading"><h4>' . htmlspecialchars($selectedMonthLabel, ENT_QUOTES, 'UTF-8') . '</h4><span>' . count($selectedMonthReservations) . ' reservation' . (count($selectedMonthReservations) === 1 ? '' : 's') . '</span></div><div class="card-body p-0"><div class="table-responsive"><table class="table table-striped admin-data-table reservations-data-table" data-pagination-page-size="10" data-pagination-label="Current reservations for ' . htmlspecialchars($selectedMonthLabel, ENT_QUOTES, 'UTF-8') . '"><thead><tr><th>ID</th><th>User</th><th>Facility</th><th>Day</th><th>Start Time</th><th>End Time</th><th>Purpose</th><th>Status</th><th>QR</th><th>Actions</th></tr></thead><tbody>';
    foreach ($selectedMonthReservations as $r) {
        $reservationStart = $r['start_time'] ?? '';
        if ($reservationStart === '' || $reservationStart === '00:00:00') $reservationStart = $r['reserve_time'] ?? '';
        $reservationEnd = $r['end_time'] ?? '';
        if ($reservationEnd === '00:00:00') $reservationEnd = '—';
        $badge = $r['status'] === 'confirmed' ? 'success' : ($r['status'] === 'cancelled' ? 'danger' : ($r['status'] === 'completed' ? 'primary' : ($r['status'] === 'unused' ? 'secondary' : 'warning')));
        echo '<tr>';
        echo '<td>' . (int)$r['id'] . '</td>';
        echo '<td>' . htmlspecialchars($r['username']) . '</td>';
        echo '<td>' . htmlspecialchars($r['facility']) . '</td>';
        echo '<td>' . htmlspecialchars($r['reserve_date'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($reservationStart) . '</td>';
        echo '<td>' . htmlspecialchars($reservationEnd) . '</td>';
        echo '<td>' . htmlspecialchars($r['reason'] ?? '') . '</td>';
        echo '<td><span class="badge bg-' . $badge . '">' . ucfirst($r['status']) . '</span></td>';
        echo '<td>';
        if (!empty($r['qr_code_path'])) echo '<a href="../view_res.php?id=' . (int)$r['id'] . '" target="_blank" rel="noopener">View QR</a>';
        else echo 'N/A';
        echo '</td>';
        echo '<td>';
        if (in_array($r['status'], ['pending', 'confirmed'], true)) {
            echo '<form method="POST" class="d-inline"><input type="hidden" name="res_id" value="' . (int)$r['id'] . '">';
            if ($r['status'] === 'pending') echo '<button type="submit" name="confirm" class="btn btn-success btn-sm"' . (!$isWorkingHours ? ' disabled title="Only available 8:00 AM - 5:00 PM (Manila time)"' : '') . '>Confirm</button>';
            echo '<button type="submit" name="cancel" class="btn btn-warning btn-sm" data-confirm="Cancel this reservation?">Cancel</button></form>';
        } else {
            echo '<span class="text-muted">Handled</span>';
        }
        echo '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div></div></section>';
    exit;
}
?>


<main class="admin-reservations-main">
<div class="container-fluid admin-reservations-content">
    <div class="admin-page-heading">
        <span class="admin-heading-icon"><i class="bi bi-calendar2-check"></i></span>
        <div>
            <h2 class="mb-1">Manage Reservations</h2>
            <p class="mb-0">Review requests, check booking details, and manage reservation status.</p>
        </div>
        <div class="ms-auto d-flex gap-2">
            <span class="badge text-bg-primary"><?php echo count($reservations); ?> total</span>
        </div>
    </div>

    <div class="admin-working-hours-indicator mb-3">
        <span class="badge text-bg-<?php echo $isWorkingHours ? 'success' : 'warning'; ?> fs-6 px-3 py-2">
            <i class="bi bi-<?php echo $isWorkingHours ? 'check-circle' : 'clock'; ?> me-1"></i>
            Reservation approval: <?php echo $isWorkingHours ? 'Available' : 'Closed (outside 8:00 AM - 5:00 PM Manila time)'; ?>
        </span>
    </div>

    <?php if (!empty($_GET['reserved'])): ?>
        <div class="alert alert-success text-center">The reservation is successful.</div>
    <?php endif; ?>
    <section class="card reservations-table-card">
    <div class="card-header admin-section-heading d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-list-check me-2"></i>Current and upcoming reservations</span>
        <div class="d-flex align-items-center gap-2">
            <label class="small text-muted mb-0" for="reservationMonthFilter">Month:</label>
            <select id="reservationMonthFilter" class="form-select form-select-sm" style="min-width: 10rem;">
                <?php foreach ($availableMonths as $m): ?>
                    <?php $mLabel = $m === 'unknown' ? 'Date not set' : (new DateTimeImmutable($m . '-01'))->format('F Y'); ?>
                    <option value="<?php echo htmlspecialchars($m, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $m === $selectedMonth ? 'selected' : ''; ?>><?php echo htmlspecialchars($mLabel, ENT_QUOTES, 'UTF-8'); ?></option>
                <?php endforeach; ?>
                <?php if (empty($availableMonths)): ?>
                    <option value="">No reservations</option>
                <?php endif; ?>
            </select>
            <span class="badge text-bg-primary"><?php echo count($selectedMonthReservations); ?> in <?php echo htmlspecialchars($selectedMonthLabel, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    </div>
    <div class="card-body" id="reservationsTableContainer">
    <?php if (empty($reservationsByMonth)): ?>
        <p class="text-muted text-center py-3 mb-0">There are no current or upcoming reservations.</p>
    <?php elseif (empty($selectedMonthReservations)): ?>
        <p class="text-muted text-center py-3 mb-0">No reservations for the selected month.</p>
    <?php else: ?>
        <?php $monthLabel = $selectedMonthLabel; $monthReservations = $selectedMonthReservations; ?>
        <section class="card reservation-month-group">
            <div class="card-header forecast-report-month-heading">
                <h4><?php echo htmlspecialchars($monthLabel, ENT_QUOTES, 'UTF-8'); ?></h4>
                <span><?php echo count($monthReservations); ?> reservation<?php echo count($monthReservations) === 1 ? '' : 's'; ?></span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped admin-data-table reservations-data-table" data-pagination-page-size="10" data-pagination-label="<?php echo htmlspecialchars('Current reservations for ' . $monthLabel, ENT_QUOTES, 'UTF-8'); ?>">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>User</th>
                            <th>Facility</th>
                            <th>Day</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Purpose</th>
                            <th>Status</th>
                            <th>QR</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
            <?php foreach ($monthReservations as $r): ?>
            <?php
            $reservationStart = $r['start_time'] ?? '';
            if ($reservationStart === '' || $reservationStart === '00:00:00') {
                $reservationStart = $r['reserve_time'] ?? '';
            }
            $reservationEnd = $r['end_time'] ?? '';
            if ($reservationEnd === '00:00:00') {
                $reservationEnd = '—';
            }
            ?>
            <tr>
                <td><?php echo $r['id']; ?></td>
                <td><?php echo htmlspecialchars($r['username']); ?></td>
                <td><?php echo htmlspecialchars($r['facility']); ?></td>

                <td><?php echo htmlspecialchars($r['reserve_date'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($reservationStart); ?></td>
                <td><?php echo htmlspecialchars($reservationEnd); ?></td>
                <td><?php echo htmlspecialchars($r['reason'] ?? ''); ?></td>
                <td>
                    <span class="badge bg-<?php echo $r['status'] === 'confirmed' ? 'success' : ($r['status'] === 'cancelled' ? 'danger' : ($r['status'] === 'completed' ? 'primary' : ($r['status'] === 'unused' ? 'secondary' : 'warning'))); ?>">
                        <?php echo ucfirst($r['status']); ?>
                    </span>
                </td>
                <td>
                    <?php
                    if (!empty($r['qr_code_path'])) {
                        echo '<a href="../view_res.php?id=' . (int)$r['id'] . '" target="_blank" rel="noopener">View QR</a>';
                    } else {
                        echo 'N/A';
                    }
                    ?>
                </td>
                <td>
                    <?php if (in_array($r['status'], ['pending', 'confirmed'], true)): ?>
                        <?php
                        // Auto-handle reservations created by the admin account (admin-as-user)
                        if (
                            ($_SERVER['HTTP_X_ADMIN_LIVE_REFRESH'] ?? '') !== 'true' &&
                            $r['status'] === 'pending' &&
                            isset($_SESSION['role']) && $_SESSION['role'] === 'admin' &&
                            isset($r['user_id']) && (int)$r['user_id'] === (int)$_SESSION['user_id']
                        ) {
                            $stmt = $pdo->prepare("UPDATE reservations SET status = 'confirmed' WHERE id = ? AND status = 'pending'");
                            $stmt->execute([(int)$r['id']]);
                            $r['status'] = 'confirmed';
                            echo '<span class="badge bg-success">Confirmed</span>';
                            ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="res_id" value="<?php echo (int)$r['id']; ?>">
                                <button type="submit" name="cancel" class="btn btn-warning btn-sm" data-confirm="Cancel this reservation?">Cancel</button>
                            </form>
                            <?php
                        } else {
                        ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="res_id" value="<?php echo $r['id']; ?>">
                        <?php if ($r['status'] === 'pending'): ?>
                            <button type="submit" name="confirm" class="btn btn-success btn-sm" <?php echo !$isWorkingHours ? 'disabled title="Only available 8:00 AM - 5:00 PM (Manila time)"' : ''; ?>>Confirm</button>
                        <?php endif; ?>
                                <button type="submit" name="cancel" class="btn btn-warning btn-sm" data-confirm="Cancel this reservation?">Cancel</button>
                            </form>
                        <?php } ?>
                    <?php else: ?>
                        <span class="text-muted">Handled</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
                    </tbody>
                    </table>
                </div>
            </div>
        </section>
    <?php endif; ?>
    </div>
    </section>

    <div class="container-fluid admin-reservations-content mb-3 mt-3">
        <a href="index.php" class="btn btn-secondary">← Back to Dashboard</a>
    </div>
</main>

<div style="height: 1px;"></div>
<script>
(function () {
    const select = document.getElementById('reservationMonthFilter');
    const container = document.getElementById('reservationsTableContainer');
    if (!select || !container) return;
    select.addEventListener('change', function () {
        const month = select.value;
        fetch('reservations.php?month=' + encodeURIComponent(month) + '&partial=1', { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.text(); })
            .then(function (html) { container.innerHTML = html; })
            .catch(function () { window.location.href = 'reservations.php?month=' + encodeURIComponent(month); });
    });
})();
</script>
<?php require '../footer.php'; ?>

