<?php
    $page_title = 'Profile';
    $body_class = 'profile-page';
    require 'auth.php';
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
    require 'header.php';
?>
<?php
    $user = getCurrentUser();
    $reservationActionMessage = null;
    $profileMessage = null;
    $showProfilePhotoForm = false;
    if (empty($_SESSION['profile_image_csrf'])) {
        $_SESSION['profile_image_csrf'] = bin2hex(random_bytes(32));
    }

    if (isset($_POST['upload_profile_image'])) {
        $showProfilePhotoForm = true;
        $providedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($providedToken) || !hash_equals($_SESSION['profile_image_csrf'], $providedToken)) {
            $profileMessage = ['danger', 'Your session expired. Refresh the page and try again.'];
        } elseif (!isset($_FILES['profile_image']) || !is_array($_FILES['profile_image'])) {
            $profileMessage = ['danger', 'Choose a photo to upload.'];
        } else {
            $upload = $_FILES['profile_image'];
            if ($upload['error'] !== UPLOAD_ERR_OK) {
                if ($upload['error'] === UPLOAD_ERR_NO_FILE) {
                    $profileMessage = ['warning', 'Choose a photo to upload.'];
                } elseif ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE) {
                    $profileMessage = ['warning', 'The photo exceeds the server upload size limit.'];
                } else {
                    $profileMessage = ['danger', 'The photo could not be uploaded. Please try again.'];
                }
            } elseif ($upload['size'] > 5 * 1024 * 1024) {
                $profileMessage = ['warning', 'Choose an image smaller than 5 MB.'];
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($upload['tmp_name']);
                $imageInfo = getimagesize($upload['tmp_name']);
                $imageTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/gif' => 'gif',
                    'image/webp' => 'webp',
                ];

                if (!isset($imageTypes[$mimeType]) || $imageInfo === false || $imageInfo['mime'] !== $mimeType) {
                    $profileMessage = ['warning', 'Upload a valid JPG, PNG, GIF, or WebP image.'];
                } else {
                    $uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profile_pictures';
                    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                        $profileMessage = ['danger', 'The photo upload folder could not be created.'];
                    } else {
                        $filename = bin2hex(random_bytes(16)) . '.' . $imageTypes[$mimeType];
                        $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
                        if (!move_uploaded_file($upload['tmp_name'], $destination)) {
                            $profileMessage = ['danger', 'The photo could not be saved. Please try again.'];
                        } else {
                            $previousImage = $user['profile_image'] ?? '';
                            $imagePath = 'uploads/profile_pictures/' . $filename;
                            try {
                                $stmt = getDB()->prepare('UPDATE users SET profile_image = ? WHERE id = ?');
                                $stmt->execute([$imagePath, $user['id']]);
                                $user = getCurrentUser();
                                $profileMessage = ['success', 'Profile photo updated.'];
                            } catch (PDOException $exception) {
                                if (!unlink($destination)) {
                                    error_log('Unable to remove profile photo after database update failure: ' . $destination);
                                }
                                error_log('Profile photo database update failed: ' . $exception->getMessage());
                                $profileMessage = ['danger', 'The photo could not be saved to your profile. Please try again.'];
                            }

                            if ($profileMessage[0] === 'success'
                                && preg_match('~^uploads/profile_pictures/[a-f0-9]{32}\.(jpg|png|gif|webp)$~D', $previousImage)) {
                                $previousPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $previousImage);
                                if (is_file($previousPath) && !unlink($previousPath)) {
                                    error_log('Unable to remove replaced profile photo: ' . $previousPath);
                                }
                            }
                            if ($profileMessage[0] === 'success') {
                                $showProfilePhotoForm = false;
                            }
                        }
                    }
                }
            }
        }
    }

    if (isset($_POST['cancel_reservation'])) {
        $reservationId = filter_input(INPUT_POST, 'res_id', FILTER_VALIDATE_INT);
        if ($reservationId) {
            $pdo = getDB();
            $stmt = $pdo->prepare(
                "UPDATE reservations SET status = 'cancelled' " .
                "WHERE id = ? AND user_id = ? AND status IN ('pending', 'confirmed')"
            );
            $stmt->execute([$reservationId, $user['id']]);
            $reservationActionMessage = $stmt->rowCount() > 0
                ? ['success', 'Reservation cancelled.']
                : ['warning', 'This reservation could not be cancelled.'];
        } else {
            $reservationActionMessage = ['warning', 'This reservation could not be cancelled.'];
        }
    }

    if (isset($_POST['update'])) {
        if (!isValidGender($_POST['gender'] ?? null)) {
            $profileMessage = ['warning', 'Choose a valid gender before updating your profile.'];
        } else {
            $pdo = getDB();

            $first = trim((string)($_POST['first_name'] ?? ''));
            $middle = trim((string)($_POST['middle_name'] ?? ''));
            $last = trim((string)($_POST['last_name'] ?? ''));
            $suffix = trim((string)($_POST['suffix'] ?? ''));

            $fullName = trim(implode(' ', array_filter([$first, $middle, $last], fn($v) => $v !== '')));
            if ($suffix !== '') {
                $fullName = trim($fullName . ', ' . $suffix);
            }

            $stmt = $pdo->prepare("UPDATE users SET full_name = ?, first_name = ?, middle_name = ?, last_name = ?, suffix = ?, birthdate = ?, gender = ?, email = ?, phone = ? WHERE id = ?");
            $stmt->execute([
                $fullName,
                $first ?: null,
                $middle ?: null,
                $last ?: null,
                $suffix ?: null,
                !empty($_POST['birthdate']) ? $_POST['birthdate'] : null,
                $_POST['gender'],
                $_POST['email'],
                $_POST['phone'],
                $user['id']
            ]);

            $user = getCurrentUser();
            $profileMessage = ['success', 'Profile updated.'];
        }
    }

    require 'reservations.php';
    $res = getUserReservations();
?>
<nav class="navbar navbar-expand-md navbar-dark bg-primary sticky-top">
    <div class="container">
        <img src="images/aclc logo.png" alt="ACLC Logo" class="navbar-aclc-logo"><a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-building me-2"></i>ACLC Reservation</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <div class="navbar-nav ms-auto">
                <?php require __DIR__ . '/notifications_bar.php'; ?>
                <?php if (isLoggedIn()): ?>
                    <a class="nav-link" href="index.php"><i class="bi bi-house"></i> Home</a>
                    <a class="nav-link" href="profile.php"><i class="bi bi-person"></i> Profile</a>
                    <?php if (isAdmin()): ?>
                        <a class="nav-link" href="admin/"><i class="bi bi-gear"></i> Admin</a>
                    <?php endif; ?>
                    <a class="nav-link" href="logout.php" data-confirm="Are you sure you want to log out?"><i class="bi bi-box-arrow-right"></i> Logout (<?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>)</a>
                <?php else: ?>
                    <a class="nav-link btn btn-outline-light" href="login.php"><i class="bi bi-box-arrow-in-right me-1"></i>Sign in</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
    <main class="py-5 profile-main">
    <div class="container mt-4">
        <div class="profile-page-heading">
            <span class="profile-heading-icon"><i class="bi bi-person-badge"></i></span>
            <div>
                <h2 class="mb-1">My Profile, <?php echo htmlspecialchars($user['first_name'] ?? $user['username'] ?? 'User'); ?></h2>
                <p class="mb-0">Manage your personal information and view your reservations.</p>
            </div>
        </div>

        <?php if ($reservationActionMessage !== null): ?>
            <div class="alert alert-<?php echo htmlspecialchars($reservationActionMessage[0]); ?> alert-dismissible fade show profile-alert" role="status">
                <span class="profile-alert-icon"><i class="bi bi-<?php echo $reservationActionMessage[0] === 'success' ? 'check-circle' : ($reservationActionMessage[0] === 'danger' ? 'exclamation-triangle' : 'info-circle'); ?>"></i></span>
                <?php echo htmlspecialchars($reservationActionMessage[1]); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if ($profileMessage !== null): ?>
            <div class="alert alert-<?php echo htmlspecialchars($profileMessage[0]); ?> alert-dismissible fade show profile-alert" role="status">
                <span class="profile-alert-icon"><i class="bi bi-<?php echo $profileMessage[0] === 'success' ? 'check-circle' : ($profileMessage[0] === 'danger' ? 'exclamation-triangle' : 'info-circle'); ?>"></i></span>
                <?php echo htmlspecialchars($profileMessage[1]); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Stats Overview -->
        <div class="profile-stats-row row g-3 mb-4">
            <div class="col-md-4">
                <div class="profile-stat-card">
                    <span class="profile-stat-icon"><i class="bi bi-calendar2-check"></i></span>
                    <div class="profile-stat-content">
                        <span class="profile-stat-label">Total Reservations</span>
                        <span class="profile-stat-value"><?php echo count($res ?? []); ?></span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="profile-stat-card">
                    <span class="profile-stat-icon text-success"><i class="bi bi-check2-circle"></i></span>
                    <div class="profile-stat-content">
                        <span class="profile-stat-label">Upcoming</span>
                        <span class="profile-stat-value"><?php echo count(array_filter($res ?? [], fn($r) => $r['status'] === 'confirmed')); ?></span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="profile-stat-card">
                    <span class="profile-stat-icon text-primary"><i class="bi bi-patch-check"></i></span>
                    <div class="profile-stat-content">
                        <span class="profile-stat-label">Used</span>
                        <span class="profile-stat-value"><?php echo count(array_filter($res ?? [], fn($r) => $r['status'] === 'used')); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <section class="card profile-panel mb-4">
            <div class="card-header profile-panel-heading">
                <i class="bi bi-person-lines-fill me-2"></i>Personal information
            </div>
            <div class="card-body p-4">
        <div class="profile-photo-section">
            <?php if (!empty($user['profile_image'])): ?>
                <img class="profile-photo" src="<?php echo htmlspecialchars($user['profile_image'], ENT_QUOTES, 'UTF-8'); ?>?v=<?php echo (int)filemtime(__DIR__ . DIRECTORY_SEPARATOR . $user['profile_image']); ?>" alt="Your profile photo">
            <?php else: ?>
                <span class="profile-photo profile-photo-placeholder" aria-label="No profile photo">
                    <i class="bi bi-person-fill" aria-hidden="true"></i>
                </span>
            <?php endif; ?>
            <div class="profile-photo-controls">
                <button type="button" class="btn btn-outline-primary" id="profilePhotoToggle"
                    aria-expanded="<?php echo $showProfilePhotoForm ? 'true' : 'false'; ?>" aria-controls="profilePhotoFields">
                    <i class="bi bi-camera me-2" aria-hidden="true"></i><?php echo $showProfilePhotoForm ? 'Cancel' : (!empty($user['profile_image']) ? 'Change photo' : 'Add photo'); ?>
                </button>
                <form method="POST" enctype="multipart/form-data" class="profile-photo-form">
                    <div id="profilePhotoFields"<?php echo $showProfilePhotoForm ? '' : ' hidden'; ?>>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['profile_image_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                        <label class="form-label" for="profilePhotoUpload">Choose a photo</label>
                        <input class="form-control" type="file" id="profilePhotoUpload" name="profile_image" accept="image/jpeg,image/png,image/gif,image/webp" <?php echo $showProfilePhotoForm ? 'required' : 'disabled'; ?>>
                        <div class="form-text">JPG, PNG, GIF, or WebP. Maximum file size: 5 MB (subject to server limits).</div>
                        <button type="submit" name="upload_profile_image" class="btn btn-primary mt-3">
                            <i class="bi bi-upload me-2" aria-hidden="true"></i>Upload photo
                        </button>
                    </div>
                </form>
            </div>
            <script>
                (function () {
                    const toggle = document.getElementById('profilePhotoToggle');
                    const fields = document.getElementById('profilePhotoFields');
                    const fileInput = document.getElementById('profilePhotoUpload');
                    if (!toggle || !fields || !fileInput) return;

                    toggle.addEventListener('click', function () {
                        const isExpanded = toggle.getAttribute('aria-expanded') === 'true';
                        fields.hidden = isExpanded;
                        fileInput.disabled = isExpanded;
                        fileInput.required = !isExpanded;
                        toggle.setAttribute('aria-expanded', String(!isExpanded));
                        toggle.innerHTML = isExpanded
                            ? '<i class="bi bi-camera me-2" aria-hidden="true"></i><?php echo !empty($user['profile_image']) ? 'Change photo' : 'Add photo'; ?>'
                            : '<i class="bi bi-x-lg me-2" aria-hidden="true"></i>Cancel';
                    });
                })();
            </script>
        </div>
        <form method="POST" class="profile-edit-form">
            <div class="mb-3 profile-form-field profile-form-username">
                <label class="form-label">Username</label>
                <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['username']); ?>" disabled aria-label="Username">
            </div>
            <div class="mb-3 profile-form-field profile-form-name">
                <label class="form-label">Full Name</label>
                <div class="row g-2">
                    <div class="col-6 col-md-3">
                        <input type="text" class="form-control form-control-sm" name="first_name" placeholder="First" value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>" required>
                    </div>
                    <div class="col-6 col-md-3">
                        <input type="text" class="form-control form-control-sm" name="middle_name" placeholder="Middle" value="<?php echo htmlspecialchars($user['middle_name'] ?? ''); ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <input type="text" class="form-control form-control-sm" name="last_name" placeholder="Last" value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>" required>
                    </div>
                    <div class="col-6 col-md-3">
                        <input type="text" class="form-control form-control-sm" name="suffix" placeholder="Suffix (Jr.)" value="<?php echo htmlspecialchars($user['suffix'] ?? ''); ?>">
                    </div>
                </div>
            </div>


            <div class="mb-3 profile-form-field profile-form-contact">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Phone</label>
                            <input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="mb-3 profile-form-field profile-form-details">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Birthdate</label>
                            <input type="date" class="form-control" name="birthdate" value="<?php echo htmlspecialchars($user['birthdate'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Gender</label>
                            <select class="form-select" name="gender" required>
                                <?php $g = $user['gender'] ?? ''; ?>
                                <option value="" <?php echo ($g === '' || $g === null) ? 'selected' : ''; ?> disabled>Choose gender</option>
                                <option value="male" <?php echo ($g === 'male') ? 'selected' : ''; ?>>Male</option>
                                <option value="female" <?php echo ($g === 'female') ? 'selected' : ''; ?>>Female</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="profile-form-actions">
                <button type="submit" name="update" class="btn btn-primary"><i class="bi bi-check2-circle me-2"></i>Update Profile</button>
            </div>

        </form>
            </div>
        </section>

        <section class="card profile-panel">
            <div class="card-header profile-panel-heading d-flex align-items-center justify-content-between flex-wrap gap-2">
                <span><i class="bi bi-calendar2-check me-2"></i>My Reservations</span>
                <span class="badge text-bg-primary"><?php echo count($res ?? []); ?> total</span>
            </div>
            <div class="card-body p-4">
        <?php if (empty($res)): ?>
            <div class="profile-empty-state">
                <div class="profile-empty-icon"><i class="bi bi-calendar-x"></i></div>
                <p class="mb-0">You don't have any reservations yet.</p>
                <a href="index.php" class="btn btn-primary btn-sm mt-3"><i class="bi bi-building me-2"></i>Browse Facilities</a>
            </div>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table profile-reservations-table" data-pagination-page-size="10" data-pagination-label="My reservations">
            <thead><tr><th>Facility</th><th>Day</th><th>Start Time</th><th>End Time</th><th>Status</th><th>QR</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($res as $r): ?>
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
                    <td><?php echo htmlspecialchars($r['facility_name']); ?></td>
<td><?php echo htmlspecialchars($r['reserve_date'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($reservationStart); ?></td>
                    <td><?php echo htmlspecialchars($reservationEnd); ?></td>
                    <td><span class="badge bg-<?php 
                        $st = $r['status'];
                        if (in_array($st, ['confirmed', 'on going', 'used'], true)) echo 'success';
                        elseif ($st === 'cancelled') echo 'danger';
                        elseif ($st === 'pending') echo 'warning text-dark';
                        elseif ($st === 'unused') echo 'secondary';
                        else echo 'secondary';
                    ?>"><?php echo ucfirst($r['status']); ?></span></td>
<td><?php if ($r['status'] === 'cancelled'): ?>Cancelled<?php elseif (in_array($r['status'], ['confirmed', 'on going', 'used'], true) && $r['qr_code_path']): ?><button type="button" class="btn btn-sm btn-outline-primary" data-qr-reservation-id="<?php echo (int)$r['id']; ?>"><i class="bi bi-qr-code me-1"></i>View QR</button><?php elseif ($r['status'] === 'confirmed'): ?>QR unavailable<?php else: ?>QR on approval<?php endif; ?></td>
                    <td>
                        <?php if (in_array($r['status'], ['pending', 'confirmed'], true)): ?>
                            <form method="POST" class="d-inline" data-confirm="Cancel this reservation?">
                                <input type="hidden" name="res_id" value="<?php echo (int)$r['id']; ?>">
                                <button type="submit" name="cancel_reservation" class="btn btn-outline-danger btn-sm"><i class="bi bi-x-circle me-1"></i>Cancel</button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
            </div>
        </section>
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
    // QR Modal functionality
    (function () {
        function initQrModal() {
            console.log('[QR Modal Profile] Script loaded');
            const qrModal = document.getElementById('qrModal');
            const qrModalContent = document.getElementById('qrModalContent');
            const qrModalDownload = document.getElementById('qrModalDownload');
            const qrModalLabel = document.getElementById('qrModalLabel');
            let modalInstance = null;

            console.log('[QR Modal Profile] Elements:', { qrModal: !!qrModal, qrModalContent: !!qrModalContent, qrModalDownload: !!qrModalDownload, qrModalLabel: !!qrModalLabel });

            // Initialize Bootstrap modal
            if (qrModal && window.bootstrap) {
                modalInstance = new bootstrap.Modal(qrModal);
                console.log('[QR Modal Profile] Bootstrap modal initialized');
            } else {
                console.warn('[QR Modal Profile] Bootstrap not available or modal element missing');
            }

            // Handle all "View QR" buttons/links
            const qrButtons = document.querySelectorAll('[data-qr-reservation-id]');
            console.log('[QR Modal Profile] Found buttons:', qrButtons.length);
            qrButtons.forEach(function (el) {
                el.addEventListener('click', function (e) {
                    e.preventDefault();
                    const reservationId = this.getAttribute('data-qr-reservation-id');
                    console.log('[QR Modal Profile] Button clicked, reservationId:', reservationId);
                    openQrModal(reservationId);
                });
            });

            async function openQrModal(reservationId) {
                console.log('[QR Modal Profile] Opening modal for reservation:', reservationId);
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
                    const url = 'api_get_qr.php?id=' + encodeURIComponent(reservationId);
                    console.log('[QR Modal Profile] Fetching:', url);
                    const response = await fetch(url);
                    console.log('[QR Modal Profile] Response status:', response.status);
                    const data = await response.json();
                    console.log('[QR Modal Profile] Response data:', data);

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
                        console.log('[QR Modal Profile] QR URL:', data.qr_code_url);
                        html += `
                            <div class="reservation-qr-panel mt-3">
                                <h6><i class="bi bi-qr-code me-2"></i>Reservation QR</h6>
                                <img class="reservation-qr-image" src="${escapeHtml(data.qr_code_url)}" alt="Reservation QR code" onload="console.log('[QR Modal Profile] Image loaded')" onerror="console.error('[QR Modal Profile] Image failed to load:', this.src)">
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
                    console.error('[QR Modal Profile] Error:', error);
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
        }

        // Wait for Bootstrap to load (it's in footer)
        if (window.bootstrap) {
            initQrModal();
        } else {
            document.addEventListener('DOMContentLoaded', function () {
                // Give Bootstrap time to load from footer
                setTimeout(initQrModal, 100);
            });
        }
    })();
    </script>
</main>
<?php require 'footer.php'; ?>
