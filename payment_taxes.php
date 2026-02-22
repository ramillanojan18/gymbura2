<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

// Handle Toggle Status (instead of Delete)
if (isset($_GET['toggle_method']) && isset($_GET['current_status'])) {
    $methodId = (int)$_GET['toggle_method'];
    $newStatus = (int)$_GET['current_status'] == 1 ? 0 : 1;
    
    $updateStmt = $db->prepare("UPDATE payment_methods SET isActive = :status WHERE id = :id");
    if ($updateStmt->execute(['status' => $newStatus, 'id' => $methodId])) {
        $success = "Payment method status updated.";
    } else {
        $error = "Failed to update status.";
    }
}

// Fetch taxes
$taxStmt = $db->query("SELECT * FROM taxes LIMIT 1");
$tax = $taxStmt->fetch(PDO::FETCH_ASSOC);

// Fetch payment methods (Showing all so you can toggle them back on)
$payStmt = $db->query("SELECT * FROM payment_methods ORDER BY name");
$methods = $payStmt->fetchAll(PDO::FETCH_ASSOC);

$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

// Fetch taxes
$taxStmt = $db->query("SELECT * FROM taxes LIMIT 1");
$tax = $taxStmt->fetch(PDO::FETCH_ASSOC);

// Fetch payment methods
$payStmt = $db->query("SELECT * FROM payment_methods ORDER BY name");
$methods = $payStmt->fetchAll(PDO::FETCH_ASSOC);

// Handle tax update
if (isset($_POST['update_tax'])) {
    $name = trim($_POST['tax_name']);
    $percentage = (float)$_POST['percentage'];
    $description = trim($_POST['tax_desc']);

    if ($percentage < 0 || $percentage > 100) {
        $error = "Invalid tax percentage.";
    } else {
        if ($tax) {
            $stmt = $db->prepare("UPDATE taxes SET name = :name, percentage = :percentage, description = :description WHERE id = :id");
            $params = ['name' => $name, 'percentage' => $percentage, 'description' => $description, 'id' => $tax['id']];
        } else {
            $stmt = $db->prepare("INSERT INTO taxes (name, percentage, description) VALUES (:name, :percentage, :description)");
            $params = ['name' => $name, 'percentage' => $percentage, 'description' => $description];
        }
        if ($stmt->execute($params)) {
            $success = "Tax settings updated successfully.";
            // Refresh
            header("Location: payment_taxes.php");
            exit;
        } else {
            $error = "Failed to update tax.";
        }
    }
}

// Handle add payment method
if (isset($_POST['add_method'])) {
    $name = trim($_POST['method_name']);
    $description = trim($_POST['method_desc']);
    $qrPath = null;
    if (isset($_FILES['qr_image']) && $_FILES['qr_image']['error'] == 0) {
        $qrPath = uploadFile($_FILES['qr_image'], '../uploads/qrs/');
    }
    $stmt = $db->prepare("INSERT INTO payment_methods (name, description, qr_image) VALUES (:name, :description, :qr_image)");
    if ($stmt->execute(['name' => $name, 'description' => $description, 'qr_image' => $qrPath])) {
        $success = "New payment method added.";
        header("Location: payment_taxes.php");
        exit;
    } else {
        $error = "Failed to add payment method.";
    }
}

// Handle delete method
if (isset($_GET['delete_method'])) {
    $deleteId = (int)$_GET['delete_method'];
    $deleteStmt = $db->prepare("DELETE FROM payment_methods WHERE id = :id");
    if ($deleteStmt->execute(['id' => $deleteId])) {
        $success = "Payment method deleted.";
        header("Location: payment_taxes.php");
        exit;
    } else {
        $error = "Failed to delete item.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance Settings | Gymbura</title>
    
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

        /* --- CARDS --- */
        .settings-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            overflow: hidden;
            height: 100%;
        }
        
        .card-header-custom {
            padding: 15px 25px;
            background-color: #fcfcfc;
            border-bottom: 1px solid var(--border-subtle);
            font-weight: 700;
            color: var(--brand-dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* --- LIST ITEMS --- */
        .list-group-item {
            border: none;
            border-bottom: 1px solid var(--border-subtle);
            padding: 15px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .list-group-item:last-child { border-bottom: none; }

        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
            padding: 8px 20px;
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
        .form-check-input:checked { background-color: var(--brand-maroon); border-color: var(--brand-maroon); }
        .method-inactive { opacity: 0.6; background-color: #fcfcfc; }
        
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
        
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Finance Settings</h2>
                <p class="text-muted mb-0">Manage taxes and accepted payment methods.</p>
            </div>
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>

        <!-- Alerts -->
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4">
                <i class="bi bi-exclamation-circle-fill me-2"></i> <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4">
                <i class="bi bi-check-circle-fill me-2"></i> <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            
            <!-- LEFT COLUMN: TAX SETTINGS -->
            <div class="col-lg-4">
                <div class="settings-card">
                    <div class="card-header-custom">
                        <i class="bi bi-percent text-muted"></i> Tax Configuration
                    </div>
                    <div class="card-body p-4">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label text-muted small fw-bold">Tax Name</label>
                                <input type="text" class="form-control" name="tax_name" value="<?php echo htmlspecialchars($tax['name'] ?? 'VAT'); ?>" required placeholder="e.g. VAT">
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-muted small fw-bold">Percentage (%)</label>
                                <div class="input-group">
                                    <input type="number" step="0.01" class="form-control" name="percentage" value="<?php echo htmlspecialchars($tax['percentage'] ?? 0); ?>" required>
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-muted small fw-bold">Description</label>
                                <textarea class="form-control" name="tax_desc" rows="2" placeholder="Optional details..."><?php echo htmlspecialchars($tax['description'] ?? ''); ?></textarea>
                            </div>
                            <div class="d-grid mt-4">
                                <button type="submit" name="update_tax" class="btn btn-maroon">Update Tax Settings</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- RIGHT COLUMN: PAYMENT METHODS -->
            <div class="col-lg-8">
                <div class="settings-card">
                    <div class="card-header-custom d-flex justify-content-between">
                        <span><i class="bi bi-wallet2 text-muted"></i> Payment Methods</span>
                        <span class="badge bg-secondary rounded-pill"><?php echo count($methods); ?> Active</span>
                    </div>
                    
                    <div class="row g-0">
                        <!-- Add Method Form -->
                        <div class="col-md-5 border-end">
                            <div class="p-4">
                                <h6 class="fw-bold mb-3">Add New Method</h6>
                                <form method="POST" enctype="multipart/form-data">
                                    <div class="mb-3">
                                        <input type="text" class="form-control" name="method_name" placeholder="Method Name (e.g. GCash)" required>
                                    </div>
                                    <div class="mb-3">
                                        <textarea class="form-control" name="method_desc" rows="2" placeholder="Description/Instructions"></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small text-muted">Upload QR Code (Optional)</label>
                                        <input type="file" class="form-control" name="qr_image" accept="image/*">
                                    </div>
                                    <button type="submit" name="add_method" class="btn btn-outline-dark w-100 btn-sm">
                                        <i class="bi bi-plus-lg"></i> Add Method
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- Existing Methods List -->
                        <div class="col-md-7">
                            <div class="list-group list-group-flush h-100" style="max-height: 400px; overflow-y: auto;">
                                <?php if (empty($methods)): ?>
                                    <div class="p-5 text-center text-muted">
                                        <i class="bi bi-credit-card-2-front fs-1 d-block mb-2 opacity-50"></i>
                                        No payment methods configured.
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($methods as $m): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex align-items-center gap-3">
                                                <?php if ($m['qr_image']): ?>
                                                    <img src="../<?php echo $m['qr_image']; ?>" class="rounded border p-1" width="40" height="40" style="object-fit: contain;">
                                                <?php else: ?>
                                                    <div class="bg-light rounded d-flex align-items-center justify-content-center border" style="width: 40px; height: 40px;">
                                                        <i class="bi bi-cash text-muted"></i>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <div>
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($m['name']); ?></div>
                                                    <div class="small text-muted" style="line-height: 1.2;"><?php echo htmlspecialchars($m['description']); ?></div>
                                                </div>
                                            </div>
                                            
                                            <a href="?delete_method=<?php echo $m['id']; ?>" class="btn btn-sm text-danger" onclick="return confirm('Delete this payment method?');" title="Remove">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" role="switch" 
                                                       id="method_<?php echo $m['id']; ?>" 
                                                       <?php echo $m['isActive'] == 1 ? 'checked' : ''; ?>
                                                       onchange="window.location.href='payment_taxes.php?toggle_method=<?php echo $m['id']; ?>&current_status=<?php echo $m['isActive']; ?>'">
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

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