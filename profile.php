<?php
session_start();
require_once '../includes/functions.php';
checkRole('member');

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];
$error = '';
$success = '';

// Fetch current profile
$profileStmt = $db->prepare("SELECT * FROM users WHERE id = :id");
$profileStmt->execute(['id' => $userId]);
$profile = $profileStmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. UPDATE PROFILE LOGIC
    if (isset($_POST['update_profile'])) {
        
        // Use existing DB value if POST is missing (Safety Check)
        $first_name = $_POST['first_name'] ?? $profile['first_name'];
        $last_name = $_POST['last_name'] ?? $profile['last_name'];
        $address = $_POST['address'] ?? $profile['address'];
        $age = $_POST['age'] ?? $profile['age'];
        $birthday = $_POST['birthday'] ?? $profile['birthday'];
        $gender = $_POST['gender'] ?? $profile['gender'];
        $phone = $_POST['phone'] ?? $profile['phone'];
        
        // Optional Fields (Stats & Emergency)
        $height = !empty($_POST['height']) ? (float)$_POST['height'] : $profile['height'];
        $weight = !empty($_POST['weight']) ? (float)$_POST['weight'] : $profile['weight'];
        $emergency_name = $_POST['emergency_name'] ?? $profile['emergency_name'];
        $emergency_contact = $_POST['emergency_contact'] ?? $profile['emergency_contact'];
        $emergency_relationship = $_POST['emergency_relationship'] ?? $profile['emergency_relationship'];

        // Handle Photo Upload
        $photoPath = $profile['photo'];
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
            $uploaded = uploadFile($_FILES['photo'], '../uploads/photos/');
            if ($uploaded) {
                $photoPath = $uploaded;
            } else {
                $error = "Photo upload failed.";
            }
        }

        if (empty($error)) {
            $updateStmt = $db->prepare("
                UPDATE users SET first_name = :first_name, last_name = :last_name, address = :address, age = :age, birthday = :birthday, gender = :gender,
                phone = :phone, height = :height, weight = :weight, emergency_name = :emergency_name, emergency_contact = :emergency_contact, emergency_relationship = :emergency_relationship, photo = :photo
                WHERE id = :id
            ");
            $params = [
                'first_name' => $first_name, 'last_name' => $last_name, 'address' => $address, 'age' => $age, 'birthday' => $birthday, 'gender' => $gender,
                'phone' => $phone, 'height' => $height, 'weight' => $weight, 'emergency_name' => $emergency_name, 'emergency_contact' => $emergency_contact,
                'emergency_relationship' => $emergency_relationship, 'photo' => $photoPath, 'id' => $userId
            ];
            if ($updateStmt->execute($params)) {
                $success = "Profile updated successfully.";
                $_SESSION['name'] = $first_name . ' ' . $last_name; 
                
                // Refresh data immediately
                $profileStmt->execute(['id' => $userId]);
                $profile = $profileStmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $error = "Failed to update profile.";
            }
        }
    } 
    // 2. CHANGE PASSWORD LOGIC
    elseif (isset($_POST['change_password'])) {
        $currentPass = trim($_POST['current_password']);
        $newPass = trim($_POST['new_password']);
        $confirmPass = trim($_POST['confirm_password']);

        if (empty($currentPass) || empty($newPass) || empty($confirmPass)) {
            $error = "All password fields required.";
        } elseif ($newPass !== $confirmPass) {
            $error = "New passwords do not match.";
        } else {
            $passStmt = $db->prepare("SELECT password FROM users WHERE id = :id");
            $passStmt->execute(['id' => $userId]);
            $hashedPass = $passStmt->fetchColumn();

            if (password_verify($currentPass, $hashedPass)) {
                $newHashedPass = hashPassword($newPass);
                $updatePassStmt = $db->prepare("UPDATE users SET password = :password WHERE id = :id");
                if ($updatePassStmt->execute(['password' => $newHashedPass, 'id' => $userId])) {
                    $success = "Password changed successfully.";
                } else {
                    $error = "Failed to change password.";
                }
            } else {
                $error = "Current password incorrect.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Gymbura</title>
    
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
        .form-control, .form-select {
            border-color: var(--border-subtle);
            padding: 10px 15px;
        }
        .form-control:focus, .form-select:focus {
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

        .section-title {
            color: var(--brand-maroon);
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 700;
            margin-bottom: 15px;
            padding-bottom: 5px;
            border-bottom: 2px solid var(--border-subtle);
            display: inline-block;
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
                    <li class="nav-item"><a class="nav-link" href="goals.php">Goals</a></li>
                    <li class="nav-item"><a class="nav-link" href="attendance.php">Attendance</a></li>
                    <li class="nav-item"><a class="nav-link" href="notifications.php">Notifications</a></li>
                    <li class="nav-item active"><a class="nav-link" href="profile.php"><i class="bi bi-person-circle"></i></a></li>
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
                <p class="text-muted mb-0">Update your personal details and account settings.</p>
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
            
            <!-- LEFT COLUMN: EDIT FORM -->
            <div class="col-lg-8">
                <div class="profile-card">
                    <div class="card-header-custom"><i class="bi bi-person-lines-fill me-2 text-muted"></i>Personal Information</div>
                    <div class="p-4">
                        <form method="POST" enctype="multipart/form-data">
                            
                            <div class="text-center mb-4">
                                <div class="profile-img-container">
                                    <?php 
                                        $displayPhoto = $profile['photo'];
                                        if(!empty($displayPhoto) && file_exists("../" . $displayPhoto)) {
                                            $imgSrc = "../" . $displayPhoto;
                                        } else {
                                            $imgSrc = null;
                                        }
                                    ?>
                                    <?php if ($imgSrc): ?>
                                        <img src="<?php echo $imgSrc; ?>" class="profile-img">
                                    <?php else: ?>
                                        <div class="profile-img bg-light d-flex align-items-center justify-content-center border"><i class="bi bi-person fs-1 text-muted"></i></div>
                                    <?php endif; ?>
                                </div>
                                <label class="btn btn-sm btn-outline-dark">
                                    <i class="bi bi-camera me-1"></i> Update Photo
                                    <input type="file" name="photo" hidden accept="image/*">
                                </label>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label">First Name</label><input type="text" class="form-control" name="first_name" value="<?php echo htmlspecialchars($profile['first_name']); ?>" required></div>
                                <div class="col-md-6"><label class="form-label">Last Name</label><input type="text" class="form-control" name="last_name" value="<?php echo htmlspecialchars($profile['last_name']); ?>" required></div>
                                
                                <div class="col-12"><label class="form-label">Address</label><textarea class="form-control" name="address" rows="2" required><?php echo htmlspecialchars($profile['address']); ?></textarea></div>
                                
                                <div class="col-6"><label class="form-label">Birthday</label><input type="date" class="form-control" name="birthday" value="<?php echo $profile['birthday']; ?>" required></div>
                                <div class="col-6"><label class="form-label">Age</label><input type="number" class="form-control" name="age" value="<?php echo $profile['age']; ?>" required></div>
                                
                                <div class="col-6"><label class="form-label">Gender</label>
                                    <select class="form-select" name="gender" required>
                                        <option value="male" <?php if ($profile['gender'] == 'male') echo 'selected'; ?>>Male</option>
                                        <option value="female" <?php if ($profile['gender'] == 'female') echo 'selected'; ?>>Female</option>
                                        <option value="other" <?php if ($profile['gender'] == 'other') echo 'selected'; ?>>Other</option>
                                    </select>
                                </div>
                                <div class="col-6"><label class="form-label">Phone</label><input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($profile['phone']); ?>" required></div>
                            </div>

                            <div class="mt-4 pt-3 border-top text-end"><button type="submit" name="update_profile" class="btn btn-maroon">Save Changes</button></div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- RIGHT COLUMN: STATS & SECURITY -->
            <div class="col-lg-4">
                
                <!-- Body Stats -->
                <div class="profile-card mb-4" style="height: auto;">
                    <div class="card-header-custom"><i class="bi bi-activity me-2 text-muted"></i>Body Stats</div>
                    <div class="p-4">
                        <form method="POST">
                            <!-- Hidden inputs to preserve required fields -->
                            <input type="hidden" name="update_profile" value="1">
                            <div class="mb-3"><label class="form-label">Height (cm)</label><input type="number" step="0.01" class="form-control" name="height" value="<?php echo $profile['height']; ?>"></div>
                            <div class="mb-3"><label class="form-label">Weight (kg)</label><input type="number" step="0.01" class="form-control" name="weight" value="<?php echo $profile['weight']; ?>"></div>
                            <button type="submit" class="btn btn-sm btn-outline-dark w-100">Update Stats</button>
                        </form>
                    </div>
                </div>

                <!-- Emergency -->
                <div class="profile-card mb-4" style="height: auto;">
                    <div class="card-header-custom"><i class="bi bi-telephone-plus me-2 text-muted"></i>Emergency Contact</div>
                    <div class="p-4">
                        <form method="POST">
                            <input type="hidden" name="update_profile" value="1">
                            <div class="mb-2"><input type="text" class="form-control form-control-sm" name="emergency_name" placeholder="Name" value="<?php echo htmlspecialchars($profile['emergency_name']); ?>"></div>
                            <div class="mb-2"><input type="text" class="form-control form-control-sm" name="emergency_relationship" placeholder="Relationship" value="<?php echo htmlspecialchars($profile['emergency_relationship']); ?>"></div>
                            <div class="mb-3"><input type="text" class="form-control form-control-sm" name="emergency_contact" placeholder="Contact No." value="<?php echo htmlspecialchars($profile['emergency_contact']); ?>"></div>
                            <button type="submit" class="btn btn-sm btn-outline-dark w-100">Update Contact</button>
                        </form>
                    </div>
                </div>

                <!-- Security -->
                <div class="profile-card" style="height: auto;">
                    <div class="card-header-custom text-danger"><i class="bi bi-shield-lock me-2"></i>Security</div>
                    <div class="p-4">
                        <form method="POST">
                            <div class="mb-2"><input type="password" class="form-control form-control-sm" name="current_password" placeholder="Current Password" required></div>
                            <div class="mb-2"><input type="password" class="form-control form-control-sm" name="new_password" placeholder="New Password" required></div>
                            <div class="mb-3"><input type="password" class="form-control form-control-sm" name="confirm_password" placeholder="Confirm New Password" required></div>
                            <div class="mt-4 pt-3 border-top d-grid"><button type="submit" name="change_password" class="btn btn-dark">Update Password</button></div>
                        </form>
                    </div>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>