<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

// Enable error display for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

$db = Database::getInstance()->getConnection();
$successMessage = '';
$error = '';

// Fetch available plans, methods, and tax (Existing logic)
$plansStmt = $db->query("SELECT id, name, price, validity_period, validity_value FROM plans WHERE isActive = 1 AND is_walkin = 0 ORDER BY name;");
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);
$methodStmt = $db->query("SELECT id, name FROM payment_methods ORDER BY name");
$methods = $methodStmt->fetchAll(PDO::FETCH_ASSOC);
$taxStmt = $db->query("SELECT percentage FROM taxes LIMIT 1");
$taxPercent = $taxStmt->fetchColumn() ?? 0;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Collect user details
    $role = 'member';
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $address = trim($_POST['address']);
    $age = (int)$_POST['age'];
    $birthday = $_POST['birthday'];
    $gender = $_POST['gender'];
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $height = (float)$_POST['height'];
    $weight = (float)$_POST['weight'];
    $emergency_name = trim($_POST['emergency_name']);
    $emergency_contact = trim($_POST['emergency_contact']);
    $emergency_relationship = trim($_POST['emergency_relationship']);
    $planId = (int)$_POST['plan_id'];
    $paymentMethodId = (int)$_POST['payment_method_id'];

    if (empty($first_name) || empty($last_name) || empty($email) || empty($phone) || $planId <= 0 || $paymentMethodId <= 0) {
        $error = "Required fields missing.";
    } else {
        $checkStmt = $db->prepare("SELECT id FROM users WHERE email = :email");
        $checkStmt->execute(['email' => $email]);
        if ($checkStmt->fetch()) {
            $error = "Email already exists.";
        } else {
            $photoPath = (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) ? uploadFile($_FILES['photo'], '../uploads/photos/') : null;
            $defaultPass = 'Gymbura123!';
            $hashedPass = hashPassword($defaultPass);

            $stmt = $db->prepare("INSERT INTO users (role, photo, first_name, last_name, address, age, birthday, gender, email, phone, height, weight, emergency_name, emergency_contact, emergency_relationship, password, status) VALUES (:role, :photo, :first_name, :last_name, :address, :age, :birthday, :gender, :email, :phone, :height, :weight, :emergency_name, :emergency_contact, :emergency_relationship, :password, 'active')");
            
            $params = ['role' => $role, 'photo' => $photoPath, 'first_name' => $first_name, 'last_name' => $last_name, 'address' => $address, 'age' => $age, 'birthday' => $birthday, 'gender' => $gender, 'email' => $email, 'phone' => $phone, 'height' => $height, 'weight' => $weight, 'emergency_name' => $emergency_name, 'emergency_contact' => $emergency_contact, 'emergency_relationship' => $emergency_relationship, 'password' => $hashedPass];

            if ($stmt->execute($params)) {
                $newId = $db->lastInsertId();
                $planStmt = $db->prepare("SELECT name, price, validity_period, validity_value FROM plans WHERE id = :id");
                $planStmt->execute(['id' => $planId]);
                $planDetails = $planStmt->fetch(PDO::FETCH_ASSOC);

                if ($planDetails) {
                    $startDate = new DateTime();
                    $intervalSpec = 'P' . $planDetails['validity_value'] . strtoupper(substr($planDetails['validity_period'], 0, 1));
                    $endDate = (clone $startDate)->add(new DateInterval($intervalSpec));

                    // Insert subscription
                    $subStmt = $db->prepare("INSERT INTO subscriptions (member_id, plan_id, start_date, end_date, status) VALUES (:member_id, :plan_id, :start_date, :end_date, 'active')");
                    $subStmt->execute(['member_id' => $newId, 'plan_id' => $planId, 'start_date' => $startDate->format('Y-m-d'), 'end_date' => $endDate->format('Y-m-d')]);

                    // Payment and Transaction Logic
                    $methodStmt = $db->prepare("SELECT name FROM payment_methods WHERE id = :id");
                    $methodStmt->execute(['id' => $paymentMethodId]);
                    $methodName = $methodStmt->fetchColumn();

                    $price = (float)$planDetails['price'];
                    $taxRate = $taxPercent / 100;
                    $amountBeforeTax = $price / (1 + $taxRate);
                    $taxAmount = $price - $amountBeforeTax;
                    $cashPaid = isset($_POST['cash_paid']) ? (float)$_POST['cash_paid'] : null;
                    $changeGiven = $cashPaid ? $cashPaid - $price : null;
                    $referenceNumber = $_POST['reference_number'] ?? null;
                    $proofPath = (isset($_FILES['proof_image']) && $_FILES['proof_image']['error'] == 0) ? uploadFile($_FILES['proof_image'], '../uploads/proofs/') : null;

                    $transactionId = 'TX' . time() . rand(1000, 9999);
                    $transStmt = $db->prepare("INSERT INTO transactions (transaction_id, staff_id, customer_id, plan_id, amount_before_tax, tax_amount, total_amount, payment_method, cash_paid, change_given, reference_number, proof_image) VALUES (:trans_id, :staff_id, :customer_id, :plan_id, :before_tax, :tax, :total, :method, :cash_paid, :change, :ref, :proof)");
                    
                    if ($transStmt->execute(['trans_id' => $transactionId, 'staff_id' => $_SESSION['user_id'], 'customer_id' => $newId, 'plan_id' => $planId, 'before_tax' => $amountBeforeTax, 'tax' => $taxAmount, 'total' => $price, 'method' => $methodName, 'cash_paid' => $cashPaid, 'change' => $changeGiven, 'ref' => $referenceNumber, 'proof' => $proofPath])) {
                        
                        $successMessage = "Member enrolled successfully!";

                        // --- EMAIL TRIGGER (Inside the Success Block) ---
                       // Format the end date for a cleaner look (e.g., January 26, 2026)
$formattedExpiry = $endDate->format('F j, Y');

$subject = "Welcome to Gymbura, $first_name!";
$message = "
<div style='background-color: #F9F9F7; padding: 30px; font-family: sans-serif;'>
    <div style='max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 8px; border: 1px solid #ddd; overflow: hidden;'>
        <div style='background-color: #6A3336; color: #ffffff; padding: 20px; text-align: center;'>
            <h2 style='margin: 0;'>WELCOME TO GYMBURA</h2>
            <p style='margin: 5px 0 0;'>Strength • Community • Excellence</p>
        </div>
        <div style='padding: 30px;'>
            <p>Hi <strong>$first_name</strong>,</p>
            <p>Thank you for enrolling at <strong>Gymbura Fitness Center</strong>! Your membership is now active and we are excited to see you on the gym floor.</p>
            
            <div style='background-color: #f8f9fa; border-left: 4px solid #6A3336; padding: 15px; margin: 20px 0;'>
                <p style='margin: 5px 0;'><strong>Plan:</strong> {$planDetails['name']}</p>
                <p style='margin: 5px 0;'><strong>Membership Expires:</strong> <span style='color: #d9534f; font-weight: bold;'>$formattedExpiry</span></p>
                <hr style='border: 0; border-top: 1px solid #eee; margin: 10px 0;'>
                <p style='margin: 5px 0;'><strong>Username:</strong> $email</p> <br>
                <p style='margin: 5px 0;'><strong>Temporary Password:</strong> $defaultPass</p>
            </div>

            <p style='font-size: 14px; color: #666;'>Keep this email for your records. You can use the credentials above to log in to our portal and track your progress.</p>
            
            <div style='text-align: center; margin-top: 25px;'>
                <a href='http://localhost/gymbura/login.php' style='background-color: #6A3336; color: #ffffff; padding: 12px 25px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>Login to Portal</a>
            </div>
        </div>
        <div style='background-color: #f1f1f1; padding: 15px; text-align: center; font-size: 12px; color: #888;'>
            &copy; " . date('Y') . " Gymbura Fitness Center. Let's get stronger together!
        </div>
    </div>
</div>";

sendEmail($email, $subject, $message);
                    }
                }
            } else {
                $error = "Failed to enroll member.";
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
    <title>Enroll Member | Gymbura Staff</title>
    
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

        /* --- FORM STYLES --- */
        .form-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            overflow: hidden;
        }
        
        .card-header-custom {
            padding: 20px 30px;
            background-color: #fcfcfc;
            border-bottom: 1px solid var(--border-subtle);
            font-weight: 700;
            color: var(--brand-dark);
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
            padding: 12px 30px;
            font-weight: 600;
            border-radius: 6px;
            transition: background 0.2s;
        }
        .btn-maroon:hover { background-color: #55292b; color: white; }

        /* --- RECEIPT MODAL --- */
        .receipt-container {
            font-family: 'Courier New', Courier, monospace;
            background: #fff;
            padding: 20px;
            border: 1px solid #ddd;
            font-size: 0.9rem;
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
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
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
                    <li class="nav-item"><a class="nav-link active" href="enroll_member.php">Enroll</a></li>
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
        
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Member Registration</h2>
                <p class="text-muted mb-0">Enroll a new member and process payment.</p>
            </div>
            <a href="home.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger shadow-sm border-0 mb-4"><i class="bi bi-exclamation-circle me-2"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($successMessage): ?>
            <!-- RECEIPT MODAL AUTO-TRIGGER -->
            <div class="alert alert-success shadow-sm border-0 mb-4">
                <i class="bi bi-check-circle-fill me-2"></i> Member enrolled successfully!
                <button type="button" class="btn btn-sm btn-success ms-3" data-bs-toggle="modal" data-bs-target="#receiptModal">View Receipt & Credentials</button>
            </div>
        <?php endif; ?>

        <div class="form-card">
            <div class="card-header-custom">
                <i class="bi bi-person-plus-fill me-2 text-muted"></i>Registration Form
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
                                    <input type="text" class="form-control" name="first_name" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Last Name</label>
                                    <input type="text" class="form-control" name="last_name" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Birthday</label>
                                    <input type="date" class="form-control" name="birthday" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Age</label>
                                    <input type="number" class="form-control" name="age" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Gender</label>
                                    <select class="form-select" name="gender" required>
                                        <option value="male">Male</option>
                                        <option value="female">Female</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Address</label>
                                    <textarea class="form-control" name="address" rows="2" required></textarea>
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

                        <!-- Column 2: Account & Payment -->
                        <div class="col-lg-6">
                            <div class="section-title">Contact & Subscription</div>
                            
                            <div class="row g-3 mb-4">
                                <div class="col-12">
                                    <label class="form-label">Email (Username)</label>
                                    <input type="email" class="form-control" name="email" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Phone Number</label>
                                    <input type="text" class="form-control" name="phone" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Profile Photo</label>
                                    <input type="file" class="form-control" name="photo">
                                </div>
                                <div class="col-12">
                                    <label class="form-label text-maroon fw-bold">Select Subscription Plan</label>
                                    <select class="form-select border-danger" name="plan_id" required>
                                        <option value="">Choose Plan...</option>
                                        <?php foreach ($plans as $p): ?>
                                            <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?> - P<?php echo number_format($p['price'], 2); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="section-title">Payment Details</div>
                            <div class="bg-light p-3 rounded border">
                                <div class="mb-3">
                                    <label class="form-label">Payment Method</label>
                                    <select class="form-select" name="payment_method_id" required onchange="togglePaymentFields(this.value)">
                                        <option value="">Select Method...</option>
                                        <?php foreach ($methods as $m): ?>
                                            <option value="<?php echo $m['id']; ?>" data-type="<?php echo strtolower($m['name']) == 'cash' ? 'cash' : 'ewallet'; ?>">
                                                <?php echo htmlspecialchars($m['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div id="cash_fields" style="display:none;">
                                    <label class="form-label">Cash Amount Given</label>
                                    <div class="input-group">
                                        <span class="input-group-text">P</span>
                                        <input type="number" step="0.01" class="form-control" name="cash_paid">
                                    </div>
                                </div>

                                <div id="ewallet_fields" style="display:none;">
                                    <div class="mb-2">
                                        <label class="form-label">Reference Number</label>
                                        <input type="text" class="form-control" name="reference_number">
                                    </div>
                                    <label class="form-label">Proof of Payment</label>
                                    <input type="file" class="form-control" name="proof_image">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Emergency Contact (Full Width) -->
                    <div class="section-title mt-4">Emergency Contact</div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Contact Person</label>
                            <input type="text" class="form-control" name="emergency_name">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Relationship</label>
                            <input type="text" class="form-control" name="emergency_relationship">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Contact Number</label>
                            <input type="text" class="form-control" name="emergency_contact">
                        </div>
                    </div>

                    <!-- BUTTON GROUP -->
                    <div class="d-flex justify-content-end gap-2 mt-5">
                        <a href="home.php" class="btn btn-outline-secondary px-4 py-2">Cancel</a>
                        <button type="submit" class="btn btn-maroon px-4 py-2">Process Enrollment</button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <!-- RECEIPT MODAL -->
    <?php if ($successMessage): ?>
    <div class="modal fade" id="receiptModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Enrollment Successful</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="printableReceipt" class="receipt-container">
                        <div class="text-center mb-3">
                            <strong>GYMBURA FITNESS</strong><br>
                            <small>Official Receipt</small>
                        </div>
                        <hr style="border-style: dashed;">
                        <div class="d-flex justify-content-between"><span>Date:</span> <span><?php echo date('Y-m-d H:i'); ?></span></div>
                        <div class="d-flex justify-content-between"><span>Trans ID:</span> <span><?php echo $transactionId; ?></span></div>
                        <div class="d-flex justify-content-between"><span>Member:</span> <span><?php echo $first_name . ' ' . $last_name; ?></span></div>
                        <hr style="border-style: dashed;">
                        <div class="fw-bold"><?php echo $planDetails['name']; ?></div>
                        <div class="d-flex justify-content-between small text-muted"><span>Price (excl. tax):</span> <span>P<?php echo number_format($amountBeforeTax, 2); ?></span></div>
                        <div class="d-flex justify-content-between small text-muted"><span>Tax (<?php echo $taxPercent; ?>%):</span> <span>P<?php echo number_format($taxAmount, 2); ?></span></div>
                        <div class="d-flex justify-content-between fw-bold fs-5 mt-2"><span>TOTAL:</span> <span>P<?php echo number_format($price, 2); ?></span></div>
                        <hr style="border-style: dashed;">
                        <div class="d-flex justify-content-between"><span>Paid via:</span> <span><?php echo $methodName; ?></span></div>
                        <?php if (strtolower($methodName) == 'cash'): ?>
                            <div class="d-flex justify-content-between"><span>Cash:</span> <span>P<?php echo number_format($cashPaid, 2); ?></span></div>
                            <div class="d-flex justify-content-between"><span>Change:</span> <span>P<?php echo number_format($changeGiven, 2); ?></span></div>
                        <?php elseif ($referenceNumber): ?>
                            <div class="small text-center mt-1">Ref: <?php echo $referenceNumber; ?></div>
                        <?php endif; ?>
                        
                        <div class="mt-4 pt-3 border-top">
                            <strong>MEMBER CREDENTIALS</strong><br>
                            ID: <?php echo $newId; ?><br>

                                <div class="text-center my-2">
                                    <svg id="barcode"></svg>
                                    
                                </div>

                            User: <?php echo $email; ?><br>
                            Pass: <?php echo $defaultPass; ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" onclick="printReceipt()"><i class="bi bi-printer"></i> Print</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- FOOTER -->
    <footer>
        <div class="container">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> Gymbura Staff Panel. All rights reserved.</p>
        </div>
    </footer>
  


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
   <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle Payment Fields based on method selection
        function togglePaymentFields(value) {
            if (!value) return;
            var selectedOption = document.querySelector('select[name="payment_method_id"] option[value="' + value + '"]');
            var type = selectedOption ? selectedOption.getAttribute('data-type') : '';
            document.getElementById('cash_fields').style.display = type === 'cash' ? 'block' : 'none';
            document.getElementById('ewallet_fields').style.display = type === 'ewallet' ? 'block' : 'none';
        }

        // Initialize Modal and Barcode on Success
        <?php if ($successMessage): ?>
            var myModal = new bootstrap.Modal(document.getElementById('receiptModal'));
            myModal.show();

            // Generate the barcode using the Member ID
            JsBarcode("#barcode", "<?php echo $newId; ?>", {
                format: "CODE128",
                lineColor: "#000",
                width: 2,
                height: 50,
                displayValue: true // Changed to true so the ID is readable under the bars
            });
        <?php endif; ?>

        // Print Function: Refined to ensure SVG Barcode prints
        function printReceipt() {
            var content = document.getElementById('printableReceipt').innerHTML;
            var win = window.open('', '', 'height=600,width=450');
            
            win.document.write('<html><head><title>Print Receipt</title>');
            // Basic styles for the print window
            win.document.write('<style>body { font-family: "Courier New", monospace; padding: 20px; font-size: 12px; } .text-center { text-align: center; } .d-flex { display: flex; justify-content: space-between; } .fw-bold { font-weight: bold; } hr { border: 0; border-top: 1px dashed #000; margin: 10px 0; } svg { width: 100%; height: auto; }</style>');
            win.document.write('</head><body>');
            win.document.write(content);
            win.document.write('</body></html>');
            
            win.document.close();
            
            // Wait for content to load then print
            setTimeout(function() {
                win.focus();
                win.print();
                win.close();
            }, 500);
        }
    </script>
</body>
</html>