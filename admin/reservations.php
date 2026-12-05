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
$reservationHistory = [];
$currentReservations = [];
$today = date('Y-m-d');
foreach ($reservations as $reservation) {
    if (($reservation['reserve_date'] ?? '') < $today) {
        $reservationHistory[] = $reservation;
    } else {
        $currentReservations[] = $reservation;
    }
}
$reservations = $currentReservations;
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
$reservationsByMonth = $groupReservationsByMonth($reservations);
$reservationHistoryByMonth = $groupReservationsByMonth($reservationHistory, true);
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
            <span class="badge text-bg-primary"><?php echo count($reservations); ?> current</span>
            <span class="badge text-bg-secondary"><?php echo count($reservationHistory); ?> history</span>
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
    <div class="card-header admin-section-heading">
        <span><i class="bi bi-list-check me-2"></i>Current and upcoming reservations</span>
    </div>
    <div class="card-body">
    <?php if (empty($reservationsByMonth)): ?>
        <p class="text-muted text-center py-3 mb-0">There are no current or upcoming reservations.</p>
    <?php else: ?>
        <?php foreach ($reservationsByMonth as $monthKey => $monthReservations): ?>
            <?php $monthLabel = $monthKey === 'unknown' ? 'Date not set' : (new DateTimeImmutable($monthKey . '-01'))->format('F Y'); ?>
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
                if ($reservationStart !== '' && $reservationStart !== '00:00:00') {
                    $reservationStart = date('g:i A', strtotime($reservationStart));
                }
                $reservationEnd = $r['end_time'] ?? '';
                if ($reservationEnd === '00:00:00') {
                    $reservationEnd = '—';
                } elseif ($reservationEnd !== '') {
                    $reservationEnd = date('g:i A', strtotime($reservationEnd));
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
                        <span class="badge bg-<?php 
                            $st = $r['status'];
                            if (in_array($st, ['confirmed', 'on going', 'used'], true)) echo 'success';
                            elseif ($st === 'cancelled') echo 'danger';
                            elseif ($st === 'pending') echo 'warning text-dark';
                            elseif ($st === 'unused') echo 'secondary';
                            else echo 'secondary';
                        ?>">
                            <?php echo ucfirst($r['status']); ?>
                        </span>
                    </td>
                    <td>
                        <?php
                        if (!empty($r['qr_code_path'])) {
                            echo '<button type="button" class="btn btn-sm btn-outline-primary" data-qr-reservation-id="' . (int)$r['id'] . '"><i class="bi bi-qr-code me-1"></i>View QR</button>';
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
        <?php endforeach; ?>
    <?php endif; ?>
    </div>
    </section>

    <section class="card reservations-table-card mt-4">
    <div class="card-header admin-section-heading">
        <span><i class="bi bi-clock-history me-2"></i>Reservation history (past days)</span>
    </div>
    <div class="card-body">
    <?php if (empty($reservationHistory)): ?>
        <p class="text-muted mb-0">There are no reservations from past days.</p>
    <?php else: ?>
            <?php foreach ($reservationHistoryByMonth as $monthKey => $monthReservations): ?>
                <?php $monthLabel = $monthKey === 'unknown' ? 'Date not set' : (new DateTimeImmutable($monthKey . '-01'))->format('F Y'); ?>
                <section class="card reservation-month-group">
                    <div class="card-header forecast-report-month-heading">
                        <h4><?php echo htmlspecialchars($monthLabel, ENT_QUOTES, 'UTF-8'); ?></h4>
                        <span><?php echo count($monthReservations); ?> reservation<?php echo count($monthReservations) === 1 ? '' : 's'; ?></span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped admin-data-table reservations-data-table" data-pagination-page-size="10" data-pagination-label="<?php echo htmlspecialchars('Reservation history for ' . $monthLabel, ENT_QUOTES, 'UTF-8'); ?>">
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
                                </tr>
                            </thead>
                            <tbody>
                <?php foreach ($monthReservations as $r): ?>
                <?php
                $reservationStart = $r['start_time'] ?? '';
                if ($reservationStart === '' || $reservationStart === '00:00:00') {
                    $reservationStart = $r['reserve_time'] ?? '';
                }
                if ($reservationStart !== '' && $reservationStart !== '00:00:00') {
                    $reservationStart = date('g:i A', strtotime($reservationStart));
                }
                $reservationEnd = $r['end_time'] ?? '';
                if ($reservationEnd === '00:00:00') {
                    $reservationEnd = '—';
                } elseif ($reservationEnd !== '') {
                    $reservationEnd = date('g:i A', strtotime($reservationEnd));
                }
                ?>
                <tr>
                    <td><?php echo (int)$r['id']; ?></td>
                    <td><?php echo htmlspecialchars($r['username']); ?></td>
                    <td><?php echo htmlspecialchars($r['facility']); ?></td>
                    <td><?php echo htmlspecialchars($r['reserve_date'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($reservationStart); ?></td>
                    <td><?php echo htmlspecialchars($reservationEnd); ?></td>
                    <td><?php echo htmlspecialchars($r['reason'] ?? ''); ?></td>
                    <td>
                        <span class="badge bg-<?php 
                            $st = $r['status'];
                            if (in_array($st, ['confirmed', 'on going', 'used'], true)) echo 'success';
                            elseif ($st === 'cancelled') echo 'danger';
                            elseif ($st === 'pending') echo 'warning text-dark';
                            elseif ($st === 'unused') echo 'secondary';
                            else echo 'secondary';
                        ?>">
                            <?php echo htmlspecialchars(ucfirst($r['status'])); ?>
                        </span>
                    </td>
                    <td>
                        <?php if (!empty($r['qr_code_path'])): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-qr-reservation-id="<?php echo (int)$r['id']; ?>"><i class="bi bi-qr-code me-1"></i>View QR</button>
                        <?php else: ?>
                            N/A
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                            </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            <?php endforeach; ?>
    <?php endif; ?>
    </div>
    </section>
</div>

    <div class="container-fluid admin-reservations-content mb-3 mt-3">
        <a href="index.php" class="btn btn-secondary">← Back to Dashboard</a>
    </div>

    <!-- QR Code Modal -->
    <div class="modal fade" id="qrModal" tabindex="-1" aria-labelledby="qrModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="qrModalLabel"><i class="bi bi-qr-code me-2"></i>Reservation QR Code</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="qrModalContent" class="text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2 text-muted">Loading QR code...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <a id="qrModalDownload" class="btn btn-outline-primary" href="#" download style="display: none;">
                        <i class="bi bi-download me-2"></i>Download QR
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
    // QR Modal functionality - runs on each SPA view load via runPageScripts()
    (function () {
        console.log('[QR Modal] Script loaded');
        const qrModal = document.getElementById('qrModal');
        const qrModalContent = document.getElementById('qrModalContent');
        const qrModalDownload = document.getElementById('qrModalDownload');
        const qrModalLabel = document.getElementById('qrModalLabel');
        let modalInstance = null;

        console.log('[QR Modal] Elements:', { qrModal: !!qrModal, qrModalContent: !!qrModalContent, qrModalDownload: !!qrModalDownload, qrModalLabel: !!qrModalLabel });

        // Initialize Bootstrap modal
        if (qrModal && window.bootstrap) {
            modalInstance = new bootstrap.Modal(qrModal);
            console.log('[QR Modal] Bootstrap modal initialized');
        } else {
            console.warn('[QR Modal] Bootstrap not available or modal element missing');
        }

        // Handle all "View QR" buttons/links
        const qrButtons = document.querySelectorAll('[data-qr-reservation-id]');
        console.log('[QR Modal] Found buttons:', qrButtons.length);
        qrButtons.forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                const reservationId = this.getAttribute('data-qr-reservation-id');
                console.log('[QR Modal] Button clicked, reservationId:', reservationId);
                openQrModal(reservationId);
            });
        });

        async function openQrModal(reservationId) {
            console.log('[QR Modal] Opening modal for reservation:', reservationId);
            // Show loading state
            qrModalContent.innerHTML = `
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2 text-muted">Loading QR code...</p>
            `;
            qrModalDownload.style.display = 'none';
            qrModalLabel.innerHTML = '<i class="bi bi-qr-code me-2"></i>Reservation QR Code';

            if (modalInstance) {
                modalInstance.show();
            }

            try {
                const url = '../api_get_qr.php?id=' + encodeURIComponent(reservationId);
                console.log('[QR Modal] Fetching:', url);
                const response = await fetch(url);
                console.log('[QR Modal] Response status:', response.status);
                const data = await response.json();
                console.log('[QR Modal] Response data:', data);

                if (!response.ok) {
                    throw new Error(data.error || 'Failed to load QR code');
                }

                // Format status badge
                let statusClass = 'secondary';
                const status = data.status;
                if (['confirmed', 'on going', 'used'].includes(status)) statusClass = 'success';
                else if (status === 'cancelled') statusClass = 'danger';
                else if (status === 'pending') statusClass = 'warning text-dark';
                else if (status === 'unused') statusClass = 'secondary';

                // Build modal content
                let html = `
                    <div class="reservation-view-card-content">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h6 class="mb-1">Reservation #${data.id}</h6>
                                <span class="badge bg-${statusClass}">${status.charAt(0).toUpperCase() + status.slice(1)}</span>
                            </div>
                        </div>
                        <dl class="row reservation-view-details">
                            <dt class="col-sm-4">Facility</dt><dd class="col-sm-8">${escapeHtml(data.facility)}</dd>
                            <dt class="col-sm-4">Date</dt><dd class="col-sm-8">${escapeHtml(data.date_formatted)}</dd>
                            <dt class="col-sm-4">Time</dt><dd class="col-sm-8">${escapeHtml(data.start_time)} - ${escapeHtml(data.end_time)}</dd>
                            <dt class="col-sm-4">Purpose</dt><dd class="col-sm-8">${escapeHtml(data.purpose)}</dd>
                            <dt class="col-sm-4">Reserved by</dt><dd class="col-sm-8">${escapeHtml(data.full_name)} (${escapeHtml(data.username)})</dd>
                        </dl>
                `;

                if (data.has_qr && data.qr_code_url) {
                    console.log('[QR Modal] QR URL:', data.qr_code_url);
                    html += `
                        <div class="reservation-qr-panel mt-3">
                            <h6><i class="bi bi-qr-code me-2"></i>Reservation QR</h6>
                            <img class="reservation-qr-image" src="${escapeHtml(data.qr_code_url)}" alt="Reservation QR code" onload="console.log('[QR Modal] Image loaded')" onerror="console.error('[QR Modal] Image failed to load:', this.src)">
                            <p class="mb-0 text-muted">Show this code when checking in to the facility.</p>
                        </div>
                    `;
                    qrModalDownload.href = data.qr_code_url;
                    qrModalDownload.style.display = 'inline-flex';
                } else {
                    html += `
                        <div class="reservation-qr-panel mt-3 text-center text-muted">
                            <i class="bi bi-qr-code-scan fs-1"></i>
                            <p class="mt-2 mb-0">The QR code for this reservation is currently unavailable.</p>
                        </div>
                    `;
                    qrModalDownload.style.display = 'none';
                }

                html += '</div>';
                qrModalContent.innerHTML = html;

            } catch (error) {
                console.error('[QR Modal] Error:', error);
                qrModalContent.innerHTML = `
                    <div class="text-center text-danger">
                        <i class="bi bi-exclamation-triangle fs-1"></i>
                        <p class="mt-2">${escapeHtml(error.message)}</p>
                    </div>
                `;
            }
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    })();
    </script>
</main>

<div style="height: 1px;"></div>
<?php require '../footer.php'; ?>

