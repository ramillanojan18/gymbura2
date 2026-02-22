<?php
session_start();
require_once '../includes/functions.php';
checkRole('member');

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];
$error = '';
$success = '';

// Fetch goals
$goalsStmt = $db->prepare("SELECT * FROM goals WHERE member_id = :id ORDER BY created_at DESC");
$goalsStmt->execute(['id' => $userId]);
$goals = $goalsStmt->fetchAll(PDO::FETCH_ASSOC);

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. CREATE GOAL
    if (isset($_POST['create_goal'])) {
        $name = trim($_POST['name']);
        $description = trim($_POST['description']);
        $target = trim($_POST['target']);

        if (empty($name) || empty($description) || empty($target)) {
            $error = "All fields required.";
        } else {
            $stmt = $db->prepare("INSERT INTO goals (member_id, name, description, target_data) VALUES (:member, :name, :desc, :target)");
            if ($stmt->execute(['member' => $userId, 'name' => $name, 'desc' => $description, 'target' => $target])) {
                $success = "Goal created successfully.";
                header('Location: goals.php'); 
                exit;
            } else {
                $error = "Failed to create goal.";
            }
        }
    } 
    // 2. UPDATE GOAL
    elseif (isset($_POST['update_goal'])) {
        $goalId = (int)$_POST['goal_id'];
        $newData = trim($_POST['new_data']);

        if (empty($newData)) {
            $error = "New data required.";
        } else {
            $goalStmt = $db->prepare("SELECT progress_history FROM goals WHERE id = :id AND member_id = :member");
            $goalStmt->execute(['id' => $goalId, 'member' => $userId]);
            $historyJson = $goalStmt->fetchColumn();
            $history = json_decode($historyJson ?? '[]', true);
            if (!is_array($history)) $history = [];
            $history[] = ['date' => date('Y-m-d'), 'value' => $newData];

            $updateStmt = $db->prepare("UPDATE goals SET progress_history = :history WHERE id = :id");
            if ($updateStmt->execute(['history' => json_encode($history), 'id' => $goalId])) {
                $success = "Progress updated successfully.";
                header('Location: goals.php'); 
                exit;
            } else {
                $error = "Failed to update goal.";
            }
        }
    } 
    // 3. DELETE GOAL
    elseif (isset($_POST['delete_goal'])) {
        $goalId = (int)$_POST['goal_id'];
        $deleteStmt = $db->prepare("DELETE FROM goals WHERE id = :id AND member_id = :member");
        if ($deleteStmt->execute(['id' => $goalId, 'member' => $userId])) {
            $success = "Goal deleted successfully.";
            header('Location: goals.php');
            exit;
        } else {
            $error = "Failed to delete goal.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Goals | Gymbura</title>
    
    <!-- Dependencies -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        /* --- THEME VARIABLES (Same as home.php) --- */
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

        /* --- NAVBAR (Same as home.php) --- */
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

        /* --- GOAL CARDS UI --- */
        .goal-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-top: 4px solid var(--brand-maroon);
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.03);
            height: 100%;
            transition: transform 0.2s;
            display: flex;
            flex-direction: column;
        }
        .goal-card:hover { transform: translateY(-5px); }

        .card-header-custom {
            padding: 20px 20px 10px 20px;
            display: flex;
            justify-content: space-between;
        }

        .card-body-custom {
            padding: 0 20px 20px 20px;
            flex-grow: 1;
            display: flex;
            flex-direction: column;
        }

        .target-badge {
            font-size: 0.75rem;
            background: #f8f9fa;
            border: 1px solid #eee;
            color: #666;
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: 600;
        }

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

        /* Floating Action Button (Mobile Only) */
        .fab-btn { display: none; }
        @media (max-width: 991px) {
            .navbar { height: auto; padding: 10px 0; }
            .nav-link { height: auto; padding: 10px 0 !important; }
            .nav-link.active::after { display: none; }
            
            .desktop-add-btn { display: none; }
            .fab-btn {
                display: flex;
                position: fixed;
                bottom: 25px; right: 25px;
                width: 60px; height: 60px;
                background-color: var(--brand-maroon);
                color: white;
                border-radius: 50%;
                align-items: center; justify-content: center;
                box-shadow: 0 4px 15px rgba(106, 51, 54, 0.4);
                font-size: 1.8rem;
                z-index: 1000;
                border: none;
            }
        }

        /* --- FOOTER (Same as home.php) --- */
        footer {
            background-color: var(--bg-surface);
            border-top: 1px solid var(--border-subtle);
            padding: 30px 0;
            margin-top: auto;
            color: var(--text-muted);
            font-size: 0.9rem;
            text-align: center;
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
                    <li class="nav-item"><a class="nav-link active" href="goals.php">Goals</a></li>
                    <li class="nav-item"><a class="nav-link" href="attendance.php">Attendance</a></li>
                    <li class="nav-item"><a class="nav-link" href="notifications.php">Notifications</a></li>
                    <li class="nav-item"><a class="nav-link" href="member_profile.php"><i class="bi bi-person-circle"></i></a></li> <!-- Profile as icon -->
                    <li class="nav-item ms-lg-4 mt-3 mt-lg-0">
                        <a href="../logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <div class="container py-5">
        
        <!-- Alerts -->
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 mb-4"><?php echo $error; ?> <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 mb-4"><?php echo $success; ?> <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-5">
            <div>
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">My Goals</h2>
                <p class="text-muted mb-0">Push your limits, track your results.</p>
            </div>
            <button class="btn btn-maroon desktop-add-btn shadow-sm" data-bs-toggle="modal" data-bs-target="#createGoalModal">
                <i class="bi bi-plus-lg me-1"></i> New Goal
            </button>
        </div>

        <!-- Goals Grid -->
        <div class="row g-4">
            <?php if (empty($goals)): ?>
                <div class="col-12 text-center py-5">
                    <div class="mb-3"><i class="bi bi-trophy text-muted opacity-25" style="font-size: 4rem;"></i></div>
                    <h5 class="text-muted">No goals set yet</h5>
                    <p class="text-muted small">Create your first goal to start tracking.</p>
                </div>
            <?php else: ?>
                <?php foreach ($goals as $g): 
                    $history = json_decode($g['progress_history'] ?? '[]', true);
                    // Extract numeric target for graph scaling
                    $targetVal = floatval(preg_replace('/[^0-9.]/', '', $g['target_data']));
                    if($targetVal == 0) $targetVal = 100; // Default max if parsing fails
                ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <div class="goal-card">
                        <div class="card-header-custom">
                            <div>
                                <h5 class="fw-bold mb-1 text-dark"><?php echo htmlspecialchars($g['name']); ?></h5>
                                <span class="target-badge">Target: <?php echo htmlspecialchars($g['target_data']); ?></span>
                            </div>
                            <form method="POST" onsubmit="return confirm('Delete this goal?');">
                                <input type="hidden" name="goal_id" value="<?php echo $g['id']; ?>">
                                <input type="hidden" name="delete_goal" value="1">
                                <button type="submit" class="btn btn-sm text-secondary p-0" title="Delete"><i class="bi bi-trash"></i></button>
                            </form>
                        </div>

                        <div class="card-body-custom">
                            <p class="small text-muted mb-3"><?php echo htmlspecialchars($g['description']); ?></p>
                            
                            <!-- Chart Area -->
                            <div style="height: 150px; width: 100%; margin-bottom: auto;">
                                <canvas id="chart_<?php echo $g['id']; ?>"></canvas>
                            </div>

                            <!-- Update Input -->
                            <form method="POST" class="mt-3">
                                <input type="hidden" name="goal_id" value="<?php echo $g['id']; ?>">
                                <input type="hidden" name="update_goal" value="1">
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control" name="new_data" placeholder="Current Value" required>
                                    <button class="btn btn-outline-secondary" type="submit">Log</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Chart Script -->
                    <script>
                        document.addEventListener("DOMContentLoaded", function() {
                            const ctx = document.getElementById('chart_<?php echo $g['id']; ?>').getContext('2d');
                            const historyData = <?php echo json_encode($history); ?>;
                            const targetVal = <?php echo $targetVal; ?>;
                            
                            let labels = historyData.length ? historyData.map(h => h.date) : ['Start'];
                            let dataPoints = historyData.length ? historyData.map(h => parseFloat(h.value)) : [0];

                            new Chart(ctx, {
                                type: 'line',
                                data: { 
                                    labels: labels, 
                                    datasets: [{ 
                                        label: 'Progress', 
                                        data: dataPoints, 
                                        borderColor: '#6A3336',
                                        backgroundColor: 'rgba(106, 51, 54, 0.05)',
                                        borderWidth: 2,
                                        pointRadius: 3,
                                        pointBackgroundColor: '#6A3336',
                                        tension: 0.3,
                                        fill: true 
                                    }] 
                                },
                                options: { 
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    plugins: { legend: { display: false } },
                                    scales: { 
                                        x: { display: false },
                                        y: { 
                                            beginAtZero: true,
                                            suggestedMax: targetVal * 1.1 
                                        }
                                    }
                                }
                            });
                        });
                    </script>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Create Goal Modal -->
    <div class="modal fade" id="createGoalModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-bottom-0">
                    <h5 class="modal-title fw-bold">Set New Goal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form method="POST">
                        <input type="hidden" name="create_goal" value="1">
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Goal Type</label>
                            <select class="form-select" name="name" required>
                                <option value="" selected disabled>Select...</option>
                                <option value="Weight Loss">Weight Loss</option>
                                <option value="Muscle Gain">Muscle Gain</option>
                                <option value="Bench Press">Bench Press</option>
                                <option value="Squat">Squat</option>
                                <option value="Deadlift">Deadlift</option>
                                <option value="Running">Running Distance</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Target</label>
                            <input type="text" class="form-control" name="target" placeholder="e.g. 100kg" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Description</label>
                            <textarea class="form-control" name="description" rows="2" required></textarea>
                        </div>
                        <div class="d-grid mt-4">
                            <button type="submit" class="btn btn-maroon">Create Goal</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Mobile FAB -->
    <button class="fab-btn" data-bs-toggle="modal" data-bs-target="#createGoalModal">
        <i class="bi bi-plus-lg"></i>
    </button>

    <!-- FOOTER -->
    <footer>
        <div class="container">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> Gymbura Member Panel. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>