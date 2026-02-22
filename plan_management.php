<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

// Handle Toggle Status (instead of Delete)
if (isset($_GET['toggle_id']) && isset($_GET['current_status'])) {
    $planId = (int)$_GET['toggle_id'];
    // Flip the status: if 1 make it 0, if 0 make it 1
    $newStatus = (int)$_GET['current_status'] == 1 ? 0 : 1;
    
    $updateStmt = $db->prepare("UPDATE plans SET isActive = :status WHERE id = :id");
    if ($updateStmt->execute(['status' => $newStatus, 'id' => $planId])) {
        $success = "Plan status updated successfully.";
    } else {
        $error = "Failed to update plan status.";
    }
}

// Fetch all plans
$plansStmt = $db->query("SELECT * FROM plans ORDER BY created_at DESC");
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plan Management | Gymbura</title>
    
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
        .table tbody tr:hover { background-color: #fcfcfc; }

        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
            padding: 8px 20px;
            font-weight: 600;
            border-radius: 6px;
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
        /* Toggle Switch Styling */
        .form-check-input:checked { background-color: var(--brand-maroon); border-color: var(--brand-maroon); }
        @media (max-width: 991px) {
            .navbar { height: auto; padding: 10px 0; }
            .nav-link { height: auto; padding: 10px 0 !important; }
            .nav-link.active::after { display: none; }
        }
        
        .btn-maroon { background-color: var(--brand-maroon); color: white; border: none; padding: 8px 20px; font-weight: 600; border-radius: 6px; }
        
        /* Toggle Switch Styling */
        .form-check-input:checked { background-color: var(--brand-maroon); border-color: var(--brand-maroon); }
 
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
                    <li class="nav-item"><a class="nav-link" href="transaction_history.php">Transactions</a></li>
                    <li class="nav-item"><a class="nav-link active link" href="plan_management.php">Plan Management</a></li>
                    <li class="nav-item"><a class="nav-link" href="gym_daily_logs.php">Logs</a></li>
                    <li class="nav-item active"><a class="nav-link" href="admin_profile.php"><i class="bi bi-person-circle"></i></a></li> <!-- Profile as icon -->
                    <li class="nav-item ms-lg-4 mt-3 mt-lg-0">
                        <a href="../logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
<?php
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

// Handle Toggle Status (instead of Delete)
if (isset($_GET['toggle_id']) && isset($_GET['current_status'])) {
    $planId = (int)$_GET['toggle_id'];
    // Flip the status: if 1 make it 0, if 0 make it 1
    $newStatus = (int)$_GET['current_status'] == 1 ? 0 : 1;
    
    $updateStmt = $db->prepare("UPDATE plans SET isActive = :status WHERE id = :id");
    if ($updateStmt->execute(['status' => $newStatus, 'id' => $planId])) {
        $success = "Plan status updated successfully.";
    } else {
        $error = "Failed to update plan status.";
    }
}

// Fetch all plans
$plansStmt = $db->query("SELECT * FROM plans ORDER BY created_at DESC");
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);
?>

       
    <div class="container py-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1">Plan Management</h2>
                <p class="text-muted mb-0">Toggle visibility or configure membership pricing.</p>
            </div>
            <a href="create_plan.php" class="btn btn-maroon"><i class="bi bi-plus-lg me-2"></i> Create New Plan</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success border-0 shadow-sm mb-4"><?php echo $success; ?></div>
        <?php endif; ?>

        <div class="card-table table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Plan Name</th>
                        <th>Price</th>
                        <th>Validity</th>
                        <th>Type</th>
                        <th class="text-center">Show/Hide</th>
                        <th class="text-end">Edit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($plans) > 0): ?>
                        <?php foreach ($plans as $plan): ?>
                            <tr class="<?php echo $plan['isActive'] == 0 ? 'opacity-50 grayscale' : ''; ?>">
                                <td><span class="fw-bold text-dark"><?php echo htmlspecialchars($plan['name']); ?></span></td>
                                <td><span class="badge bg-success bg-opacity-10 text-success border border-success-subtle fw-normal px-3">P<?php echo number_format($plan['price'], 2); ?></span></td>
                                <td><?php echo $plan['validity_value'] . ' ' . ucfirst($plan['validity_period']); ?></td>
                                <td><?php echo $plan['is_walkin'] ? 'Walk-in' : 'Membership'; ?></td>
                                
                                <td class="text-center">
                                    <div class="form-check form-switch d-inline-block">
                                        <input class="form-check-input" type="checkbox" role="switch" 
                                               id="switch_<?php echo $plan['id']; ?>"
                                               <?php echo $plan['isActive'] == 1 ? 'checked' : ''; ?>
                                               onchange="window.location.href='plan_management.php?toggle_id=<?php echo $plan['id']; ?>&current_status=<?php echo $plan['isActive']; ?>'">
                                    </div>
                                    <small class="d-block text-muted"><?php echo $plan['isActive'] == 1 ? 'Visible' : 'Hidden'; ?></small>
                                </td>

                                <td class="text-end">
                                    <a href="edit_plan.php?id=<?php echo $plan['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="text-center py-5">No plans found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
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