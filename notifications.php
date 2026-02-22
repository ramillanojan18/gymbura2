<?php
session_start();
require_once '../includes/functions.php';
checkRole('member');

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];

// 1. Fetch the member's account creation date
$userStmt = $db->prepare("SELECT created_at FROM users WHERE id = :id");
$userStmt->execute(['id' => $userId]);
$userCreatedDate = $userStmt->fetchColumn();

/**
 * 2. Fetch notifications:
 * - Uses 'sent_at' based on your database screenshot.
 * - Filters for personal messages (member_id = :id) 
 * - OR global announcements (member_id IS NULL).
 * - Only shows messages sent ON or AFTER the user created their account.
 */
$notifStmt = $db->prepare("
    SELECT * FROM notifications 
    WHERE (member_id = :id OR member_id IS NULL)
    AND sent_at >= :join_date
    ORDER BY sent_at DESC
");

$notifStmt->execute([
    'id' => $userId,
    'join_date' => $userCreatedDate
]);

$notifications = $notifStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | Gymbura</title>
    
    <!-- Dependencies -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">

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

        /* --- NOTIFICATION LIST --- */
        .notif-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.02);
        }

        /* Clickable Item Styling */
        .notif-item {
            padding: 20px 25px;
            border-bottom: 1px solid var(--border-subtle);
            display: flex;
            align-items: flex-start;
            gap: 20px;
            transition: all 0.2s ease;
            cursor: pointer; /* Change cursor to pointer */
            position: relative;
        }
        
        .notif-item:last-child { border-bottom: none; }
        
        /* Hover Effect */
        .notif-item:hover { 
            background-color: #fff9f9; /* Very light maroon tint */
            border-left: 4px solid var(--brand-maroon);
            padding-left: 21px; /* Adjust padding to account for border */
        }

        .notif-icon-box {
            width: 50px; height: 50px;
            border-radius: 50%;
            background-color: #f8f9fa;
            color: var(--brand-maroon);
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
            font-size: 1.2rem;
            border: 1px solid #eee;
        }

        .notif-content h5 {
            font-size: 1rem;
            font-weight: 700;
            color: var(--brand-dark);
            margin-bottom: 5px;
        }
        
        /* Message Preview (Truncated) */
        .notif-preview {
            font-size: 0.95rem;
            color: #666;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 600px;
        }

        .notif-date-badge {
            font-size: 0.8rem;
            color: #888;
            border: 1px solid #eee;
            padding: 4px 8px;
            border-radius: 6px;
            background: #fff;
            white-space: nowrap;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }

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
            .notif-item { flex-direction: column; align-items: flex-start; gap: 10px; }
            .notif-icon-box { display: none; } /* Hide icon on mobile to save space */
            .notif-preview { white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        }
    </style>
</head>
<body>

    <!-- NAVBAR -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
                <img src="../assets/img/logo.jpg" alt="Logo" style="height: 65px; width: auto;">
                GYMBURA
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-lg-center">
                    <li class="nav-item"><a class="nav-link" href="home.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="goals.php">Goals</a></li>
                    <li class="nav-item"><a class="nav-link" href="attendance.php">Attendance</a></li>
                    <li class="nav-item"><a class="nav-link active" href="notifications.php">Notifications</a></li>
                    <li class="nav-item"><a class="nav-link" href="profile.php"><i class="bi bi-person-circle"></i></a></li> <!-- Profile as icon -->
                    <li class="nav-item ms-lg-4 mt-3 mt-lg-0">
                        <a href="../logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <div class="container py-4">
        
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Notifications</h2>
                <p class="text-muted mb-0">Click on a notification to view details.</p>
            </div>
            <a href="home.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>

        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="notif-card">
                    
                    <?php if (empty($notifications)): ?>
                        <div class="empty-state">
                            <i class="bi bi-bell-slash display-4 mb-3 d-block opacity-25"></i>
                            <h5>No notifications yet</h5>
                            <p>You're all caught up!</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($notifications as $n): 
                            $icon = 'bi-bell-fill';
                            $subj = strtolower($n['subject']);
                            if(strpos($subj, 'payment') !== false) $icon = 'bi-receipt';
                            if(strpos($subj, 'schedule') !== false) $icon = 'bi-calendar-event';
                            if(strpos($subj, 'welcome') !== false) $icon = 'bi-emoji-smile';

$dateStr = !empty($n['sent_at']) ? date('M d, Y h:i A', strtotime($n['sent_at'])) : 'Recent';                            $fullMessage = nl2br(htmlspecialchars($n['message']));
                        ?>
                            <!-- Clickable Row -->
                            <div class="notif-item" onclick="viewNotification(this)" 
                                 data-subject="<?php echo htmlspecialchars($n['subject']); ?>" 
                                 data-date="<?php echo $dateStr; ?>"
                                 data-message="<?php echo htmlspecialchars($n['message']); ?>"> <!-- Send raw message to JS -->
                                
                                <div class="notif-icon-box">
                                    <i class="bi <?php echo $icon; ?>"></i>
                                </div>
                                
                                <div class="w-100">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <h5 class="mb-0"><?php echo htmlspecialchars($n['subject']); ?></h5>
                                        <span class="notif-date-badge"><?php echo $dateStr; ?></span>
                                    </div>
                                    <!-- Truncated Preview -->
                                    <div class="notif-preview">
                                        <?php echo htmlspecialchars($n['message']); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                </div>
            </div>
        </div>

    </div>

    <!-- NOTIFICATION MODAL -->
    <div class="modal fade" id="notifModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header text-white" style="background-color: var(--brand-maroon);">
                    <h5 class="modal-title" id="modalSubject">Subject</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3 text-muted small" id="modalDate"></div>
                    <div id="modalMessage" style="white-space: pre-line; line-height: 1.6; color: #333;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- FOOTER -->
    <footer>
        <div class="container">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> Gymbura Member Panel. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Function to handle click and open modal
        function viewNotification(element) {
            // Retrieve data from data attributes
            const subject = element.getAttribute('data-subject');
            const date = element.getAttribute('data-date');
            const message = element.getAttribute('data-message');

            // Populate Modal
            document.getElementById('modalSubject').textContent = subject;
            document.getElementById('modalDate').textContent = date;
            document.getElementById('modalMessage').textContent = message;

            // Show Modal
            var myModal = new bootstrap.Modal(document.getElementById('notifModal'));
            myModal.show();
        }
    </script>
</body>
</html>