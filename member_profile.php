<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();
$memberId = (int)$_GET['id'] ?? 0;

if ($memberId <= 0) {
    header("Location: members.php");
    exit;
}

// 1. Fetch Member Data (includes administrative status)
$memberStmt = $db->prepare("SELECT * FROM users WHERE id = :id AND role = 'member'");
$memberStmt->execute(['id' => $memberId]);
$member = $memberStmt->fetch(PDO::FETCH_ASSOC);
if (!$member) {
    die("Member not found.");
}

// 2. Fetch Latest Subscription
$subStmt = $db->prepare("SELECT s.*, p.name as plan_name FROM subscriptions s LEFT JOIN plans p ON s.plan_id = p.id WHERE s.member_id = :id ORDER BY s.start_date DESC LIMIT 1");
$subStmt->execute(['id' => $memberId]);
$subscription = $subStmt->fetch(PDO::FETCH_ASSOC);

// 3. Calculate Days Left precisely
$today = new DateTime('today');
$expiryDate = $subscription ? new DateTime($subscription['end_date']) : null;
$daysLeft = 0;
if ($expiryDate) {
    $diff = $today->diff($expiryDate);
    $daysLeft = (int)$diff->format("%r%a"); // %r keeps the negative sign if past
}

// 4. Determine Status based on Account AND Subscription
$accountStatus = strtolower($member['status'] ?? 'active'); // status from users table
$subStatus = $subscription ? strtolower($subscription['status']) : ''; // status from subscriptions table

if ($accountStatus !== 'active') {
    // Administrative override (Suspended, Terminated, Resigned, etc.)
    $status = ucfirst($accountStatus);
} elseif ($subscription && $subStatus === 'active' && $daysLeft >= 0) {
    // Active only if account is active AND subscription is active AND time remains
    $status = 'Active';
} else {
    $status = 'Expired';
}

$currentPlanName = $subscription['plan_name'] ?? 'None';

// Attendance for calendar
$month = date('m');
$year = date('Y');
$attendStmt = $db->prepare("SELECT DATE(check_in) as date FROM attendance WHERE user_id = :id AND MONTH(check_in) = :month AND YEAR(check_in) = :year");
$attendStmt->execute(['id' => $memberId, 'month' => $month, 'year' => $year]);
$attendedDates = array_column($attendStmt->fetchAll(PDO::FETCH_ASSOC), 'date');

$totalStmt = $db->prepare("SELECT COUNT(DISTINCT DATE(check_in)) FROM attendance WHERE user_id = :id");
$totalStmt->execute(['id' => $memberId]);
$totalDays = $totalStmt->fetchColumn();

// Renewal logic vars (Fetch plans, methods, etc.)
$plansStmt = $db->query("SELECT id, name, price, validity_period, validity_value FROM plans WHERE is_walkin = 0 ORDER BY name");
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);
$methodStmt = $db->query("SELECT id, name FROM payment_methods ORDER BY name");
$methods = $methodStmt->fetchAll(PDO::FETCH_ASSOC);
$taxStmt = $db->query("SELECT percentage FROM taxes LIMIT 1");
$taxPercent = $taxStmt->fetchColumn() ?? 0;

$renewSuccess = ''; $renewError = ''; $renewTransactionId = '';if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['renew'])) {
    $planId = (int)$_POST['plan_id'];
    $paymentMethodId = (int)$_POST['payment_method_id'];

    if ($planId <= 0 || $paymentMethodId <= 0) {
        $renewError = "Please select a plan and payment method.";
    } else {
        $planStmt = $db->prepare("SELECT name, price, validity_period, validity_value FROM plans WHERE id = :id");
        $planStmt->execute(['id' => $planId]);
        $renewPlanDetails = $planStmt->fetch(PDO::FETCH_ASSOC);
        
        $methodStmt = $db->prepare("SELECT name FROM payment_methods WHERE id = :id");
        $methodStmt->execute(['id' => $paymentMethodId]);
        $renewMethodName = $methodStmt->fetchColumn();

        if ($renewPlanDetails && $renewMethodName) {
            $renewPrice = (float)$renewPlanDetails['price'];
            $taxRate = $taxPercent / 100;
            $renewAmountBeforeTax = $renewPrice / (1 + $taxRate);
            $renewTaxAmount = $renewPrice - $renewAmountBeforeTax;

            $renewCashPaid = isset($_POST['cash_paid']) ? (float)$_POST['cash_paid'] : null;
            $renewChangeGiven = $renewCashPaid ? $renewCashPaid - $renewPrice : null;
            $isCash = strtolower($renewMethodName) == 'cash';

            if ($isCash && ($renewCashPaid === null || $renewCashPaid < $renewPrice)) {
                $renewError = "Insufficient cash amount.";
            } else {
                $renewReferenceNumber = isset($_POST['reference_number']) ? trim($_POST['reference_number']) : null;
                $proofPath = null;
                if (isset($_FILES['proof_image']) && $_FILES['proof_image']['error'] == 0) {
                    $proofPath = uploadFile($_FILES['proof_image'], '../uploads/proofs/');
                }

                if (!$isCash && (empty($renewReferenceNumber) || !$proofPath)) {
                    $renewError = "Reference number and proof required for e-wallet.";
                } else {
                    // 1. Calculate New Expiry
                    $startDate = new DateTime();
                    $intervalSpec = 'P' . $renewPlanDetails['validity_value'] . strtoupper(substr($renewPlanDetails['validity_period'], 0, 1));
                    $interval = new DateInterval($intervalSpec);
                    $endDate = clone $startDate;
                    $endDate->add($interval);

                    // 2. Update/Insert Subscription
                    if ($subscription) {
                        $updateSub = $db->prepare("UPDATE subscriptions SET plan_id = :plan_id, start_date = :start, end_date = :end, status = 'active' WHERE member_id = :member_id");
                        $updateSub->execute(['plan_id' => $planId, 'start' => $startDate->format('Y-m-d'), 'end' => $endDate->format('Y-m-d'), 'member_id' => $memberId]);
                    } else {
                        $insertSub = $db->prepare("INSERT INTO subscriptions (member_id, plan_id, start_date, end_date, status) VALUES (:member_id, :plan_id, :start, :end, 'active')");
                        $insertSub->execute(['member_id' => $memberId, 'plan_id' => $planId, 'start' => $startDate->format('Y-m-d'), 'end' => $endDate->format('Y-m-d')]);
                    }

                    // 3. Insert Transaction Record
                    $renewTransactionId = 'TX' . time() . rand(1000, 9999);
                    $transStmt = $db->prepare("
                        INSERT INTO transactions (transaction_id, staff_id, customer_id, plan_id, amount_before_tax, tax_amount, total_amount,
                        payment_method, cash_paid, change_given, reference_number, proof_image)
                        VALUES (:trans_id, :staff_id, :customer_id, :plan_id, :before_tax, :tax, :total, :method, :cash_paid, :change, :ref, :proof)
                    ");
                    
                    if ($transStmt->execute([
                        'trans_id' => $renewTransactionId,
                        'staff_id' => $_SESSION['user_id'],
                        'customer_id' => $memberId,
                        'plan_id' => $planId,
                        'before_tax' => $renewAmountBeforeTax,
                        'tax' => $renewTaxAmount,
                        'total' => $renewPrice,
                        'method' => $renewMethodName,
                        'cash_paid' => $renewCashPaid,
                        'change' => $renewChangeGiven,
                        'ref' => $renewReferenceNumber,
                        'proof' => $proofPath
                    ])) {

                        // 4. TRANSACTION SUCCESSFUL - TRIGGER EMAIL NOW
                        $firstName = htmlspecialchars($member['first_name']);
                        $planName = htmlspecialchars($renewPlanDetails['name']);
                        $formattedTotal = number_format($renewPrice, 2);
                        $formattedExpiry = $endDate->format('F j, Y');

                        $subject = "🔥 Membership Renewed: Let's Get To Work, $firstName!";
                        $message = "
                        <div style='background-color: #F9F9F7; padding: 40px 10px; font-family: sans-serif;'>
                            <div style='max-width: 600px; margin: 0 auto; background-color: #FFFFFF; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.1); border: 1px solid #EAEAEA;'>
                                <div style='background-color: #6A3336; padding: 30px; text-align: center;'>
                                    <h1 style='color: #FFFFFF; margin: 0; font-size: 26px; letter-spacing: 2px; text-transform: uppercase; font-weight: 800;'>GYMBURA</h1>
                                    <p style='color: #EAEAEA; margin: 5px 0 0 0; font-size: 12px; letter-spacing: 1px;'>STRENGTH • COMMUNITY • EXCELLENCE</p>
                                </div>
                                <div style='padding: 40px 30px;'>
                                    <h2 style='color: #2C2C2C; margin-top: 0;'>YOU'RE ALL SET, $firstName!</h2>
                                    <p style='color: #666; line-height: 1.6;'>Thank you for choosing to continue your fitness journey with us. Your membership renewal was successful.</p>
                                    <div style='background-color: #FBF6F6; border: 1px solid #EAEAEA; border-radius: 8px; padding: 20px; margin: 25px 0;'>
                                        <table style='width: 100%; border-collapse: collapse; font-size: 15px; color: #444;'>
                                            <tr><td><strong>Current Plan:</strong></td><td style='text-align: right;'>$planName</td></tr>
                                            <tr><td><strong>Amount Paid:</strong></td><td style='text-align: right;'>₱$formattedTotal</td></tr>
                                            <tr><td><strong>New Expiry:</strong></td><td style='text-align: right; color: #6A3336; font-weight: bold;'>$formattedExpiry</td></tr>
                                        </table>
                                    </div>
                                    <p style='color: #444; font-weight: bold; text-align: center; font-style: italic; margin-top: 30px;'>\"Consistency is the key to all progress. See you on the floor!\"</p>
                                    <div style='text-align: center; margin-top: 35px;'>
                                        <a href='http://localhost/gymbura/login.php' style='background-color: #6A3336; color: #FFFFFF; padding: 15px 35px; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 16px; display: inline-block;'>ACCESS MEMBER PORTAL</a>
                                    </div>
                                </div>
                            </div>
                        </div>";

                        // Call sendEmail only if transaction was inserted
                        sendEmail($member['email'], $subject, $message);

                        $renewSuccess = "Renewal successful! New expiry: " . $endDate->format('M d, Y');
                        $status = 'Active';
                        $daysLeft = $renewPlanDetails['validity_value']; 
                    }
                }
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
    <title>Member Profile | Gymbura Staff</title>
    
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
            text-align: center;
            padding-bottom: 20px;
        }
        .profile-header {
            background: linear-gradient(135deg, var(--brand-maroon), #8a4549);
            height: 100px;
            margin-bottom: 50px;
            position: relative;
        }
        .profile-img {
            width: 100px; height: 100px;
            border-radius: 50%;
            border: 4px solid white;
            object-fit: cover;
            position: absolute;
            bottom: -50px;
            left: 50%;
            transform: translateX(-50%);
            background-color: #eee;
        }

        /* --- CARDS & FORMS --- */
        .content-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            padding: 20px;
            margin-bottom: 20px;
        }
        .card-title-custom {
            font-weight: 700;
            color: var(--brand-dark);
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-maroon {
            background-color: var(--brand-maroon);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            transition: background 0.2s;
        }
        .btn-maroon:hover { background-color: #55292b; color: white; }

        /* --- CALENDAR --- */
        .table-calendar {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }
        .table-calendar th { text-align: center; font-size: 0.8rem; color: var(--text-muted); }
        .table-calendar td {
            height: 45px; text-align: center; vertical-align: middle;
            border: 1px solid #f0f0f0; font-size: 0.9rem;
        }
        .active-day { background-color: #d1e7dd; color: #0f5132; font-weight: 700; }

        /* Badges */
        .badge-active { background-color: #d1e7dd; color: #0f5132; border: 1px solid #badbcc; }
        .badge-expired { background-color: #f8d7da; color: #842029; border: 1px solid #f5c2c7; }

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
        
        <div class="mb-4">
            <a href="members.php" class="text-decoration-none text-muted small"><i class="bi bi-arrow-left me-1"></i> Back to Members List</a>
        </div>

        <div class="row g-4">
            
            <!-- LEFT COLUMN: Profile Info -->
            <div class="col-lg-4">
                <div class="profile-card">
                    <div class="profile-header">
                        <?php if ($member['photo']): ?>
                            <img src="<?php echo $member['photo']; ?>" class="profile-img" alt="Profile">
                        <?php else: ?>
                            <div class="profile-img d-flex align-items-center justify-content-center display-4 bg-light text-secondary">
                                <i class="bi bi-person"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="px-4">
                        <h4 class="fw-bold mb-1 text-dark"><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></h4>
                        <p class="text-muted small mb-3"><?php echo htmlspecialchars($member['email']); ?></p>
                        
                      <?php 
    if ($status === 'Active') {
        $badgeClass = 'badge-active';
    } elseif ($status === 'Expired') {
        $badgeClass = 'badge-expired';
    } else {
        // This handles Suspended, Resigned, Terminated, etc.
        $badgeClass = 'bg-warning text-dark border'; 
    }
?>
                        <div class="d-flex justify-content-center gap-2 mb-4">
                            <span class="badge rounded-pill <?php echo $badgeClass; ?> px-3 py-2 fw-normal">
                                <?php echo $status; ?>
                            </span>
                            <span class="badge bg-light text-dark border px-3 py-2 fw-normal">
                                ID: #<?php echo $member['id']; ?>
                            </span>
                        </div>

                        <div class="d-grid gap-2 mb-4">
                            <button onclick="downloadId()" class="btn btn-outline-dark btn-sm"><i class="bi bi-card-image me-2"></i> Download ID</button>
                        </div>

                        <hr class="border-light">

                        <div class="text-start small">
                            <div class="mb-2"><strong>Phone:</strong> <?php echo htmlspecialchars($member['phone']); ?></div>
                            <div class="mb-2"><strong>Details:</strong> <?php echo $member['age']; ?> yrs / <?php echo ucfirst($member['gender']); ?> / <?php echo $member['height']; ?>cm / <?php echo $member['weight']; ?>kg</div>
                            <div class="mb-3"><strong>Address:</strong> <?php echo htmlspecialchars($member['address']); ?></div>
                            
                            <div class="bg-light p-3 rounded border">
                                <div class="fw-bold text-muted mb-1 text-uppercase" style="font-size:0.75rem">Emergency Contact</div>
                                <div><?php echo htmlspecialchars($member['emergency_name']); ?> (<?php echo htmlspecialchars($member['emergency_relationship']); ?>)</div>
                                <div><?php echo htmlspecialchars($member['emergency_contact']); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT COLUMN: Stats, Attendance & Renewal -->
            <div class="col-lg-8">
                
                <!-- Plan Status -->
                <div class="content-card">
                    <h6 class="card-title-custom"><i class="bi bi-star-fill text-warning"></i> Membership Plan</h6>
                    <div class="row">
                        <div class="col-6">
                            <small class="text-muted d-block">Current Plan</small>
                            <span class="fw-bold fs-5 text-dark"><?php echo htmlspecialchars($currentPlanName); ?></span>
                        </div>
                        <div class="col-6">
                            <small class="text-muted d-block">Days Remaining</small>
                            <span class="fw-bold fs-5 <?php echo ($daysLeft > 0) ? 'text-success' : 'text-danger'; ?>">
                                <?php echo $daysLeft > 0 ? $daysLeft . " Days" : "Expired"; ?>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Renewal Form (Only if Expired) -->
                <?php if ($status == 'Expired' || $daysLeft <= 3): ?>
                <div class="content-card border-danger">
                    <h6 class="card-title-custom text-danger"><i class="bi bi-arrow-repeat"></i> Renew Subscription</h6>
                    
                    <?php if ($renewError): ?>
                        <div class="alert alert-danger py-2 small"><?php echo $renewError; ?></div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Select Plan</label>
                                <select class="form-select form-select-sm" name="plan_id" required>
                                    <option value="">Choose...</option>
                                    <?php foreach ($plans as $p): ?>
                                        <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?> (P<?php echo $p['price']; ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Payment Method</label>
                                <select class="form-select form-select-sm" name="payment_method_id" required onchange="togglePaymentFields(this.value)">
                                    <option value="">Choose...</option>
                                    <?php foreach ($methods as $m): ?>
                                        <option value="<?php echo $m['id']; ?>" data-type="<?php echo strtolower($m['name']) == 'cash' ? 'cash' : 'ewallet'; ?>">
                                            <?php echo htmlspecialchars($m['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div id="cash_fields" class="mt-3 p-2 bg-light rounded" style="display:none;">
                            <label class="form-label small">Cash Amount</label>
                            <input type="number" step="0.01" class="form-control form-control-sm" name="cash_paid">
                        </div>

                        <div id="ewallet_fields" class="mt-3 p-2 bg-light rounded" style="display:none;">
                            <label class="form-label small">Reference No.</label>
                            <input type="text" class="form-control form-control-sm mb-2" name="reference_number">
                            <label class="form-label small">Proof Image</label>
                            <input type="file" class="form-control form-control-sm" name="proof_image">
                        </div>

                        <button type="submit" name="renew" class="btn btn-maroon w-100 mt-3">Confirm Renewal</button>
                    </form>
                </div>
                <?php endif; ?>

                <!-- Attendance Calendar -->
                <div class="content-card">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="card-title-custom mb-0"><i class="bi bi-calendar3"></i> Attendance (<?php echo date('F'); ?>)</h6>
                        <span class="badge bg-light text-dark border">Total Visits: <?php echo $totalDays; ?></span>
                    </div>
                    <table class="table-calendar">
                        <thead>
                            <tr><th>Sun</th><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th></tr>
                        </thead>
                        <tbody>
                            <tr>
                                <?php
                                $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                                $firstDay = (int)date('w', strtotime("$year-$month-01"));
                                for ($i = 0; $i < $firstDay; $i++) echo '<td></td>';
                                for ($day = 1; $day <= $daysInMonth; $day++) {
                                    $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
                                    $class = in_array($dateStr, $attendedDates) ? 'active-day' : '';
                                    echo "<td class='$class'>$day</td>";
                                    if (($day + $firstDay) % 7 == 0) echo '</tr><tr>';
                                }
                                $remaining = 7 - (($daysInMonth + $firstDay) % 7);
                                if ($remaining < 7) for ($i = 0; $i < $remaining; $i++) echo '<td></td>';
                                ?>
                            </tr>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>
    </div>

    <!-- RECEIPT MODAL -->
    <?php if ($renewSuccess): ?>
    <div class="modal fade" id="receiptModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Renewal Successful</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="printableReceipt" style="font-family: 'Courier New', monospace; padding: 10px; border: 1px dashed #ccc;">
                        <div class="text-center"><strong>GYMBURA RECEIPT</strong></div>
                        <hr>
                        <div>Date: <?php echo date('Y-m-d H:i'); ?></div>
                        <div>Trans ID: <?php echo $renewTransactionId; ?></div>
                        <div>Member: <?php echo $member['first_name'] . ' ' . $member['last_name']; ?></div>
                        <br>
                        <div><strong><?php echo $renewPlanDetails['name']; ?></strong></div>
                        <div>Price: P<?php echo number_format($renewPrice, 2); ?></div>
                        <hr>
                        <div>Total Paid: P<?php echo number_format($renewPrice, 2); ?></div>
                        <div>Via: <?php echo $renewMethodName; ?></div>
                        <div class="text-center mt-3">Membership Active Until: <?php echo $endDate->format('Y-m-d'); ?></div>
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
    <script>
        // JS for ID Download
        function downloadId() {
            var canvas = document.createElement("canvas");
            var ctx = canvas.getContext("2d");
            canvas.width = 400;
            canvas.height = 250;
            
            // Draw Background
            ctx.fillStyle = "#fff";
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.strokeStyle = "#6A3336";
            ctx.lineWidth = 10;
            ctx.strokeRect(0, 0, canvas.width, canvas.height);

            // Text
            ctx.fillStyle = "#6A3336";
            ctx.font = "bold 24px Arial";
            ctx.fillText("GYMBURA MEMBER", 90, 40);
            
            ctx.fillStyle = "#000";
            ctx.font = "20px Arial";
            ctx.fillText("Name: <?php echo $member['first_name'] . ' ' . $member['last_name']; ?>", 20, 90);
            ctx.fillText("ID: <?php echo $memberId; ?>", 20, 130);
            ctx.fillText("Valid Until: <?php echo $subscription ? $subscription['end_date'] : 'N/A'; ?>", 20, 170);

            var link = document.createElement('a');
            link.download = 'Gymbura_ID_<?php echo $memberId; ?>.png';
            link.href = canvas.toDataURL();
            link.click();
        }

        // JS for Payment Toggle
        function togglePaymentFields(value) {
            if (!value) return;
            var selectedOption = document.querySelector('select[name="payment_method_id"] option[value="' + value + '"]');
            var type = selectedOption ? selectedOption.getAttribute('data-type') : '';
            document.getElementById('cash_fields').style.display = type === 'cash' ? 'block' : 'none';
            document.getElementById('ewallet_fields').style.display = type === 'ewallet' ? 'block' : 'none';
        }

        // Receipt Logic
        <?php if ($renewSuccess): ?>
            var myModal = new bootstrap.Modal(document.getElementById('receiptModal'));
            myModal.show();
        <?php endif; ?>

        function printReceipt() {
            var content = document.getElementById('printableReceipt').innerHTML;
            var win = window.open('', '', 'height=600,width=400');
            win.document.write('<html><head><title>Receipt</title></head><body>');
            win.document.write(content);
            win.document.write('</body></html>');
            win.document.close();
            win.print();
        }
    </script>
</body>
</html>