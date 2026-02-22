<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();

// Get filter parameters
$search = trim($_GET['search'] ?? '');
$showExpired = isset($_GET['show_expired']) && $_GET['show_expired'] == '1';

// Build Query Conditions
$whereClauses = ["u.role = 'member'"];
$params = [];

if ($search) {
    $whereClauses[] = "(u.first_name LIKE :search OR u.last_name LIKE :search OR u.email LIKE :search)";
    $params['search'] = "%$search%";
}

// IF checkbox is checked, add SQL to filter only expired (Days Left <= 0 or No Plan)
if ($showExpired) {
    $whereClauses[] = "(s.end_date <= CURDATE() OR s.end_date IS NULL)";
}

$whereSQL = implode(' AND ', $whereClauses);

// SQL: Fetch members
$query = "
    SELECT u.id, u.first_name, u.last_name, u.photo, u.email, s.status, DATEDIFF(s.end_date, CURDATE()) as days_left
    FROM users u 
    LEFT JOIN subscriptions s ON u.id = s.member_id
    WHERE $whereSQL 
    ORDER BY u.created_at DESC
";

$membersStmt = $db->prepare($query);
$membersStmt->execute($params);
$members = $membersStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Members Management | Gymbura</title>
    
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
            
            /* Status Colors */
            --status-active-bg: #ecfdf5; 
            --status-active-text: #047857; 
            --status-active-border: #a7f3d0;
            
            --status-expired-bg: #fef2f2; 
            --status-expired-text: #b91c1c; 
            --status-expired-border: #fecaca;
            
            --status-none-bg: #f3f4f6; 
            --status-none-text: #4b5563; 
            --status-none-border: #e5e7eb;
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

        /* --- SEARCH --- */
        .search-container { max-width: 400px; }
        .form-control:focus {
            border-color: var(--brand-maroon);
            box-shadow: 0 0 0 0.2rem rgba(106, 51, 54, 0.25);
        }
        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
        }
        .btn-maroon:hover { background-color: #55292b; color: white; }

        /* --- TABLE --- */
        .card-table {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            overflow: hidden;
        }
        .table { margin-bottom: 0; vertical-align: middle; }
        .table thead th {
            background-color: #f8f9fa;
            color: var(--brand-maroon);
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 0.5px;
            padding: 15px 20px;
            border-bottom: 2px solid var(--border-subtle);
        }
        .table tbody td {
            padding: 15px 20px;
            color: var(--brand-dark);
            border-bottom: 1px solid var(--border-subtle);
        }
        .table tbody tr:last-child td { border-bottom: none; }
        
        /* Row Hover Effect */
        .table tbody tr { transition: background-color 0.2s; border-left: 4px solid transparent; }
        .table tbody tr:hover { 
            background-color: #fcfcfc; 
            border-left: 4px solid var(--brand-maroon);
        }

        /* Avatar */
        .avatar {
            width: 45px; height: 45px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--border-subtle);
        }
        .avatar-placeholder {
            width: 45px; height: 45px;
            border-radius: 50%;
            background-color: #eee;
            color: #aaa;
            display: flex; align-items: center; justify-content: center;
        }

        /* --- STATUS PILLS --- */
        .status-pill {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            text-transform: capitalize;
        }
        
        .status-dot {
            height: 8px; width: 8px;
            border-radius: 50%;
            margin-right: 8px;
        }

        /* Green - Active */
        .pill-active { 
            background-color: var(--status-active-bg); 
            color: var(--status-active-text); 
            border: 1px solid var(--status-active-border); 
        }
        .pill-active .status-dot { background-color: #10b981; box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.2); }

        /* Red - Expired/Inactive */
        .pill-inactive { 
            background-color: var(--status-expired-bg); 
            color: var(--status-expired-text); 
            border: 1px solid var(--status-expired-border); 
        }
        .pill-inactive .status-dot { background-color: #ef4444; box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.2); }

        /* Grey - No Plan */
        .pill-none { 
            background-color: var(--status-none-bg); 
            color: var(--status-none-text); 
            border: 1px solid var(--status-none-border); 
        }
        .pill-none .status-dot { background-color: #9ca3af; }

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
            .search-container { max-width: 100%; margin-bottom: 1rem; }
        }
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
                    <li class="nav-item"><a class="nav-link active" href="members.php">Members</a></li>
                    <li class="nav-item"><a class="nav-link" href="enroll_member.php">Enroll</a></li>
                    <li class="nav-item"><a class="nav-link" href="walkin.php">Walk-in</a></li>
                    <li class="nav-item"><a class="nav-link" href="announcements.php">Announcement</a></li>
                    <li class="nav-item active"><a class="nav-link" href="staff_profile.php"><i class="bi bi-person-circle"></i></a></li> <!-- Profile Icon -->
                    <li class="nav-item ms-lg-4 mt-3 mt-lg-0">
                        <a href="../logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>


    <!-- MAIN CONTENT -->
    <div class="container py-4">
        
        <!-- Page Header & Search -->
       <div class="container py-4">
    
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center mb-4 gap-3">
        <div class="mb-0">
            <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Members List</h2>
            <div class="d-flex align-items-center gap-3 small text-muted">
                <span><span class="status-dot" style="background:#10b981; display:inline-block; margin-right:5px;"></span>Active</span>
                <span><span class="status-dot" style="background:#ef4444; display:inline-block; margin-right:5px;"></span>Expired</span>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3 flex-grow-1 justify-content-md-end w-100" style="max-width: 600px;">
            
            <form method="GET" id="filterForm" class="d-flex align-items-center">
                <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                
                <div class="form-check form-switch me-2">
                    <input class="form-check-input" type="checkbox" name="show_expired" value="1" id="expiredToggle" 
                           onchange="document.getElementById('filterForm').submit()" 
                           <?php echo $showExpired ? 'checked' : ''; ?>>
                    <label class="form-check-label fw-bold text-danger small" for="expiredToggle">SHOW EXPIRED ONLY</label>
                </div>
            </form>

            <div class="search-container flex-grow-1">
                <form method="GET" class="d-flex shadow-sm rounded">
                    <?php if($showExpired): ?>
                        <input type="hidden" name="show_expired" value="1">
                    <?php endif; ?>
                    <input type="text" class="form-control border-end-0 rounded-start" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search name or email...">
                    <button class="btn btn-maroon rounded-end px-4" type="submit"><i class="bi bi-search"></i></button>
                </form>
            </div>
        </div>
    </div>

        <!-- Members Table Card -->
        <div class="card-table table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 80px;">Photo</th>
                        <th>Member Name</th>
                        <th>Status</th>
                        <th>Subscription Time</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($members) > 0): ?>
                        <?php foreach ($members as $m): ?>
                            <?php 
                                // --- STATUS COLOR LOGIC ---
                                $daysLeft = $m['days_left'];
                                // Normalize status to lowercase for comparison
                                $dbStatus = strtolower($m['status'] ?? ''); 
                                
                                $pillClass = 'pill-none';
                                $statusText = 'No Plan';
                                $dotClass = 'dot-none';

                                // 1. No Subscription
                                if ($daysLeft === null) {
                                    $pillClass = 'pill-none';
                                    $statusText = 'No Plan';
                                }
                                // 2. Expired (0 Days or Negative) -> RED
                                elseif ($daysLeft <= 0) {
                                    $pillClass = 'pill-inactive'; 
                                    $statusText = 'Expired';
                                    $dotClass = 'dot-inactive';
                                } 
                                // 3. Active (Status is active AND Days > 0) -> GREEN
                                elseif ($dbStatus == 'active') {
                                    $pillClass = 'pill-active';
                                    $statusText = 'Active';
                                    $dotClass = 'dot-active';
                                } 
                                // 4. Fallback (e.g. Inactive in DB) -> RED
                                else {
                                    $pillClass = 'pill-inactive';
                                    $statusText = ucfirst($dbStatus);
                                    $dotClass = 'dot-inactive';
                                }
                            ?>
                            <tr>
                                <!-- Avatar -->
                                <td>
                                    <?php if ($m['photo']): ?>
                                        <img src="<?php echo $m['photo']; ?>" class="avatar" alt="User">
                                    <?php else: ?>
                                        <div class="avatar-placeholder"><i class="bi bi-person-fill fs-5"></i></div>
                                    <?php endif; ?>
                                </td>

                                <!-- Name & Email -->
                                <td>
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name']); ?></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($m['email'] ?? 'No email'); ?></div>
                                </td>

                                <!-- STATUS COLUMN (Green/Red Pill) -->
                                <td>
                                    <span class="status-pill <?php echo $pillClass; ?>">
                                        <span class="status-dot"></span> <?php echo $statusText; ?>
                                    </span>
                                </td>

                                <!-- Days Left -->
                                <td>
                                    <?php if ($daysLeft !== null): ?>
                                        <?php if ($daysLeft > 0): ?>
                                            <span class="fw-bold text-success"><?php echo $daysLeft; ?></span> days remaining
                                        <?php else: ?>
                                            <span class="text-danger fw-bold">
                                                <i class="bi bi-exclamation-triangle me-1"></i>
                                                <?php echo ($daysLeft == 0) ? "Expiring Today" : "Overdue"; ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted small">--</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Action Buttons -->
                                <td class="text-end">
                                    <a href="member_profile.php?id=<?php echo $m['id']; ?>" class="btn btn-sm btn-outline-secondary">
                                        View Profile
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="bi bi-people fs-1 d-block mb-2 opacity-50"></i>
                                No members found matching your search.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <div class="mt-4">
            <a href="dashboard.php" class="text-muted text-decoration-none small"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>
    </div>

    <!-- FOOTER -->
    <footer>
        <div class="container">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> Gymbura Admin Panel. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>