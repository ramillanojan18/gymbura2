<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

// Disable raw debug output for the UI, handle errors via the $error variable
ini_set('display_errors', 0); 
error_reporting(E_ALL);

$db = Database::getInstance()->getConnection();
$successMessage = '';
$error = '';

// Initialize receipt vars
$transactionId = '';
$temporaryId = '';
$planDetails = [];
$methodName = '';
$price = 0;
$amountBeforeTax = 0;
$taxAmount = 0;
$cashPaid = null;
$changeGiven = null;
$referenceNumber = '';

// Fetch walk-in plans
$plansStmt = $db->query("SELECT id, name, price FROM plans WHERE isActive = 1 AND is_walkin = 1 ORDER BY name");
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($plans)) {
    $error = "No walk-in plans available. Please contact admin.";
}

// Fetch payment methods
$methodStmt = $db->query("SELECT id, name FROM payment_methods WHERE isActive = 1 ORDER BY name");
$methods = $methodStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch tax percentage
$taxStmt = $db->query("SELECT percentage FROM taxes LIMIT 1");
$taxPercent = $taxStmt->fetchColumn() ?? 0;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $planId = (int)$_POST['plan_id'];
    $paymentMethodId = (int)$_POST['payment_method_id'];

    if ($planId <= 0) {
        $error = "Please select a plan.";
    } elseif ($paymentMethodId <= 0) {
        $error = "Please select a payment method.";
    }

    if (empty($error)) {
        // Fetch plan
        $planStmt = $db->prepare("SELECT name, price FROM plans WHERE id = :id AND is_walkin = 1");
        $planStmt->execute(['id' => $planId]);
        $planDetails = $planStmt->fetch(PDO::FETCH_ASSOC);
        
        // Fetch method
        $methodStmt = $db->prepare("SELECT name FROM payment_methods WHERE id = :id");
        $methodStmt->execute(['id' => $paymentMethodId]);
        $methodName = $methodStmt->fetchColumn();

        if (!$planDetails || !$methodName) {
            $error = "Invalid plan or payment method.";
        } else {
            $price = (float)$planDetails['price'];

            // Tax
            $taxRate = $taxPercent / 100;
            $amountBeforeTax = $price / (1 + $taxRate);
            $taxAmount = $price - $amountBeforeTax;

            // Payment details
            $cashPaid = isset($_POST['cash_paid']) ? (float)$_POST['cash_paid'] : null;
            $changeGiven = $cashPaid ? $cashPaid - $price : null;
            $isCash = strtolower($methodName) == 'cash';

            if ($isCash && ($cashPaid === null || $cashPaid < $price)) {
                $error = "Insufficient cash. Total is P" . number_format($price, 2);
            }

            $referenceNumber = isset($_POST['reference_number']) ? trim($_POST['reference_number']) : null;
            $proofPath = null;
            
            if (!$isCash) {
                if (empty($referenceNumber)) {
                    $error = "Reference number required for e-wallet.";
                } elseif (isset($_FILES['proof_image']) && $_FILES['proof_image']['error'] == 0) {
                    $proofPath = uploadFile($_FILES['proof_image'], '../uploads/proofs/');
                } else {
                    $error = "Proof of payment image required.";
                }
            }

            if (empty($error)) {
                // Generate IDs
                $temporaryId = 'TEMP' . time() . rand(100, 999);
                $transactionId = 'TX' . time() . rand(1000, 9999);

                // Insert transaction
                $transStmt = $db->prepare("
                    INSERT INTO transactions (transaction_id, staff_id, is_walkin, temporary_id, plan_id, amount_before_tax, tax_amount, total_amount,
                    payment_method, cash_paid, change_given, reference_number, proof_image)
                    VALUES (:trans_id, :staff_id, 1, :temp_id, :plan_id, :before_tax, :tax, :total, :method, :cash_paid, :change, :ref, :proof)
                ");
                $transParams = [
                    'trans_id' => $transactionId,
                    'staff_id' => $_SESSION['user_id'],
                    'temp_id' => $temporaryId,
                    'plan_id' => $planId,
                    'before_tax' => $amountBeforeTax,
                    'tax' => $taxAmount,
                    'total' => $price,
                    'method' => $methodName,
                    'cash_paid' => $cashPaid,
                    'change' => $changeGiven,
                    'ref' => $referenceNumber,
                    'proof' => $proofPath
                ];
                
                if ($transStmt->execute($transParams)) {
                    // Log daily
                    $logStmt = $db->prepare("INSERT INTO daily_logs (name, temporary_id, log_time) VALUES ('Walk-in', :temp_id, NOW())");
                    $logStmt->execute(['temp_id' => $temporaryId]);

                    $successMessage = "Walk-in processed successfully!";
                } else {
                    $error = "Database error. Failed to process transaction.";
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
    <title>Walk-in Customer | Gymbura</title>
    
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
            max-width: 600px;
            margin: 0 auto;
        }
        
        .card-header-custom {
            padding: 20px 30px;
            background-color: #fcfcfc;
            border-bottom: 1px solid var(--border-subtle);
            font-weight: 700;
            color: var(--brand-dark);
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
            width: 100%;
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
                    <li class="nav-item"><a class="nav-link active" href="walkin.php">Walk-in</a></li>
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
                <h2 class="fw-bold mb-1" style="color: var(--brand-dark);">Walk-in Transaction</h2>
                <p class="text-muted mb-0">Process non-member daily access.</p>
            </div>
            <a href="home.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger shadow-sm border-0 mb-4 max-width-600 mx-auto"><i class="bi bi-exclamation-circle me-2"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($successMessage): ?>
            <!-- Alert with Trigger for Receipt -->
            <div class="alert alert-success shadow-sm border-0 mb-4 max-width-600 mx-auto">
                <i class="bi bi-check-circle-fill me-2"></i> Walk-in processed successfully!
                <button type="button" class="btn btn-sm btn-success ms-3" data-bs-toggle="modal" data-bs-target="#receiptModal">View Receipt</button>
            </div>
        <?php endif; ?>

        <div class="form-card">
            <div class="card-header-custom">
                <i class="bi bi-person-walking me-2 text-muted"></i>Guest Entry Form
            </div>
            <div class="card-body p-4">
                <form method="POST" enctype="multipart/form-data">
                    
                    <div class="mb-3">
                        <label class="form-label">Select Walk-in Plan</label>
                        <select class="form-select" name="plan_id" required>
                            <option value="">Choose access pass...</option>
                            <?php foreach ($plans as $p): ?>
                                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?> (P<?php echo number_format($p['price'], 2); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Payment Method</label>
                        <select class="form-select" name="payment_method_id" required onchange="togglePaymentFields(this.value)">
                            <option value="">Select method...</option>
                            <?php foreach ($methods as $m): ?>
                                <option value="<?php echo $m['id']; ?>" data-type="<?php echo strtolower($m['name']) == 'cash' ? 'cash' : 'ewallet'; ?>">
                                    <?php echo htmlspecialchars($m['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Dynamic Fields -->
                    <div id="cash_fields" class="bg-light p-3 rounded mb-3 border" style="display:none;">
                        <label class="form-label text-muted small fw-bold">Cash Received</label>
                        <div class="input-group">
                            <span class="input-group-text">P</span>
                            <input type="number" step="0.01" class="form-control" name="cash_paid">
                        </div>
                    </div>

                    <div id="ewallet_fields" class="bg-light p-3 rounded mb-3 border" style="display:none;">
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">Reference Number</label>
                            <input type="text" class="form-control" name="reference_number" placeholder="Ref No.">
                        </div>
                        <label class="form-label text-muted small fw-bold">Proof of Payment</label>
                        <input type="file" class="form-control" name="proof_image">
                    </div>

                    <div class="d-grid mt-4">
                        <button type="submit" class="btn btn-maroon btn-lg">Process Payment</button>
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
                    <h5 class="modal-title">Transaction Complete</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="printableReceipt" class="receipt-container">
                        <div class="text-center mb-3">
                            <strong>GYMBURA FITNESS</strong><br>
                            <small>Walk-in Receipt</small>
                        </div>
                        <hr style="border-style: dashed;">
                        <div class="d-flex justify-content-between"><span>Date:</span> <span><?php echo date('Y-m-d H:i'); ?></span></div>
                        <div class="d-flex justify-content-between"><span>Trans ID:</span> <span><?php echo $transactionId; ?></span></div>
                        <div class="d-flex justify-content-between"><span>Temp ID:</span> <span><?php echo $temporaryId; ?></span></div>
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
                                <strong>ENTRY PASS</strong><br>
                                ID: <?php echo $temporaryId; ?><br>
    
                            <div class="text-center my-2">
                                <svg id="walkinBarcode"></svg>
                            </div>
                        </div>

                        <div class="text-center mt-2">
                            <small>Valid for one-time entry only.</small>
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
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle Fields
        function togglePaymentFields(value) {
            if (!value) return;
            var selectedOption = document.querySelector('select[name="payment_method_id"] option[value="' + value + '"]');
            var type = selectedOption ? selectedOption.getAttribute('data-type') : '';

            var cashDiv = document.getElementById('cash_fields');
            var walletDiv = document.getElementById('ewallet_fields');
            
            // Show/Hide
            cashDiv.style.display = type === 'cash' ? 'block' : 'none';
            walletDiv.style.display = type === 'ewallet' ? 'block' : 'none';

            // Set Required Attributes
            const cashInput = cashDiv.querySelector('input');
            const walletInputs = walletDiv.querySelectorAll('input');

            if (type === 'cash') {
                cashInput.required = true;
                walletInputs.forEach(input => input.required = false);
            } else if (type === 'ewallet') {
                cashInput.required = false;
                walletInputs.forEach(input => input.required = true);
            } else {
                cashInput.required = false;
                walletInputs.forEach(input => input.required = false);
            }
        }
// Auto-show Modal and Generate Barcode
    <?php if ($successMessage): ?>
        var myModal = new bootstrap.Modal(document.getElementById('receiptModal'));
        myModal.show();

        // Generate the barcode using the Temporary ID
        JsBarcode("#walkinBarcode", "<?php echo $temporaryId; ?>", {
            format: "CODE128",
            lineColor: "#000",
            width: 2,
            height: 50,
            displayValue: true // Shows the TEMP ID string below the bars
        });
    <?php endif; ?>

    // Updated Print Function to handle SVG Barcodes
    function printReceipt() {
        var content = document.getElementById('printableReceipt').innerHTML;
        var win = window.open('', '', 'height=600,width=450');
        
        win.document.write('<html><head><title>Print Walk-in Receipt</title>');
        win.document.write('<style>body { font-family: "Courier New", monospace; padding: 20px; font-size: 12px; } .text-center { text-align: center; } .d-flex { display: flex; justify-content: space-between; } .fw-bold { font-weight: bold; } hr { border: 0; border-top: 1px dashed #000; margin: 10px 0; } svg { width: 100%; height: auto; }</style>');
        win.document.write('</head><body>');
        win.document.write(content);
        win.document.write('</body></html>');
        
        win.document.close();
        
        // Timeout to allow SVG to render before print dialog opens
        setTimeout(function() {
            win.focus();
            win.print();
            win.close();
        }, 500);
    }
</script>
</body>
</html>