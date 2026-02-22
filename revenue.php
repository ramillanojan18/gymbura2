<?php
session_start();
require_once '../includes/functions.php';
checkRole('staff');

$db = Database::getInstance()->getConnection();
$staffId = $_SESSION['user_id'];

$daily = $db->prepare("SELECT SUM(total_amount) FROM transactions WHERE staff_id = :id AND DATE(transaction_date) = CURDATE()")->execute(['id' => $staffId]) ? $db->fetchColumn() : 0;
$weekly = $db->prepare("SELECT SUM(total_amount) FROM transactions WHERE staff_id = :id AND WEEK(transaction_date) = WEEK(CURDATE())")->execute(['id' => $staffId]) ? $db->fetchColumn() : 0;

// Staff's transaction history
$transStmt = $db->prepare("SELECT t.*, c.first_name as customer_first, c.last_name as customer_last, p.name as plan_name
                           FROM transactions t
                           LEFT JOIN users c ON t.customer_id = c.id
                           LEFT JOIN plans p ON t.plan_id = p.id
                           WHERE t.staff_id = :staff_id ORDER BY t.transaction_date DESC");
$transStmt->execute(['staff_id' => $staffId]);
$transactions = $transStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head><title>Staff Revenue</title></head>
<body>
    <h1>Staff Revenue & Transactions</h1>
    <a href="home.php">Back to Home</a>
    <h2>Revenue</h2>
    <div style="display:flex; justify-content:space-around;">
        <div style="border:1px solid #ccc; padding:10px;">Daily: P<?php echo number_format($daily, 2); ?></div>
        <div style="border:1px solid #ccc; padding:10px;">Weekly: P<?php echo number_format($weekly, 2); ?></div>
    </div>
    <h2>Transaction History</h2>
    <table border="1">
        <tr><th>Transaction ID</th><th>Date</th><th>Plan</th><th>Amount</th><th>Customer</th><th>Details</th></tr>
        <?php foreach ($transactions as $trans): ?>
            <tr onclick="toggleReceipt(<?php echo $trans['id']; ?>)">
                <td><?php echo $trans['transaction_id']; ?></td>
                <td><?php echo $trans['transaction_date']; ?></td>
                <td><?php echo $trans['plan_name']; ?></td>
                <td>P<?php echo number_format($trans['total_amount'], 2); ?></td>
                <td><?php echo $trans['is_walkin'] ? 'Walk-in' : $trans['customer_first'] . ' ' . $trans['customer_last']; ?></td>
                <td><button onclick="printReceipt(<?php echo $trans['id']; ?>)">Print</button></td>
            </tr>
            <tr id="receipt_row_<?php echo $trans['id']; ?>" style="display:none;">
                <td colspan="6">
                    <div id="receipt_<?php echo $trans['id']; ?>">
                        <!-- Receipt content similar to enrollment -->
                        Gymbura Official Receipt<br>
                        Transaction ID: <?php echo $trans['transaction_id']; ?><br>
                        Date: <?php echo $trans['transaction_date']; ?><br>
                        // Add other details as in enrollment receipt
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    <script>
    function toggleReceipt(id) {
        var row = document.getElementById('receipt_row_' + id);
        row.style.display = row.style.display === 'none' ? 'table-row' : 'none';
    }

    function printReceipt(id) {
        var receipt = document.getElementById('receipt_' + id).innerHTML;
        var win = window.open();
        win.document.write(receipt);
        win.print();
        win.close();
    }
    </script>
</body>
</html>
