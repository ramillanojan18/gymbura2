<?php
session_start();
require_once '../includes/functions.php'; // This already loads PHPMailer and sendEmail()
checkRole('admin');

$db = Database::getInstance()->getConnection();
$successMessage = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // ... (Your existing data collection code) ...
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $email = trim($_POST['email']);
    // ...

    // Validate
    if (empty($first_name) || empty($last_name) || empty($email)) {
        $error = "Required fields missing.";
    } else {
        // Check if email exists
        $checkStmt = $db->prepare("SELECT id FROM users WHERE email = :email");
        $checkStmt->execute(['email' => $email]);
        
        if ($checkStmt->fetch()) {
            $error = "Email already exists.";
        } else {
            // Upload photo & Hash password
            $photoPath = (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) 
                         ? uploadFile($_FILES['photo'], '../uploads/photos/') 
                         : 'assets/images/default_profile.jpg';

            $defaultPass = 'Staff.gymbura!';
            $hashedPass = hashPassword($defaultPass);

            // Insert into Database
            $stmt = $db->prepare("INSERT INTO users (role, photo, first_name, last_name, address, age, birthday, gender, email, phone, height, weight, emergency_name, emergency_contact, emergency_relationship, password, status) VALUES (:role, :photo, :first_name, :last_name, :address, :age, :birthday, :gender, :email, :phone, :height, :weight, :emergency_name, :emergency_contact, :emergency_relationship, :password, 'active')");
            
            $params = [
                'role' => $_POST['role'], 'photo' => $photoPath, 'first_name' => $first_name, 
                'last_name' => $last_name, 'address' => $_POST['address'], 'age' => (int)$_POST['age'], 
                'birthday' => $_POST['birthday'], 'gender' => $_POST['gender'], 'email' => $email, 
                'phone' => $_POST['phone'], 'height' => (float)$_POST['height'], 'weight' => (float)$_POST['weight'], 
                'emergency_name' => $_POST['emergency_name'], 'emergency_contact' => $_POST['emergency_contact'], 
                'emergency_relationship' => $_POST['emergency_relationship'], 'password' => $hashedPass
            ];

            if ($stmt->execute($params)) {
                // --- PREPARE EMAIL CONTENT ---
               // --- PREPARE PROFESSIONAL EMAIL CONTENT ---
$subject = "Welcome to the Gymbura Team – Your Account is Ready!";

$message = "
<div style='background-color: #F9F9F7; padding: 40px 10px; font-family: \"Segoe UI\", Helvetica, Arial, sans-serif;'>
    <div style='max-width: 600px; margin: 0 auto; background-color: #FFFFFF; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 10px rgba(0,0,0,0.05); border: 1px solid #EAEAEA;'>
        
        <div style='background-color: #6A3336; padding: 30px; text-align: center;'>
            <h1 style='color: #FFFFFF; margin: 0; font-size: 24px; letter-spacing: 1px; text-transform: uppercase;'>Gymbura Fitness Center</h1>
            <p style='color: #EAEAEA; margin: 5px 0 0 0; font-size: 14px;'>Strength • Community • Excellence</p>
        </div>

        <div style='padding: 40px 30px;'>
            <h2 style='color: #2C2C2C; margin-top: 0;'>Welcome to the Team, $first_name!</h2>
            <p style='color: #666; line-height: 1.6;'>We are excited to have you join the Gymbura staff. Your account has been set up and is ready for use. Please find your login credentials below:</p>
            
            <div style='background-color: #F8F9FA; border-left: 4px solid #6A3336; padding: 20px; margin: 25px 0;'>
                <p style='margin: 0; font-size: 15px; color: #2C2C2C;'><strong>Username:</strong> <span style='color: #6A3336;'>$email</span></p>
                <p style='margin: 10px 0 0 0; font-size: 15px; color: #2C2C2C;'><strong>Temporary Password:</strong> <span style='color: #6A3336;'>$defaultPass</span></p>
            </div>

            <p style='color: #666; font-size: 14px; font-style: italic;'>Note: For security purposes, Please change this temporary password upon your first login.</p>
            
            <div style='text-align: center; margin-top: 30px;'>
                <a href='http://localhost/gymbura/login.php' style='background-color: #6A3336; color: #FFFFFF; padding: 15px 30px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Login to Portal</a>
            </div>
        </div>

        <div style='background-color: #F8F9FA; padding: 20px; text-align: center; border-top: 1px solid #EAEAEA;'>
            <p style='color: #999; font-size: 12px; margin: 0;'>
                &copy; " . date('Y') . " Gymbura Fitness Center. All rights reserved.<br>
                This is an automated system message. Please do not reply to this email.
            </p>
        </div>
    </div>
</div>
";

// --- CALL YOUR EXISTING FUNCTION ---
$emailSent = sendEmail($email, $subject, $message);

                $emailStatus = $emailSent ? "Credentials sent to $email." : "<span class='text-danger'>Account created, but email failed.</span>";
                $successMessage = "Account created successfully! $emailStatus";
            } else {
                $error = "Failed to create account.";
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
    <title>Create Staff | Gymbura</title>
    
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
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            overflow: hidden;
        }
        
        .card-header-custom {
            background-color: #f8f9fa;
            border-bottom: 1px solid var(--border-subtle);
            padding: 20px 25px;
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
                <img src="../assets/img/logo.jpg" alt="Logo" style="height: 65px; width: auto;">
                GYMBURA <span class="badge bg-secondary ms-2 text-white" style="font-size: 0.7rem;">ADMIN</span>
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="adminNav">
                <ul class="navbar-nav ms-auto align-items-lg-center">
                    <li class="nav-item"><a class="nav-link" href="dashboard.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="members.php">Members</a></li>
                    <li class="nav-item"><a class="nav-link active" href="create_staff.php">Staff</a></li>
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
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">New Staff Account</h2>
                <p class="text-muted mb-0">Create credentials for gym administrators or staff.</p>
            </div>
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>

        <!-- Success/Error Alerts -->
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4">
                <i class="bi bi-exclamation-circle-fill me-2"></i> <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($successMessage): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4">
                <h5 class="alert-heading"><i class="bi bi-check-circle-fill me-2"></i>Account Created!</h5>
                <hr>
                <p class="mb-0"><?php echo $successMessage; ?></p>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Form Container -->
        <div class="form-card">
            <div class="card-header-custom">
                <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-person-badge me-2 text-muted"></i>Registration Form</h5>
            </div>
            <div class="card-body p-4">
                <form method="POST" enctype="multipart/form-data">
                    
                    <div class="row g-4">
                        <!-- Column 1: Personal Info -->
                        <div class="col-lg-6">
                            <div class="section-title">Personal Information</div>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">First Name</label>
                                    <input type="text" class="form-control" name="first_name" required placeholder="e.g. Juan">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Last Name</label>
                                    <input type="text" class="form-control" name="last_name" required placeholder="e.g. Dela Cruz">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" name="birthday" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Age</label>
                                    <input type="number" class="form-control" name="age" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Gender</label>
                                    <select class="form-select" name="gender" required>
                                        <option value="male">Male</option>
                                        <option value="female">Female</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Address</label>
                                    <textarea class="form-control" name="address" rows="2" required placeholder="Complete address"></textarea>
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">Height (cm)</label>
                                    <input type="number" step="0.01" class="form-control" name="height">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Weight (kg)</label>
                                    <input type="number" step="0.01" class="form-control" name="weight">
                                </div>
                            </div>
                        </div>

                        <!-- Column 2: Account & Emergency -->
                        <div class="col-lg-6">
                            <div class="section-title">Account Details</div>
                            
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label">System Role</label>
                                    <select class="form-select bg-light" name="role" required>
                                        <option value="staff">Staff</option>
                                        <option value="admin">Admin</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Profile Photo</label>
                                    <input type="file" class="form-control" name="photo">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Email (Username)</label>
                                    <input type="email" class="form-control" name="email" required placeholder="staff@gymbura.com">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Phone Number</label>
                                    <input type="text" class="form-control" name="phone" required placeholder="0912 345 6789">
                                </div>
                            </div>

                            <div class="section-title">Emergency Contact</div>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">Contact Person</label>
                                    <input type="text" class="form-control" name="emergency_name">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Relationship</label>
                                    <input type="text" class="form-control" name="emergency_relationship">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Contact Number</label>
                                    <input type="text" class="form-control" name="emergency_contact">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ACTION BUTTONS -->
                    <div class="mt-4 pt-4 border-top d-flex justify-content-end gap-2">
                        <a href="dashboard.php" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-maroon">Create Account</button>
                    </div>

                </form>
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