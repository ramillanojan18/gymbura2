<?php
session_start();
require_once '../includes/functions.php';
checkRole('member');

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];

// --- 1. DATE LOGIC ---
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year  = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Validate
if ($month < 1 || $month > 12) { $month = (int)date('m'); }
if ($year < 2000 || $year > 2100) { $year = (int)date('Y'); }

// Navigation
$prevMonth = $month - 1; $prevYear = $year;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }

$nextMonth = $month + 1; $nextYear = $year;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

// --- 2. DATABASE QUERIES ---

// A. Calendar Data
$stmt = $db->prepare("
    SELECT DATE(check_in) as date, DATE_FORMAT(check_in, '%h:%i %p') as time_in 
    FROM attendance 
    WHERE user_id = :id AND MONTH(check_in) = :m AND YEAR(check_in) = :y
");
$stmt->execute(['id' => $userId, 'm' => $month, 'y' => $year]);
$calendarData = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $calendarData[$row['date']] = $row['time_in'];
}

// B. Summary Stats
$statStmt = $db->prepare("SELECT COUNT(DISTINCT DATE(check_in)) FROM attendance WHERE user_id = :id");
$statStmt->execute(['id' => $userId]);
$totalLifetime = $statStmt->fetchColumn();

// C. Sidebar Log (Last 10 entries)
$logStmt = $db->prepare("
    SELECT DATE_FORMAT(check_in, '%M %d, %Y') as date_fmt, DATE_FORMAT(check_in, '%h:%i %p') as time_fmt 
    FROM attendance 
    WHERE user_id = :id 
    ORDER BY check_in DESC LIMIT 10
");
$logStmt->execute(['id' => $userId]);
$recentLogs = $logStmt->fetchAll(PDO::FETCH_ASSOC);

// D. Full History (For Modal)
$historyStmt = $db->prepare("
    SELECT DATE_FORMAT(check_in, '%Y-%m-%d') as raw_date,
           DATE_FORMAT(check_in, '%M %d, %Y') as date_fmt, 
           DATE_FORMAT(check_in, '%h:%i %p') as time_fmt 
    FROM attendance 
    WHERE user_id = :id 
    ORDER BY check_in DESC
");
$historyStmt->execute(['id' => $userId]);
$fullHistory = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

// Helpers
$monthName = date('F', mktime(0, 0, 0, $month, 10));
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$firstDayOfWeek = (int)date('w', strtotime("$year-$month-01"));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance | Gymbura</title>
    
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
            padding-top: 80px; /* Header space */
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

        /* --- CALENDAR CARD --- */
        .calendar-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            overflow: hidden;
        }
        
        .calendar-controls {
            padding: 20px;
            border-bottom: 1px solid var(--border-subtle);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: #fff;
        }

        .table-calendar {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }
        .table-calendar th {
            text-align: center;
            font-size: 0.8rem;
            text-transform: uppercase;
            color: var(--brand-maroon);
            padding: 15px 0;
            background: #fafafa;
            border-bottom: 1px solid var(--border-subtle);
        }
        .table-calendar td {
            height: 100px;
            border-right: 1px solid var(--border-subtle);
            border-bottom: 1px solid var(--border-subtle);
            vertical-align: top;
            padding: 8px;
            background-color: #fff;
        }
        .table-calendar td:hover { background-color: #fdfdfd; }

        .day-num { font-size: 0.9rem; font-weight: 600; color: #aaa; }
        
        .is-today { background-color: rgba(106, 51, 54, 0.03) !important; }
        .is-today .day-num { color: var(--brand-maroon); font-weight: 800; }

        .check-in-badge {
            display: block;
            margin-top: 8px;
            background-color: var(--brand-maroon);
            color: white;
            font-size: 0.7rem;
            padding: 4px 8px;
            border-radius: 4px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(106, 51, 54, 0.2);
        }

        /* --- HISTORY SIDEBAR --- */
        .history-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            padding: 20px;
            height: 100%;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        }
        
        .history-feed {
            border-left: 2px solid #eee;
            margin-left: 10px;
            padding-left: 20px;
        }
        .feed-item {
            position: relative;
            margin-bottom: 25px;
        }
        .feed-item::before {
            content: '';
            position: absolute;
            left: -26px;
            top: 5px;
            width: 10px;
            height: 10px;
            background: var(--brand-maroon);
            border-radius: 50%;
            border: 2px solid white;
            box-shadow: 0 0 0 1px #eee;
        }
        .feed-date { font-weight: 700; font-size: 0.95rem; display: block; color: var(--brand-dark); }
        .feed-time { color: var(--text-muted); font-size: 0.85rem; }

        /* --- BUTTONS --- */
        .btn-nav {
            border: 1px solid var(--border-subtle);
            background: white;
            color: var(--brand-dark);
            width: 32px; height: 32px;
            border-radius: 6px;
            display: flex; align-items: center; justify-content: center;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-nav:hover { border-color: var(--brand-maroon); color: var(--brand-maroon); }
        
        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
            padding: 6px 16px;
            font-weight: 600;
            border-radius: 6px;
            text-decoration: none;
            font-size: 0.9rem;
            transition: background 0.2s;
        }
        .btn-maroon:hover { background-color: #55292b; color: white; }

        /* --- FOOTER --- */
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
</head>
<body>

    <!-- NAVBAR -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
                 <img src="../assets/img/logo.jpg" alt="Logo" style="height: 65px;">
                GYMBURA
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-lg-center">
                     <li class="nav-item"><a class="nav-link" href="home.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="goals.php">Goals</a></li>
                    <li class="nav-item"><a class="nav-link active" href="attendance.php">Attendance</a></li>
                    <li class="nav-item"><a class="nav-link" href="notifications.php">Notifications</a></li>
                    <li class="nav-item"><a class="nav-link" href="member_profile.php"><i class="bi bi-person-circle"></i></a></li> <!-- Profile as icon -->
                    <li class="nav-item ms-lg-4 mt-3 mt-lg-0">
                        <a href="../logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- PAGE CONTENT -->
    <div class="container py-4">
        
        <!-- Header Section -->
        <div class="d-flex justify-content-between align-items-end mb-4">
            <div>
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Attendance</h2>
                <p class="text-muted mb-0">Track your progress and consistency.</p>
            </div>
            <a href="?month=<?php echo date('m'); ?>&year=<?php echo date('Y'); ?>" class="btn-maroon">Jump to Today</a>
        </div>

        <div class="row g-4">
            
            <!-- Left: Calendar (Main View) -->
            <div class="col-lg-8">
                <div class="calendar-card">
                    <div class="calendar-controls">
                        <a href="?month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?>" class="btn-nav"><i class="bi bi-chevron-left"></i></a>
                        <h5 class="mb-0 fw-bold text-dark"><?php echo $monthName; ?> <span class="fw-normal text-muted"><?php echo $year; ?></span></h5>
                        <a href="?month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?>" class="btn-nav"><i class="bi bi-chevron-right"></i></a>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table-calendar">
                            <thead>
                                <tr><th>Sun</th><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th></tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <?php
                                    for ($i = 0; $i < $firstDayOfWeek; $i++) echo '<td></td>';

                                    for ($day = 1; $day <= $daysInMonth; $day++) {
                                        $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
                                        $isToday = ($dateStr == date('Y-m-d')) ? 'is-today' : '';
                                        $isPresent = array_key_exists($dateStr, $calendarData);
                                        
                                        echo "<td class='$isToday'>";
                                        echo "<span class='day-num'>$day</span>";
                                        
                                        if ($isPresent) {
                                            echo "<span class='check-in-badge' data-bs-toggle='tooltip' title='In: ".$calendarData[$dateStr]."'>Present</span>";
                                        }
                                        echo "</td>";

                                        if (($day + $firstDayOfWeek) % 7 == 0) echo '</tr><tr>';
                                    }

                                    $remaining = 7 - (($daysInMonth + $firstDayOfWeek) % 7);
                                    if ($remaining < 7) {
                                        for ($i = 0; $i < $remaining; $i++) echo '<td></td>';
                                    }
                                    ?>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Right: Activity History -->
            <div class="col-lg-4">
                <div class="history-card">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="fw-bold mb-0 text-dark">Activity Log</h5>
                        <span class="badge bg-light text-dark border"><?php echo $totalLifetime; ?> Total Visits</span>
                    </div>

                    <div class="history-feed">
                        <?php if (count($recentLogs) > 0): ?>
                            <?php foreach ($recentLogs as $log): ?>
                                <div class="feed-item">
                                    <span class="feed-date"><?php echo $log['date_fmt']; ?></span>
                                    <span class="feed-time">Checked in at <?php echo $log['time_fmt']; ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted small">No recent activity.</p>
                        <?php endif; ?>
                    </div>

                    <div class="mt-4 pt-3 border-top text-center">
                        <button class="btn btn-sm btn-outline-secondary w-100" data-bs-toggle="modal" data-bs-target="#historyModal">
                            View Full History
                        </button>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Full History Modal -->
    <div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">All Check-ins</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <table class="table table-striped mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="ps-3">Date</th>
                                <th class="text-end pe-3">Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fullHistory as $history): ?>
                            <tr>
                                <td class="ps-3"><?php echo $history['date_fmt']; ?></td>
                                <td class="text-end pe-3 text-muted"><?php echo $history['time_fmt']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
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

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]')
        const tooltipList = [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl))
    </script>
</body>
</html>