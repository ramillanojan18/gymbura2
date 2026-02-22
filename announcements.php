<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

// Fetch all active members
$membersStmt = $db->query("SELECT id, first_name, last_name, email FROM users WHERE role = 'member' AND status = 'active' ORDER BY last_name");
$members = $membersStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch members expiring in exactly 3 days
$expiringStmt = $db->query("
    SELECT u.id, u.first_name, u.last_name, u.email, s.end_date 
    FROM users u 
    JOIN subscriptions s ON u.id = s.member_id 
    WHERE u.role = 'member' 
    AND s.status = 'active' 
    AND s.end_date = DATE_ADD(CURDATE(), INTERVAL 3 DAY)
");
$expiringMembers = $expiringStmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);
    $target = $_POST['recipient_group'] ?? 'all';
    $specificMemberId = (int)$_POST['member_id'] ?? 0;
    $externalEmail = trim($_POST['external_email'] ?? '');

    if (empty($subject) || empty($message)) {
        $error = "Subject and message are required.";
    } else {
        $recipients = [];
        
        if ($target === 'external' && !empty($externalEmail)) {
            // Handle External Email
            if (filter_var($externalEmail, FILTER_VALIDATE_EMAIL)) {
                $recipients[] = ['id' => null, 'email' => $externalEmail];
            } else {
                $error = "Invalid external email address.";
            }
        } elseif ($target === 'individual' && $specificMemberId > 0) {
            $stmt = $db->prepare("SELECT id, email FROM users WHERE id = ?");
            $stmt->execute([$specificMemberId]);
            $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($target === 'expiring') {
            $recipients = $expiringMembers;
        } else {
            $recipients = $members;
        }

        if (empty($error)) {
            $sentCount = 0;
            foreach ($recipients as $recipient) {
                $subjectHeader = strtoupper($subject);
                
                // Professional Gym-Themed Email Design
                $emailBody = "
                <div style='background-color: #F9F9F7; padding: 40px 10px; font-family: \"Segoe UI\", Helvetica, Arial, sans-serif;'>
                    <div style='max-width: 600px; margin: 0 auto; background-color: #FFFFFF; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.1); border: 1px solid #EAEAEA;'>
                        <div style='background-color: #6A3336; padding: 30px; text-align: center; border-bottom: 5px solid #4A2325;'>
                            <h1 style='color: #FFFFFF; margin: 0; font-size: 26px; letter-spacing: 2px; text-transform: uppercase; font-weight: 800;'>GYMBURA</h1>
                            <p style='color: #EAEAEA; margin: 5px 0 0 0; font-size: 12px; letter-spacing: 1px;'>STRENGTH • COMMUNITY • EXCELLENCE</p>
                        </div>
                        <div style='padding: 30px 40px 10px 40px; text-align: center;'>
                            <h2 style='color: #2C2C2C; margin: 0; font-size: 20px; line-height: 1.4;'>$subjectHeader</h2>
                            <div style='width: 50px; height: 3px; background-color: #6A3336; margin: 15px auto;'></div>
                        </div>
                        <div style='padding: 10px 40px 40px 40px;'>
                            <div style='color: #444444; font-size: 16px; line-height: 1.8; white-space: pre-wrap; word-wrap: break-word;'>$message</div>
                            <div style='margin-top: 40px; padding: 20px; background-color: #FBF6F6; border-radius: 8px; border-left: 4px solid #6A3336;'>
                                <p style='margin: 0; font-size: 14px; color: #6A3336; font-weight: bold; font-style: italic;'>\"The only bad workout is the one that didn't happen.\"</p>
                            </div>
                        </div>
                        <div style='background-color: #F8F9FA; padding: 25px; text-align: center; border-top: 1px solid #EAEAEA;'>
                            <p style='color: #999; font-size: 11px; margin: 0;'><b>Gymbura Fitness Center</b><br>&copy; " . date('Y') . " Gymbura. All rights reserved.</p>
                        </div>
                    </div>
                </div>";

                if (sendEmail($recipient['email'], $subject, $emailBody)) {
                    $sentCount++;
                    // Only log to DB if recipient is a member (has an ID)
                    if ($recipient['id']) {
                        $notifStmt = $db->prepare("INSERT INTO notifications (staff_id, member_id, subject, message) VALUES (?, ?, ?, ?)");
                        $notifStmt->execute([$_SESSION['user_id'], $recipient['id'], $subject, $message]);
                    }
                }
            }
            $success = "Sent successfully to $sentCount recipient(s).";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcements | Gymbura</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        :root { --brand-maroon: #6A3336; --bg-page: #F9F9F7; }
        body { background-color: var(--bg-page); padding-top: 90px; }
        .btn-maroon { background-color: var(--brand-maroon); color: white; }
        .template-card { cursor: pointer; transition: 0.3s; border-left: 4px solid transparent; }
        .template-card:hover { border-left: 4px solid var(--brand-maroon); background: #fdf8f8; }
        .navbar { background: white; border-bottom: 1px solid #eee; }
    </style>
</head>
<body>
    
    <!-- NAVBAR -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
                <img src="../assets/img/logo.jpg" alt="Logo" style="height: 65px; width: auto;">
                GYMBURA <span class="badge bg-secondary ms-2 text-white" style="font-size: 0.7rem;">STAFF</span>
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#staffNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="staffNav">
                <ul class="navbar-nav ms-auto align-items-lg-center">
                    <li class="nav-item"><a class="nav-link" href="home.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="members.php">Members</a></li>
                    <li class="nav-item"><a class="nav-link" href="enroll_member.php">Enroll</a></li>
                    <li class="nav-item"><a class="nav-link" href="walkin.php">Walk-in</a></li>
                     <li class="nav-item"><a class="nav-link active" href="announcements.php">Announcement</a></li>
                     <li class="nav-item active"><a class="nav-link" href="staff_profile.php"><i class="bi bi-person-circle"></i></a></li> <!-- Profile Icon -->
                    <li class="nav-item ms-lg-4 mt-3 mt-lg-0">
                        <a href="../logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <div class="row g-4">
            
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                    <div class="card-header bg-white fw-bold py-3">⚡ Quick Templates</div>
                    <div class="card-body p-0">
                        <div class="p-3 border-bottom template-card" onclick="loadTemplate('promo')">
                            <h6 class="mb-1"><i class="bi bi-tag-fill text-danger me-2"></i>Flash Sale Promo</h6>
                            <small class="text-muted">Broadcast a 20% discount message.</small>
                        </div>
                        <div class="p-3 border-bottom template-card" onclick="loadTemplate('maintenance')">
                            <h6 class="mb-1"><i class="bi bi-tools text-primary me-2"></i>Gym Maintenance</h6>
                            <small class="text-muted">Notify about temporary closures.</small>
                        </div>
                        <div class="p-3 template-card" onclick="loadTemplate('renewal')">
                            <h6 class="mb-1"><i class="bi bi-clock-history text-warning me-2"></i>Renewal Reminder</h6>
                            <small class="text-muted">Standard 3-day expiry notice.</small>
                        </div>
                    </div>
                </div>

                <div class="alert alert-info border-0 shadow-sm small">
                    <i class="bi bi-info-circle me-2"></i>
                    <strong>Expiring Soon:</strong> There are currently <b><?php echo count($expiringMembers); ?></b> members whose subscription ends in 3 days.
                </div>
            </div>

            <div class="col-lg-8">
                <?php if ($success): ?>
                    <div class="alert alert-success border-0 shadow-sm mb-4"><i class="bi bi-check-circle-fill me-2"></i> <?php echo $success; ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger border-0 shadow-sm mb-4"><?php echo $error; ?></div>
                <?php endif; ?>

                <div class="card border-0 shadow-sm rounded-4 p-4">
                    <form method="POST">
                       <div class="row g-3 mb-3">
    <div class="col-md-6">
        <label class="form-label fw-bold">1. Select Recipient Group</label>
        <select class="form-select" name="recipient_group" id="recipient_group" onchange="toggleInputs()">
            <option value="all">Send to All Active Members</option>
            <option value="expiring">Members Expiring in 3 Days (<?php echo count($expiringMembers); ?>)</option>
            <option value="individual">Individual Member</option>
            <option value="external">External Email (Outside Database)</option>
        </select>
    </div>

    <div class="col-md-6" id="individual_select" style="display:none;">
        <label class="form-label fw-bold">Select Member</label>
        <select class="form-select" name="member_id">
            <?php foreach ($members as $m): ?>
                <option value="<?php echo $m['id']; ?>"><?php echo htmlspecialchars($m['last_name'].', '.$m['first_name']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-md-6" id="external_input" style="display:none;">
        <label class="form-label fw-bold">Recipient Email</label>
        <input type="email" class="form-control" name="external_email" placeholder="email@example.com">
    </div>
</div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">2. Message Details</label>
                            <input type="text" class="form-control mb-2" name="subject" id="subject" placeholder="Subject" required>
                            <textarea class="form-control" name="message" id="message" rows="8" placeholder="Write your message here..." required></textarea>
                        </div>

                        <button type="submit" class="btn btn-maroon px-5 py-2">
                            <i class="bi bi-send me-2"></i> Send Broadcast
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<script>
    function toggleInputs() {
        const group = document.getElementById('recipient_group').value;
        document.getElementById('individual_select').style.display = (group === 'individual') ? 'block' : 'none';
        document.getElementById('external_input').style.display = (group === 'external') ? 'block' : 'none';
    }

    function loadTemplate(type) {
        const subject = document.getElementById('subject');
        const message = document.getElementById('message');
        const group = document.getElementById('recipient_group');

        if (type === 'promo') {
            subject.value = "🔥 Gymbura Flash Sale: 20% OFF!";
            message.value = "Hello!\n\nWe are excited to announce a limited-time flash sale at Gymbura Fitness Center.\n\nRenew or sign up this week and get 20% off on all monthly plans!\n\nDon't miss out on this chance to save while staying fit.";
            group.value = "all";
        } else if (type === 'maintenance') {
            subject.value = "📢 Scheduled Maintenance Notice";
            message.value = "Dear Members,\n\nPlease be advised that the gym will be closed for maintenance on [Date]. We are upgrading our equipment to serve you better.\n\nThank you for your patience!";
            group.value = "all";
        } else if (type === 'renewal') {
            subject.value = "⏰ Membership Expiring Soon - Gymbura";
            message.value = "Hi there!\n\nThis is a friendly reminder from Gymbura Fitness Center. Your membership is scheduled to expire in 3 days.\n\nPlease visit the front desk to renew your subscription and continue your fitness journey without interruption!";
            group.value = "expiring";
        }
        toggleInputs();
    }
</script>
</body>
</html>
   <style>
        /* --- THEME VARIABLES --- */
        :root {
            --bg-page: #F9F9F7;
            --bg-surface: #FFFFFF;
            --brand-maroon: #6A3336;
            --brand-dark: #2C2C2C;
            --border-subtle: #EAEaea;
            --text-muted: #666;
        }

        body {
            background-color: var(--bg-page);
            font-family: 'Segoe UI', sans-serif;
            padding-top: 80px;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        /* --- NAVBAR --- */
        .navbar {
            background-color: var(--bg-surface);
            border-bottom: 1px solid var(--border-subtle);
            height: 80px;
        }
        .navbar-brand {
            font-weight: 700;
            color: var(--brand-maroon) !important;
            letter-spacing: 0.5px;
            font-size: 1.4rem;
        }
        .nav-link {
            color: var(--text-muted) !important;
            font-weight: 500;
            font-size: 1rem;
            padding: 0 15px !important;
            height: 80px;
            display: flex;
            align-items: center;
            position: relative;
            transition: color 0.3s;
        }
        .nav-link:hover { color: var(--brand-maroon) !important; }
        .nav-link.active { color: var(--brand-maroon) !important; font-weight: 700; }
        .nav-link.active::after {
            content: '';
            position: absolute; bottom: 24px; left: 0;
            width: 100%; height: 3px;
            background-color: var(--brand-maroon);
        }

        .btn-logout {
            border: 1px solid var(--border-subtle);
            color: var(--brand-dark);
            padding: 8px 24px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 0.95rem;
            transition: all 0.2s;
        }
        .btn-logout:hover {
            background-color: #f8f8f8;
            border-color: #ccc;
            color: var(--brand-maroon);
        }

        /* --- FORM CARD --- */
        .form-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.03);
            max-width: 700px;
            margin: 0 auto;
        }
        
        .card-header-custom {
            padding: 20px 30px;
            background-color: #fcfcfc;
            border-bottom: 1px solid var(--border-subtle);
            font-weight: 700;
            color: var(--brand-dark);
        }

        .form-label {
            font-weight: 600;
            color: var(--brand-dark);
            font-size: 0.9rem;
        }
        .form-control, .form-select {
            border-color: var(--border-subtle);
            padding: 10px 15px;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--brand-maroon);
            box-shadow: 0 0 0 0.2rem rgba(106, 51, 54, 0.15);
        }

        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
            padding: 12px 30px;
            font-weight: 600;
            border-radius: 6px;
            transition: background 0.2s;
            width: 100%;
        }
        .btn-maroon:hover { background-color: #55292b; color: white; }

        /* Footer */
        footer {
            background-color: var(--bg-surface);
            border-top: 1px solid var(--border-subtle);
            padding: 30px 0;
            margin-top: auto;
            color: var(--text-muted);
            font-size: 0.9rem;
            text-align: center;
        }
        
        @media (max-width: 991px) {
            .navbar { height: auto; padding: 10px 0; }
            .nav-link { height: auto; padding: 10px 0 !important; }
            .nav-link.active::after { display: none; }
        }
    </style>