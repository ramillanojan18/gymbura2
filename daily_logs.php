<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();

// Fetch logs (newest first)
$logsStmt = $db->query("SELECT d.*, u.photo FROM daily_logs d LEFT JOIN users u ON d.member_id = u.id ORDER BY d.log_time DESC");
$logs = $logsStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Logs | Gymbura Staff</title>
    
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
        .table tbody tr:last-child td { border-bottom: none; }
        .table tbody tr:hover { background-color: #fcfcfc; }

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

        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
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
            <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
                <img src="../assets/img/logo.png" alt="Logo" style="height: 40px; width: auto;">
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
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Daily Logs</h2>
                <p class="text-muted mb-0">Real-time attendance history.</p>
            </div>
            <a href="home.php" class="text-muted text-decoration-none small"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>

        <!-- Logs Table -->
        <div class="card-table table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 80px;">Photo</th>
                        <th>User Name</th>
                        <th>Time In</th>
                        <th>User ID</th>
                        <th class="text-end">Type</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($logs) > 0): ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <!-- Avatar -->
                                <td>
                                    <?php if ($log['photo']): ?>
                                        <img src="../<?php echo $log['photo']; ?>" class="avatar" alt="User">
                                    <?php else: ?>
                                        <div class="avatar-placeholder"><i class="bi bi-person-fill fs-5"></i></div>
                                    <?php endif; ?>
                                </td>

                                <!-- Name -->
                                <td class="fw-bold text-dark">
                                    <?php echo htmlspecialchars($log['name']); ?>
                                </td>

                                <!-- Time -->
                                <td>
                                    <div class="d-flex align-items-center">
                                        <i class="bi bi-clock me-2 text-muted"></i>
                                        <div>
                                            <div class="fw-semibold text-dark"><?php echo date('h:i A', strtotime($log['log_time'])); ?></div>
                                            <div class="small text-muted"><?php echo date('M d, Y', strtotime($log['log_time'])); ?></div>
                                        </div>
                                    </div>
                                </td>

                                <!-- ID -->
                                <td>
                                    <code class="text-muted bg-light border px-2 py-1 rounded">
                                        <?php echo $log['member_id'] ?? $log['temporary_id']; ?>
                                    </code>
                                </td>

                                <!-- Type Badge -->
                                <td class="text-end">
                                    <?php if (!empty($log['member_id'])): ?>
                                        <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-3 border border-primary-subtle">Member</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning bg-opacity-10 text-warning-emphasis rounded-pill px-3 border border-warning-subtle">Walk-in</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="bi bi-clipboard-x fs-1 d-block mb-2 opacity-50"></i>
                                No logs recorded yet today.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
    </div>

    <!-- FOOTER -->
    <footer>
        <div class="container">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> Gymbura Staff Panel. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>