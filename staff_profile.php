<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];
$error = '';
$success = '';

// Fetch current profile data
$stmt = $db->prepare("SELECT * FROM users WHERE id = :id AND role = 'staff'");
$stmt->execute(['id' => $userId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. UPDATE PROFILE
    if (isset($_POST['update_profile'])) {
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);
        $address = trim($_POST['address']);

        // Default to existing photo path
        $photoPath = $profile['photo'];

        // --- HANDLE PHOTO UPLOAD ---
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'gif'];
            $filename = $_FILES['photo']['name'];
            $filesize = $_FILES['photo']['size'];
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            if (!in_array($ext, $allowed)) {
                $error = "Invalid file type. Only JPG, PNG, and GIF allowed.";
            } elseif ($filesize > 5 * 1024 * 1024) { // 5MB Limit
                $error = "File size too large (Max 5MB).";
            } else {
                // Ensure directory exists
                $targetDir = "../uploads/photos/";
                if (!file_exists($targetDir)) {
                    mkdir($targetDir, 0777, true);
                }

                // Create unique filename to prevent caching issues
                $newFilename = "staff_" . $userId . "_" . time() . "." . $ext;
                $targetFile = $targetDir . $newFilename;

                if (move_uploaded_file($_FILES['photo']['tmp_name'], $targetFile)) {
                    // Save path for DB (relative to root, without '../')
                    $photoPath = "uploads/photos/" . $newFilename;
                } else {
                    $error = "Failed to save uploaded photo.";
                }
            }
        }
        // --- END PHOTO UPLOAD ---

        if (empty($error)) {
            $updateStmt = $db->prepare("
                UPDATE users 
                SET first_name = :fname, last_name = :lname, email = :email, phone = :phone, address = :address, photo = :photo 
                WHERE id = :id
            ");
            $params = [
                'fname' => $first_name,
                'lname' => $last_name,
                'email' => $email,
                'phone' => $phone,
                'address' => $address,
                'photo' => $photoPath,
                'id' => $userId
            ];

            if ($updateStmt->execute($params)) {
                $success = "Profile updated successfully.";
                $_SESSION['name'] = $first_name . ' ' . $last_name; 
                
                // Refresh data to show new image immediately
                $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
                $stmt->execute(['id' => $userId]);
                $profile = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $error = "Database update failed.";
            }
        }
    } 
    // 2. CHANGE PASSWORD (Same as before)
    elseif (isset($_POST['change_password'])) {
        $currentPass = $_POST['current_password'];
        $newPass = $_POST['new_password'];
        $confirmPass = $_POST['confirm_password'];

        if (empty($currentPass) || empty($newPass) || empty($confirmPass)) {
            $error = "All password fields are required.";
        } elseif ($newPass !== $confirmPass) {
            $error = "New passwords do not match.";
        } else {
            $passStmt = $db->prepare("SELECT password FROM users WHERE id = :id");
            $passStmt->execute(['id' => $userId]);
            $hashedPassword = $passStmt->fetchColumn();

            if (password_verify($currentPass, $hashedPassword)) {
                $newHashed = hashPassword($newPass);
                $updatePass = $db->prepare("UPDATE users SET password = :pass WHERE id = :id");
                if ($updatePass->execute(['pass' => $newHashed, 'id' => $userId])) {
                    $success = "Password changed successfully.";
                } else {
                    $error = "Failed to update password.";
                }
            } else {
                $error = "Incorrect current password.";
            }
        }
    }
}

$dailyRevenue = $db->query("SELECT SUM(total_amount) FROM transactions WHERE DATE(transaction_date) = CURDATE() AND staff_id = " . $_SESSION['user_id'])->fetchColumn() ?? 0;
$weeklyRevenue = $db->query("SELECT SUM(total_amount) FROM transactions WHERE WEEK(transaction_date) = WEEK(CURDATE()) AND staff_id = " . $_SESSION['user_id'])->fetchColumn() ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Gymbura Staff</title>
    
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

        /* --- PROFILE CARD --- */
        .profile-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            overflow: hidden;
            height: 100%;
        }
        
        .card-header-custom {
            padding: 20px;
            background-color: #fcfcfc;
            border-bottom: 1px solid var(--border-subtle);
            font-weight: 700;
            color: var(--brand-dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .profile-img-container {
            position: relative;
            width: 120px;
            height: 120px;
            margin: 0 auto 20px;
        }
        .profile-img {
            width: 100%; height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--bg-page);
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }

        .form-label {
            font-weight: 600;
            color: var(--brand-dark);
            font-size: 0.9rem;
        }
        .form-control {
            border-color: var(--border-subtle);
            padding: 10px 15px;
        }
        .form-control:focus {
            border-color: var(--brand-maroon);
            box-shadow: 0 0 0 0.2rem rgba(106, 51, 54, 0.15);
        }

        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
            padding: 10px 25px;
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
                    <li class="nav-item"><a class="nav-link" href="members.php">Members</a></li>
                    <li class="nav-item"><a class="nav-link" href="enroll_member.php">Enroll</a></li>
                    <li class="nav-item"><a class="nav-link" href="walkin.php">Walk-in</a></li>
                    <li class="nav-item"><a class="nav-link" href="announcements.php">Announcement</a></li>
                    <li class="nav-item active"><a class="nav-link" href="staff_profile.php"><i class="bi bi-person-circle"></i></a></li>
                    <li class="nav-item ms-lg-4 mt-3 mt-lg-0">
                        <a href="../logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <div class="container py-4">
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">My Profile</h2>
                <p class="text-muted mb-0">Manage your personal information and security.</p>
            </div>
            <a href="home.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger shadow-sm border-0 mb-4"><i class="bi bi-exclamation-circle me-2"></i> <?php echo $error; ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success shadow-sm border-0 mb-4"><i class="bi bi-check-circle me-2"></i> <?php echo $success; ?></div>
        <?php endif; ?>

        <div class="row g-4">
            
            <!-- LEFT COLUMN: Profile Info -->
            <div class="col-lg-7">
                <div class="profile-card">
                    <div class="card-header-custom">
                        <i class="bi bi-person-badge me-2 text-muted"></i>Staff Information
                    </div>
                    <div class="p-4">
                        <form method="POST" enctype="multipart/form-data">
                            
                            <!-- Image -->
                            <div class="text-center mb-4">
                                <div class="profile-img-container">
                                    <?php 
                                        // HANDLE IMAGE DISPLAY LOGIC
                                        $dbPath = $profile['photo'];
                                        $displayPath = null;

                                        // If path exists in DB and file exists on server
                                        if (!empty($dbPath)) {
                                            // The file is in '../uploads/photos/...' relative to this script
                                            if (file_exists("../" . $dbPath)) {
                                                $displayPath = "../" . $dbPath;
                                            }
                                        }
                                    ?>
                                    
                                    <?php if ($displayPath): ?>
                                        <img src="<?php echo $displayPath; ?>" class="profile-img">
                                    <?php else: ?>
                                        <div class="profile-img bg-light d-flex align-items-center justify-content-center border">
                                            <i class="bi bi-person fs-1 text-muted"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <label class="btn btn-sm btn-outline-dark">
                                    <i class="bi bi-camera me-1"></i> Update Photo
                                    <input type="file" name="photo" hidden accept="image/*">
                                </label>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">First Name</label>
                                    <input type="text" class="form-control" name="first_name" value="<?php echo htmlspecialchars($profile['first_name']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Last Name</label>
                                    <input type="text" class="form-control" name="last_name" value="<?php echo htmlspecialchars($profile['last_name']); ?>" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Email Address</label>
                                    <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($profile['email']); ?>" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Phone Number</label>
                                    <input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($profile['phone']); ?>">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Address</label>
                                    <textarea class="form-control" name="address" rows="2"><?php echo htmlspecialchars($profile['address']); ?></textarea>
                                </div>
                            </div>

                            <div class="mt-4 pt-3 border-top text-end">
                                <button type="submit" name="update_profile" class="btn btn-maroon">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            
            <!-- RIGHT COLUMN: Security -->
            <div class="col-lg-5">
                  <!-- REVENUE SECTION (Positioned Below) -->
                   <div class="profile-car">
                    <div class="card-header-custom text-success">
                        <i class="bi bi-cash-coin me-2"></i>Your Revenue
                    </div>
                    <div class="p-4">
                <div class="revenue-box rounded">
                    <div class="revenue-row">
                        <span>Today:</span>
                        <span class="revenue-amount">P<?php echo number_format($dailyRevenue, 2); ?></span>
                    </div>
                    <div class="revenue-row border-0">
                        <span>This Week:</span>
                        <span class="revenue-amount green">P<?php echo number_format($weeklyRevenue, 2); ?></span>
                    </div>
                </div>
                </div>
                

                <div class="profile-card">
                    <div class="card-header-custom text-danger">
                        <i class="bi bi-shield-lock me-2"></i>Security Settings
                    </div>
                    <div class="p-4">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Current Password</label>
                                <input type="password" class="form-control" name="current_password" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">New Password</label>
                                <input type="password" class="form-control" name="new_password" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Confirm New Password</label>
                                <input type="password" class="form-control" name="confirm_password" required>
                            </div>
                            
                            <div class="mt-4 pt-3 border-top d-grid">
                                <button type="submit" name="change_password" class="btn btn-dark">Update Password</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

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