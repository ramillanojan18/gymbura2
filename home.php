<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';
$popupData = null; 

// --- ATTENDANCE LOGIC ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['attendance'])) {
    $idInput = trim($_POST['member_id']);
    $isWalkin = strpos($idInput, 'TEMP') === 0;

    if ($isWalkin) {
        $checkUsed = $db->prepare("SELECT id FROM attendance WHERE temporary_id = :temp_id");
        $checkUsed->execute(['temp_id' => $idInput]);
        
        if ($checkUsed->fetch()) {
            $error = "This Temporary ID has already been used. One-time use only.";
        } else {
            $name = 'Walk-in Customer';
            $memberId = null;
            $tempId = $idInput;
            $photo = '../assets/img/default_profile.jpg';
            $expiryMsg = "One-time Entry Pass";
            $isValid = true;
        }
    } else {
        $memberStmt = $db->prepare("
            SELECT u.*, s.end_date, s.status as sub_status 
            FROM users u 
            LEFT JOIN subscriptions s ON u.id = s.member_id 
            WHERE u.id = :id AND u.role = 'member'
            ORDER BY s.id DESC LIMIT 1
        ");
        $memberStmt->execute(['id' => (int)$idInput]);
        $member = $memberStmt->fetch(PDO::FETCH_ASSOC);

        if (!$member) {
            $error = "Member ID not found.";
        } else {
            $name = $member['first_name'] . ' ' . $member['last_name'];
            $photo = !empty($member['photo']) ? $member['photo'] : '../assets/img/default_profile.jpg';
            $memberId = $member['id'];
            $tempId = null;

            $today = date('Y-m-d');
            $isExpired = ($member['end_date'] < $today || strtolower($member['sub_status']) !== 'active');

            if ($isExpired) {
                $error = "Membership Expired!";
                $expiryMsg = "Expired on: " . date('M d, Y', strtotime($member['end_date']));
                $isValid = false;
            } else {
                $expiryMsg = "Expires on: " . date('M d, Y', strtotime($member['end_date']));
                $isValid = true;
                
                $checkStmt = $db->prepare("SELECT id FROM attendance WHERE user_id = :user_id AND DATE(check_in) = :today");
                $checkStmt->execute(['user_id' => $memberId, 'today' => $today]);
                if ($checkStmt->fetch()) {
                    $error = "Already checked in today.";
                    $isValid = false;
                }
            }
        }
    }

    if (!$error && $isValid) {
        $attendStmt = $db->prepare("INSERT INTO attendance (user_id, temporary_id, check_in) VALUES (:user_id, :temp_id, NOW())");
        $attendStmt->execute(['user_id' => $memberId, 'temp_id' => $tempId]);

        $logStmt = $db->prepare("INSERT INTO daily_logs (name, member_id, temporary_id, log_time) VALUES (:name, :member_id, :temp_id, NOW())");
        $logStmt->execute(['name' => $name, 'member_id' => $memberId, 'temp_id' => $tempId]);
        
        $success = "Welcome, $name!";
    }

    if (isset($name)) {
        $popupData = [
            'name' => $name,
            'photo' => $photo ?? '../assets/img/default_profile.jpg',
            'expiry' => $expiryMsg ?? '',
            'type' => $error ? 'danger' : 'success'
        ];
    }
}

// --- FETCH TODAY'S LOGS ---
$logsStmt = $db->query("
    SELECT l.*, u.photo 
    FROM daily_logs l 
    LEFT JOIN users u ON l.member_id = u.id 
    WHERE DATE(l.log_time) = CURDATE() 
    ORDER BY l.log_time DESC
");
$logs = $logsStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Staff Dashboard | Gymbura</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        :root { --brand-maroon: #6A3336; --bg-page: #F9F9F7; }
        body { background-color: var(--bg-page); padding-top: 100px; display: flex; flex-direction: column; min-height: 100vh; }
        
        .navbar { background-color: #fff; border-bottom: 1px solid #eaeaea; height: 80px; }
        .navbar-brand { font-weight: 700; color: var(--brand-maroon) !important; }
        .nav-link.active { color: var(--brand-maroon) !important; font-weight: 700; border-bottom: 3px solid var(--brand-maroon); }

        .attendance-input { padding: 15px; font-size: 1.1rem; border-radius: 8px; border: 1px solid #ddd; }
        .btn-log-attendance { background-color: #5D2E2E; color: white; padding: 15px; font-weight: 600; border-radius: 8px; width: 100%; border: none; }
        
        .logs-container { background: white; border-radius: 12px; border: 1px solid #eaeaea; overflow: hidden; }
        .log-row { padding: 15px 20px; border-bottom: 1px solid #f5f5f5; display: flex; justify-content: space-between; align-items: center; }
        .user-avatar { width: 45px; height: 45px; border-radius: 50%; object-fit: cover; border: 1px solid #eee; }
        
        .modal-content.success { border-left: 10px solid #198754; }
        .modal-content.danger { border-left: 10px solid #dc3545; }
        .popup-photo { width: 120px; height: 120px; border-radius: 50%; object-fit: cover; border: 5px solid #f8f9fa; }
        
        footer { background-color: #fff; border-top: 1px solid #eaeaea; padding: 20px 0; margin-top: auto; }
    </style>
</head>
<body>
    
    <nav class="navbar navbar-expand-lg fixed-top shadow-sm">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
                <img src="../assets/img/logo.jpg" alt="Logo" style="height: 50px;">
                GYMBURA <span class="badge bg-secondary ms-2 text-white" style="font-size: 0.7rem;">STAFF</span>
            </a>
            <div class="collapse navbar-collapse" id="staffNav">
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item"><a class="nav-link active" href="home.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="members.php">Members</a></li>
                    <li class="nav-item"><a class="nav-link" href="enroll_member.php">Enroll</a></li>
                    <li class="nav-item"><a class="nav-link" href="walkin.php">Walk-in</a></li>
                    <li class="nav-item"><a class="nav-link" href="announcements.php">Announcement</a></li>
                    <li class="nav-item"><a class="nav-link" href="staff_profile.php"><i class="bi bi-person-circle"></i></a></li>
                    <li class="nav-item ms-lg-3"><a href="../logout.php" class="btn btn-outline-dark btn-sm">Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm p-4 rounded-4 bg-white">
                    <h5 class="fw-bold mb-3">Quick Check-in</h5>
                    <?php if ($error): ?>
                        <div class="alert alert-danger small border-0 shadow-sm"><i class="bi bi-exclamation-circle me-2"></i><?php echo $error; ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                        <div class="alert alert-success small border-0 shadow-sm"><i class="bi bi-check-circle me-2"></i><?php echo $success; ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <input type="text" name="member_id" class="form-control attendance-input" placeholder="Scan or type ID..." autofocus required autocomplete="off">
                        </div>
                        <button type="submit" name="attendance" class="btn-log-attendance">
                            <i class="bi bi-box-arrow-in-right me-2"></i> LOG ATTENDANCE
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-lg-8">
                <h5 class="fw-bold mb-3 d-flex justify-content-between align-items-center">
                    Today's Activity
                    <span class="badge bg-light text-dark border fw-normal" style="font-size: 0.8rem;"><?php echo date('M d, Y'); ?></span>
                </h5>
                <div class="logs-container shadow-sm">
                    <?php if(empty($logs)): ?>
                        <div class="p-5 text-center text-muted">No one has checked in yet today.</div>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <div class="log-row">
                                <div class="d-flex align-items-center">
                                    <img src="<?php echo !empty($log['photo']) ? $log['photo'] : '../assets/img/default_profile.jpg'; ?>" class="user-avatar me-3">
                                    <div>
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($log['name']); ?></div>
                                        <div class="text-muted small">ID: <?php echo $log['member_id'] ?? $log['temporary_id']; ?></div>
                                    </div>
                                </div>
                                <span class="badge bg-light text-dark border"><?php echo date('h:i A', strtotime($log['log_time'])); ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="attendanceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content <?php echo $popupData['type'] ?? ''; ?> border-0 shadow-lg rounded-4">
                <div class="modal-body text-center p-5">
                    <?php if ($popupData): ?>
                        <img src="<?php echo $popupData['photo']; ?>" class="popup-photo shadow-sm mb-3">
                        <h2 class="fw-bold"><?php echo htmlspecialchars($popupData['name']); ?></h2>
                        <p class="fs-5 <?php echo $popupData['type'] == 'success' ? 'text-success' : 'text-danger'; ?> fw-bold">
                            <?php echo $error ? $error : 'Check-in Successful'; ?>
                        </p>
                        <hr class="my-4 opacity-50">
                        <p class="text-muted mb-0"><?php echo $popupData['expiry']; ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <footer>
        <div class="container text-center">
            <p class="mb-0 text-muted">&copy; <?php echo date('Y'); ?> Gymbura Fitness. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        <?php if ($popupData): ?>
            const attendModal = new bootstrap.Modal(document.getElementById('attendanceModal'));
            attendModal.show();
            setTimeout(() => { attendModal.hide(); }, 5000);
        <?php endif; ?>
    </script>
</body>
</html>