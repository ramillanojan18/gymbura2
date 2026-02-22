<?php
session_start();
require_once '../includes/functions.php';
checkRole('admin');

$db = Database::getInstance()->getConnection();
$id = (int)$_GET['id'] ?? 0;
$error = '';
$success = '';

// Fetch plan
$stmt = $db->prepare("SELECT * FROM plans WHERE id = :id");
$stmt->execute(['id' => $id]);
$plan = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$plan) {
    $error = "Plan not found.";
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$error) {
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $price = (float)$_POST['price'];
    $validity_period = $_POST['validity_period'];
    $validity_value = (int)$_POST['validity_value'];
    $is_walkin = isset($_POST['is_walkin']) ? 1 : 0;

    if (empty($name) || empty($description) || $price <= 0 || $validity_value <= 0) {
        $error = "Invalid input. Price and validity must be positive.";
    } else {
        $stmt = $db->prepare("
            UPDATE plans SET name = :name, description = :description, price = :price,
            validity_period = :validity_period, validity_value = :validity_value, is_walkin = :is_walkin
            WHERE id = :id
        ");
        $params = [
            'name' => $name,
            'description' => $description,
            'price' => $price,
            'validity_period' => $validity_period,
            'validity_value' => $validity_value,
            'is_walkin' => $is_walkin,
            'id' => $id
        ];
        if ($stmt->execute($params)) {
            $success = "Plan updated successfully.";
            // Refresh data
            $stmt = $db->prepare("SELECT * FROM plans WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $plan = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $error = "Failed to update plan.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Plan | Gymbura</title>
    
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
            border-bottom: 1px solid var(--border-subtle);
            background-color: #fcfcfc;
            border-radius: 12px 12px 0 0;
        }

        .form-label {
            font-weight: 600;
            color: var(--brand-dark);
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .form-control, .form-select, .input-group-text {
            padding: 10px 15px;
            border-color: var(--border-subtle);
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--brand-maroon);
            box-shadow: 0 0 0 0.2rem rgba(106, 51, 54, 0.15);
        }

        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
            padding: 10px 30px;
            font-weight: 600;
            border-radius: 6px;
            transition: background 0.2s;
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
                    <li class="nav-item"><a class="nav-link" href="create_plan.php">Plan</a></li>
                    <li class="nav-item"><a class="nav-link" href="gym_daily_logs.php">Logs</a></li>
                    <li class="nav-item ms-lg-4 mt-3 mt-lg-0">
                        <a href="../logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <div class="container py-5">
        
        <div class="mb-4 text-center">
            <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Edit Plan Details</h2>
            <p class="text-muted">Update pricing and configuration for this subscription.</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger shadow-sm border-0 max-width-700 mx-auto mb-4 text-center">
                <i class="bi bi-exclamation-circle me-2"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success shadow-sm border-0 max-width-700 mx-auto mb-4 text-center">
                <i class="bi bi-check-circle me-2"></i> <?php echo $success; ?>
            </div>
        <?php endif; ?>

        <?php if ($plan): ?>
        <div class="card form-card">
            <div class="card-header-custom d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold">Plan ID: #<?php echo $plan['id']; ?></h5>
                <a href="plan_management.php" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
            <div class="card-body p-4">
                <form method="POST">
                    
                    <div class="mb-3">
                        <label class="form-label">Plan Name</label>
                        <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($plan['name']); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" required><?php echo htmlspecialchars($plan['description']); ?></textarea>
                        <div class="form-text">Briefly describe what this plan includes.</div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Price (Post-tax)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light">P</span>
                                <input type="number" step="0.01" class="form-control" name="price" value="<?php echo $plan['price']; ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Plan Type</label>
                            <div class="form-check form-switch pt-2">
                                <input class="form-check-input" type="checkbox" name="is_walkin" id="walkInCheck" <?php if ($plan['is_walkin']) echo 'checked'; ?>>
                                <label class="form-check-label" for="walkInCheck">Is Walk-in Plan?</label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Validity Value</label>
                            <input type="number" class="form-control" name="validity_value" value="<?php echo $plan['validity_value']; ?>" required placeholder="e.g. 30">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Validity Period</label>
                            <select class="form-select" name="validity_period" required>
                                <option value="days" <?php if ($plan['validity_period'] == 'days') echo 'selected'; ?>>Days</option>
                                <option value="weeks" <?php if ($plan['validity_period'] == 'weeks') echo 'selected'; ?>>Weeks</option>
                                <option value="months" <?php if ($plan['validity_period'] == 'months') echo 'selected'; ?>>Months</option>
                            </select>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                        <a href="plan_management.php" class="btn btn-light border text-muted">Cancel</a>
                        <button type="submit" class="btn btn-maroon">Update Plan</button>
                    </div>
                </form>
            </div>
        </div>
        <?php else: ?>
            <div class="text-center py-5">
                <p class="text-muted">Plan information unavailable.</p>
                <a href="plan_management.php" class="btn btn-outline-secondary">Go Back</a>
            </div>
        <?php endif; ?>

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