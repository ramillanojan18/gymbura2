<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');
$db = Database::getInstance()->getConnection();

// --- 1. GET ALL TOTALS (For Top Cards) ---
$daily    = $db->query("SELECT SUM(total_amount) FROM transactions WHERE DATE(transaction_date) = CURDATE()")->fetchColumn() ?? 0;
$weekly   = $db->query("SELECT SUM(total_amount) FROM transactions WHERE WEEK(transaction_date) = WEEK(CURDATE())")->fetchColumn() ?? 0;
$monthly  = $db->query("SELECT SUM(total_amount) FROM transactions WHERE MONTH(transaction_date) = MONTH(CURDATE())")->fetchColumn() ?? 0;
$yearly   = $db->query("SELECT SUM(total_amount) FROM transactions WHERE YEAR(transaction_date) = YEAR(CURDATE())")->fetchColumn() ?? 0;
$lifetime = $db->query("SELECT SUM(total_amount) FROM transactions")->fetchColumn() ?? 0;

// --- 2. HANDLE FILTER LOGIC (For Chart/Overview) ---
$filter = $_GET['filter'] ?? 'daily'; // Default to daily
$chartTitle = '';
$currentRevenue = 0;

switch ($filter) {
    case 'daily':
        $chartTitle = "Daily Revenue Overview";
        $currentRevenue = $daily;
        break;
    case 'weekly':
        $chartTitle = "Weekly Revenue Overview";
        $currentRevenue = $weekly;
        break;
    case 'monthly':
        $chartTitle = "Monthly Revenue Overview";
        $currentRevenue = $monthly;
        break;
    case 'yearly':
        $chartTitle = "Yearly Revenue Overview";
        $currentRevenue = $yearly;
        break;
    default:
        $chartTitle = "Lifetime Revenue Overview";
        $currentRevenue = $lifetime;
        break;
}

// --- 3. FETCH RECENT LOGS (TODAY ONLY) ---
$logsStmt = $db->query("
    SELECT d.*, u.photo 
    FROM daily_logs d 
    LEFT JOIN users u ON d.member_id = u.id 
    WHERE DATE(d.log_time) = CURDATE() 
    ORDER BY d.log_time DESC 
    LIMIT 10
");

// Fetch the data into the $logs variable
if ($logsStmt) {
    $logs = $logsStmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $logs = []; // Safety fallback if query fails
}

// Active staff
$staffStmt = $db->query("SELECT first_name, last_name, photo FROM users WHERE role IN ('admin', 'staff') AND online_status = 1");
$activeStaff = $staffStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Gymbura</title>
    
    <!-- Dependencies -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        /* --- GYMBURA THEME VARIABLES --- */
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

        /* --- STAT CARDS (CLICKABLE) --- */
        .stat-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            padding: 20px;
            text-decoration: none;
            display: block;
            transition: all 0.2s ease;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }

        /* Active State */
        .stat-card.active {
            border: 2px solid var(--brand-maroon);
            background-color: #fffafb; /* Very light maroon tint */
        }
        .stat-card.active::before {
            content: '';
            position: absolute; top: 0; left: 0; width: 4px; height: 100%;
            background-color: var(--brand-maroon);
        }

        .stat-label {
            font-size: 0.85rem;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 5px;
            font-weight: 600;
        }
        .stat-value {
            font-size: 1.6rem;
            font-weight: 800;
            color: var(--brand-dark);
        }
        .stat-icon {
            position: absolute;
            right: 15px;
            top: 20px;
            font-size: 2rem;
            color: var(--brand-maroon);
            opacity: 0.1;
        }

        /* --- MAIN CONTENT AREAS --- */
        .content-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
            overflow: hidden;
            height: 100%;
        }
        .card-header-custom {
            padding: 15px 20px;
            border-bottom: 1px solid var(--border-subtle);
            font-weight: 700;
            color: var(--brand-dark);
            background: #fff;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        /* --- LIST ITEMS --- */
        .list-group-item {
            border: none;
            border-bottom: 1px solid #f0f0f0;
            padding: 15px 20px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .avatar {
    width: 45px; 
    height: 45px; 
    border-radius: 50%; 
    object-fit: cover; 
    border: 1px solid #dee2e6;
}

.avatar-placeholder {
    width: 45px; 
    height: 45px; 
    border-radius: 50%; 
    background-color: #e9ecef; /* Light gray background */
    display: flex; 
    align-items: center; 
    justify-content: center; 
    color: #6c757d; /* Muted text color */
    font-size: 1.2rem;
    border: 1px solid #dee2e6;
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
        }
    </style>
</head>
<body>

    <!-- NAVBAR -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="dashboard.php">
                <img src="../assets/img/logo.jpg" alt="Logo" style="height: 65px; width: auto;">
                GYMBURA <span class="badge bg-secondary ms-2 text-white" style="font-size: 0.7rem;">ADMIN</span>
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="adminNav">
                <ul class="navbar-nav ms-auto align-items-lg-center">
                    <li class="nav-item"><a class="nav-link active" href="dashboard.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="members.php">Members</a></li>
                    <li class="nav-item"><a class="nav-link" href="create_staff.php">Staff</a></li>
                    <li class="nav-item"><a class="nav-link" href="transaction_history.php">Transactions</a></li>
                    <li class="nav-item"><a class="nav-link" href="plan_management.php">Plan Management</a></li>
                    <li class="nav-item"><a class="nav-link" href="gym_daily_logs.php">Logs</a></li>
                    <li class="nav-item active"><a class="nav-link" href="admin_profile.php"><i class="bi bi-person-circle"></i></a></li> <!-- Profile as icon -->
                    <li class="nav-item ms-lg-4 mt-3 mt-lg-0">
                        <a href="../logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <div class="container py-4">
        
        <!-- Welcome Section -->
        <div class="mb-4">
            <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Welcome back, Admin! 👋</h2>
            <p class="text-muted">Here's what's happening at Gymbura today.</p>
                        <a href="payment_taxes.php" class="btn btn-outline-secondary btn-sm"><i class=" bi bi-cash-coin me-2"></i> Finances</a>

        </div>
        

        <!-- CLICKABLE REVENUE CARDS ROW -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg">
                <a href="?filter=daily" class="stat-card <?php echo ($filter == 'daily') ? 'active' : ''; ?>">
                    <div class="stat-label">Daily</div>
                    <div class="stat-value">P<?php echo number_format($daily, 2); ?></div>
                    <i class="bi bi-calendar-day stat-icon"></i>
                </a>
            </div>
            <div class="col-6 col-lg">
                <a href="?filter=weekly" class="stat-card <?php echo ($filter == 'weekly') ? 'active' : ''; ?>">
                    <div class="stat-label">Weekly</div>
                    <div class="stat-value">P<?php echo number_format($weekly, 2); ?></div>
                    <i class="bi bi-calendar-week stat-icon"></i>
                </a>
            </div>
            <div class="col-6 col-lg">
                <a href="?filter=monthly" class="stat-card <?php echo ($filter == 'monthly') ? 'active' : ''; ?>">
                    <div class="stat-label">Monthly</div>
                    <div class="stat-value">P<?php echo number_format($monthly, 2); ?></div>
                    <i class="bi bi-calendar-month stat-icon"></i>
                </a>
            </div>
            <div class="col-6 col-lg">
                <a href="?filter=yearly" class="stat-card <?php echo ($filter == 'yearly') ? 'active' : ''; ?>">
                    <div class="stat-label">Yearly</div>
                    <div class="stat-value">P<?php echo number_format($yearly, 2); ?></div>
                    <i class="bi bi-calendar3 stat-icon"></i>
                </a>
            </div>
            <div class="col-12 col-lg">
                <a href="?filter=lifetime" class="stat-card <?php echo ($filter == 'lifetime') ? 'active' : ''; ?>">
                    <div class="stat-label text-success">Lifetime</div>
                    <div class="stat-value text-success">P<?php echo number_format($lifetime, 2); ?></div>
                    <i class="bi bi-graph-up-arrow stat-icon text-success"></i>
                </a>
            </div>
        </div>

        <!-- MIDDLE SECTION: CHART & STAFF -->
        <div class="row g-4 mb-4">
            
            <!-- Revenue Chart Area -->
            <div class="col-lg-8">
                <div class="content-card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div>
                            <h5 class="fw-bold mb-0 text-dark"><?php echo $chartTitle; ?></h5>
                            <small class="text-muted">Financial performance based on selection.</small>
                        </div>
                        <h3 class="fw-bold text-maroon mb-0">P<?php echo number_format($currentRevenue, 2); ?></h3>
                    </div>
                    
                    <!-- Canvas for Chart.js -->
                    <div style="height: 300px; width: 100%;">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Active Staff Sidebar -->
<div class="col-lg-4">
    <div class="content-card">
        <div class="card-header-custom d-flex justify-content-between align-items-center">
            <span><i class="bi bi-person-badge me-2"></i>Active Staff</span>
            <span class="badge bg-success bg-opacity-10 text-success rounded-pill"><?php echo count($activeStaff); ?> Online</span>
        </div>
        <div class="list-group list-group-flush">
            <?php if(empty($activeStaff)): ?>
                <div class="p-4 text-center text-muted">
                    <i class="bi bi-person-slash fs-4 d-block mb-2 opacity-25"></i>
                    No staff currently online.
                </div>
            <?php else: ?>
                <?php foreach ($activeStaff as $s): ?>
                    <div class="list-group-item d-flex align-items-center gap-3 py-3 border-bottom">
                        <?php 
                            // --- IMAGE FIX LOGIC ---
                            $photoPath = $s['photo']; 
                            $displayPath = "../" . $photoPath; // Step back to root

                            // Check if DB has photo AND file actually exists
                            if (!empty($photoPath) && file_exists($displayPath)) {
                                echo '<img src="'.$displayPath.'" class="avatar" alt="Staff">';
                            } else {
                                // Show Placeholder
                                echo '<div class="avatar-placeholder"><i class="bi bi-person-fill"></i></div>';
                            }
                        ?>
                        <div class="flex-grow-1">
                            <h6 class="mb-0 fw-bold text-dark"><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></h6>
                            <div class="small text-success d-flex align-items-center">
                                <i class="bi bi-circle-fill me-1" style="font-size: 8px;"></i> Online
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

        <!-- BOTTOM SECTION: RECENT LOGS -->
        <div class="content-card">
            <div class="card-header-custom d-flex justify-content-between">
                <span><i class="bi bi-clock-history me-2"></i> Recent Entry Logs</span>
                <a href="gym_daily_logs.php" class="text-decoration-none small text-muted">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4">User</th>
                            <th>Time</th>
                            <th>Status</th>
                            <th>ID</th>
                        </tr>
                    </thead>
                   <tbody>
    <?php foreach ($logs as $log): ?>
    <tr>
        <td class="ps-4">
            <div class="d-flex align-items-center gap-3">
                <?php 
                    // 1. Identify if it is a Walk-in or a Member
                    $isWalkin = (strpos($log['name'], 'Walk-in') !== false);
                    $logPhoto = $log['photo'];
                    
                    // 2. Set the path to step out of the admin folder and into uploads
                    $logDisplayPath = "../uploads/photos/" . $logPhoto;

                    // 3. LOGIC: If it's a Walk-in OR the photo file doesn't exist, show placeholder
                    if (!$isWalkin && !empty($logPhoto) && file_exists($logDisplayPath)) {
                        echo '<img src="'.$logDisplayPath.'" class="avatar shadow-sm" style="width:45px; height:45px; border-radius:50%; object-fit:cover;">';
                    } else {
                        // Professional Fallback Placeholder for Walk-ins or missing Member photos
                        echo '<div class="avatar-placeholder" style="width:45px; height:45px; border-radius:50%; background:#eee; display:flex; align-items:center; justify-content:center; color:#888;"><i class="bi bi-person-fill"></i></div>';
                    }
                ?>
                <span class="fw-bold text-dark"><?php echo htmlspecialchars($log['name']); ?></span>
            </div>
        </td>
        <td><?php echo date('h:i A', strtotime($log['log_time'])); ?></td>
        <td>
            <?php if($isWalkin): ?>
                <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary-subtle">Walk-in Entry</span>
            <?php else: ?>
                <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle">Checked In</span>
            <?php endif; ?>
        </td>
        <td class="text-muted small"><?php echo $log['member_id'] ?? $log['temporary_id']; ?></td>
    </tr>
    <?php endforeach; ?>
</tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- FOOTER -->
    <footer>
        <div class="container">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> Gymbura Admin Panel. All rights reserved.</p>
        </div>
    </footer>

    <!-- Chart Script -->
    <script>
        const ctx = document.getElementById('revenueChart').getContext('2d');
        
        // Simulating data for visualization since we only have single totals
        // In a real app, you would pass an array of historical data via PHP
        const dataValue = <?php echo $currentRevenue; ?>;
        
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Start', 'Period 1', 'Period 2', 'Period 3', 'Current'],
                datasets: [{
                    label: 'Revenue',
                    data: [dataValue * 0.2, dataValue * 0.4, dataValue * 0.6, dataValue * 0.8, dataValue],
                    borderColor: '#6A3336',
                    backgroundColor: 'rgba(106, 51, 54, 0.1)',
                    borderWidth: 2,
                    tension: 0.4,
                    fill: true,
                    pointRadius: 4,
                    pointBackgroundColor: '#6A3336'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { borderDash: [5, 5] }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>