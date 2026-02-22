<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();

// --- PAGINATION & DATE FILTER LOGIC ---
$limit = 10; // Transactions per page
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Default dates (Today)
$fromDate = $_GET['from_date'] ?? date('Y-m-d');
$toDate = $_GET['to_date'] ?? date('Y-m-d');

// SQL Conditions
$where = "WHERE DATE(t.transaction_date) BETWEEN :from AND :to";
$params = ['from' => $fromDate, 'to' => $toDate];

// 1. Get Total Revenue for selected range
$revStmt = $db->prepare("SELECT SUM(total_amount) FROM transactions t $where");
$revStmt->execute($params);
$totalRevenue = $revStmt->fetchColumn() ?? 0;

// 2. Get Total Count for Pagination
$countStmt = $db->prepare("SELECT COUNT(*) FROM transactions t $where");
$countStmt->execute($params);
$totalRows = $countStmt->fetchColumn();
$totalPages = ceil($totalRows / $limit);

// 3. Fetch Transactions with LIMIT
$query = "SELECT t.*, s.first_name as staff_first, s.last_name as staff_last, 
                 c.first_name as customer_first, c.last_name as customer_last, p.name as plan_name
          FROM transactions t
          LEFT JOIN users s ON t.staff_id = s.id
          LEFT JOIN users c ON t.customer_id = c.id
          LEFT JOIN plans p ON t.plan_id = p.id
          $where
          ORDER BY t.transaction_date DESC
          LIMIT $limit OFFSET $offset";

$transStmt = $db->prepare($query);
$transStmt->execute($params);
$transactions = $transStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction History | Gymbura</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        
        
        /* Filter Bar Styles */
        .filter-card { background: white; border-radius: 12px; border: 1px solid #eaeaea; padding: 20px; margin-bottom: 25px; }
        .revenue-badge { background-color: #ecfdf5; color: #047857; padding: 10px 20px; border-radius: 8px; border: 1px solid #a7f3d0; }
        
        .card-table { background: #fff; border-radius: 12px; border: 1px solid #eaeaea; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.04); }
        .table thead th { background-color: #f8f9fa; color: var(--brand-maroon); font-size: 0.8rem; text-transform: uppercase; padding: 15px; }
        .receipt-paper { background: white; max-width: 400px; margin: 15px auto; padding: 20px; border: 1px solid #ddd; font-family: monospace; }
        .btn-maroon { background-color: var(--brand-maroon); color: white; }
        .pagination .page-link { color: var(--brand-maroon); }
        .pagination .active .page-link { background-color: var(--brand-maroon); border-color: var(--brand-maroon); }
      
    </style>
</head>
<body>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction History | Gymbura</title>
    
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

        /* --- TABLE DESIGN --- */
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
        
        /* Expanded Receipt Row */
        .receipt-row {
            background-color: #f8f9fa;
            box-shadow: inset 0 0 10px rgba(0,0,0,0.02);
        }
        
        /* Receipt Paper Style */
        .receipt-paper {
            background: white;
            width: 100%;
            max-width: 400px;
            margin: 20px auto;
            padding: 25px;
            border: 1px solid #ddd;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            font-family: 'Courier New', Courier, monospace;
            font-size: 0.9rem;
            position: relative;
        }
        /* Jagged edge effect (optional visual candy) */
        .receipt-paper::before {
            content: "";
            position: absolute; top: -5px; left: 0; width: 100%; height: 5px;
            background: radial-gradient(circle, transparent 2px, white 2px);
            background-size: 8px 8px;
        }

        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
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
            <a class="navbar-brand d-flex align-items-center gap-2" href="dashboard.php">
                <img src="../assets/img/logo.jpg" alt="Logo" style="height: 65px;">
                GYMBURA <span class="badge bg-secondary ms-2 text-white" style="font-size: 0.7rem;">ADMIN</span>
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="adminNav">
                <ul class="navbar-nav ms-auto align-items-lg-center">
                    <li class="nav-item"><a class="nav-link" href="dashboard.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="members.php">Members</a></li>
                    <li class="nav-item"><a class="nav-link" href="create_staff.php">Staff</a></li>
                    <li class="nav-item"><a class="nav-link active" href="transaction_history.php">Transactions</a></li>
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
        
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Transaction History</h2>
                <p class="text-muted mb-0">View payments and issue receipts.</p>
            </div>
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>

<?php

require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();

// --- PAGINATION & DATE FILTER LOGIC ---
$limit = 10; // Transactions per page
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Default dates (Today)
$fromDate = $_GET['from_date'] ?? date('Y-m-d');
$toDate = $_GET['to_date'] ?? date('Y-m-d');

// SQL Conditions
$where = "WHERE DATE(t.transaction_date) BETWEEN :from AND :to";
$params = ['from' => $fromDate, 'to' => $toDate];

// 1. Get Total Revenue for selected range
$revStmt = $db->prepare("SELECT SUM(total_amount) FROM transactions t $where");
$revStmt->execute($params);
$totalRevenue = $revStmt->fetchColumn() ?? 0;

// 2. Get Total Count for Pagination
$countStmt = $db->prepare("SELECT COUNT(*) FROM transactions t $where");
$countStmt->execute($params);
$totalRows = $countStmt->fetchColumn();
$totalPages = ceil($totalRows / $limit);

// 3. Fetch Transactions with LIMIT
$query = "SELECT t.*, s.first_name as staff_first, s.last_name as staff_last, 
                 c.first_name as customer_first, c.last_name as customer_last, p.name as plan_name
          FROM transactions t
          LEFT JOIN users s ON t.staff_id = s.id
          LEFT JOIN users c ON t.customer_id = c.id
          LEFT JOIN plans p ON t.plan_id = p.id
          $where
          ORDER BY t.transaction_date DESC
          LIMIT $limit OFFSET $offset";

$transStmt = $db->prepare($query);
$transStmt->execute($params);
$transactions = $transStmt->fetchAll(PDO::FETCH_ASSOC);
?>


   

    <div class="container py-4">
        
        <div class="filter-card shadow-sm">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-bold">From Date</label>
                    <input type="date" name="from_date" class="form-control" value="<?php echo $fromDate; ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">To Date</label>
                    <input type="date" name="to_date" class="form-control" value="<?php echo $toDate; ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-maroon w-100"><i class="bi bi-filter"></i> Filter</button>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="revenue-badge d-inline-block text-center">
                        <small class="d-block text-uppercase fw-bold" style="font-size: 0.7rem;">Total Revenue</small>
                        <span class="fs-4 fw-bold">₱<?php echo number_format($totalRevenue, 2); ?></span>
                    </div>
                </div>
            </form>
        </div>

        <div class="card-table table-responsive mb-4">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Trans ID</th>
                        <th>Date & Time</th>
                        <th>Customer</th>
                        <th>Plan</th>
                        <th>Total</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($transactions) > 0): ?>
                        <?php foreach ($transactions as $trans): ?>
                            <tr>
                                <td class="text-muted small fw-bold">#<?php echo $trans['transaction_id']; ?></td>
                                <td>
                                    <div class="fw-semibold small"><?php echo date('M d, Y', strtotime($trans['transaction_date'])); ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?php echo date('h:i A', strtotime($trans['transaction_date'])); ?></div>
                                </td>
                                <td><?php echo $trans['is_walkin'] ? '<span class="badge bg-secondary">Walk-in</span>' : htmlspecialchars($trans['customer_first'].' '.$trans['customer_last']); ?></td>
                                <td><?php echo $trans['plan_name']; ?></td>
                                <td class="fw-bold text-dark">₱<?php echo number_format($trans['total_amount'], 2); ?></td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-secondary" onclick="toggleReceipt(<?php echo $trans['id']; ?>)">Details</button>
                                </td>
                            </tr>
                            <tr id="receipt_row_<?php echo $trans['id']; ?>" style="display:none;" class="bg-light">
                                <td colspan="6">
                                    <div class="receipt-paper mx-auto shadow-sm" id="receipt_<?php echo $trans['id']; ?>">
                                        <div class="text-center mb-3"><strong>GYMBURA FITNESS</strong><br><small>Official Receipt</small></div>
                                        <hr style="border-top: 1px dashed #000;">
                                        <div class="d-flex justify-content-between small"><span>Trans:</span><span>#<?php echo $trans['transaction_id']; ?></span></div>
                                        <div class="d-flex justify-content-between small"><span>Staff:</span><span><?php echo $trans['staff_first']; ?></span></div>
                                        <div class="d-flex justify-content-between small"><span>Date:</span><span><?php echo date('M d, Y h:i A', strtotime($trans['transaction_date'])); ?></span></div>
                                        <div class="d-flex justify-content-between small"><span>Customer:</span><span><?php echo $trans['is_walkin'] ? 'Walk-in Customer' : htmlspecialchars($trans['customer_first'].' '.$trans['customer_last']); ?></span></div>
                                        <hr style="border-top: 1px dashed #000;">
                                       <div class="d-flex justify-content-between small"><span>Plan Name:</span><span><?php echo $trans['plan_name']; ?></span></div>

                                        <div class="d-flex justify-content-between"><strong>TOTAL:</strong><strong>₱<?php echo number_format($trans['total_amount'], 2); ?></strong></div>
                                        <div class="text-center mt-3"><button class="btn btn-maroon btn-sm" onclick="printReceipt(<?php echo $trans['id']; ?>)">Print</button></div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="text-center py-5 text-muted">No transactions found for these dates.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
        <nav>
            <ul class="pagination justify-content-center">
                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page-1; ?>&from_date=<?php echo $fromDate; ?>&to_date=<?php echo $toDate; ?>">Previous</a>
                </li>
                <?php for($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?php echo ($page == $i) ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>&from_date=<?php echo $fromDate; ?>&to_date=<?php echo $toDate; ?>"><?php echo $i; ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?php echo ($page >= $totalPages) ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page+1; ?>&from_date=<?php echo $fromDate; ?>&to_date=<?php echo $toDate; ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
  
    <footer>
        <div class="container">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> Gymbura Admin Panel. All rights reserved.</p>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function toggleReceipt(id) {
        var row = document.getElementById('receipt_row_' + id);
        // Toggle formatting
        if (row.style.display === 'none') {
            row.style.display = 'table-row';
        } else {
            row.style.display = 'none';
        }
    }

    function printReceipt(id) {
        var receiptContent = document.getElementById('receipt_' + id).innerHTML;
        
        // Remove the print button from the printable content
        var tempDiv = document.createElement("div");
        tempDiv.innerHTML = receiptContent;
        var btn = tempDiv.querySelector(".no-print-btn");
        if(btn) btn.remove();

        var win = window.open('', '', 'height=600,width=400');
        win.document.write('<html><head><title>Print Receipt</title>');
        // Add basic styles for the popup window
        win.document.write('<style>');
        win.document.write('body { font-family: "Courier New", monospace; padding: 20px; font-size: 12px; }');
        win.document.write('.text-center { text-align: center; }');
        win.document.write('.d-flex { display: flex; justify-content: space-between; margin-bottom: 5px; }');
        win.document.write('.fw-bold { font-weight: bold; }');
        win.document.write('.mb-3 { margin-bottom: 15px; }');
        win.document.write('hr { border: 0; border-top: 1px dashed #000; margin: 10px 0; }');
        win.document.write('</style>');
        win.document.write('</head><body>');
        win.document.write(tempDiv.innerHTML);
        win.document.write('</body></html>');
        win.document.close();
        win.print();
    }
    </script>
</body>
</html>