<?php
// Start the session to potentially get the cashier's name, though the history table already has it.
session_start();

// Database connection details (Same as admin1.php)
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "alamag_drug_store"; // <-- Your Database

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// 1. Get the Sale ID from the URL
$sale_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

// Check if a valid sale ID was provided
if (!$sale_id) {
    die("Invalid or missing Sale ID.");
}

// 2. Fetch the Sale Header Details
$stmt_header = $conn->prepare("
    SELECT s.*, u.username 
    FROM sales s
    LEFT JOIN manage_user u ON s.user_id = u.id
    WHERE s.id = ?
");
$stmt_header->bind_param("i", $sale_id);
$stmt_header->execute();
$sale_result = $stmt_header->get_result();
$sale_data = $sale_result->fetch_assoc();
$stmt_header->close();

if (!$sale_data) {
    die("Sale transaction not found.");
}

// 3. Fetch the Sale Items Details
$stmt_items = $conn->prepare("
    SELECT si.*, mi.name 
    FROM sales_items si
    JOIN manage_item mi ON si.product_id = mi.id
    WHERE si.sale_id = ?
");
$stmt_items->bind_param("i", $sale_id);
$stmt_items->execute();
$items_result = $stmt_items->get_result();
$transaction_items = [];
while ($row = $items_result->fetch_assoc()) {
    $transaction_items[] = $row;
}
$stmt_items->close();

$conn->close();

// --- Display/Print Section ---
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt #<?= $sale_data['id'] ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto+Mono:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Roboto Mono', monospace;
            background-color: #f4f4f4;
            display: flex;
            justify-content: center;
            padding: 20px;
        }
        .receipt {
            width: 300px; /* Standard thermal printer width */
            background: white;
            padding: 20px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            color: #333;
            font-size: 12px;
            line-height: 1.4;
        }
        .receipt-header, .receipt-footer {
            text-align: center;
            margin-bottom: 10px;
        }
        .receipt-header h1 {
            font-size: 18px;
            margin: 5px 0;
        }
        .receipt-body table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        .receipt-body th, .receipt-body td {
            padding: 5px 0;
            text-align: left;
            border-bottom: 1px dotted #ccc;
        }
        .receipt-body th:nth-child(2), .receipt-body td:nth-child(2) { text-align: right; }
        .receipt-body th:nth-child(3), .receipt-body td:nth-child(3) { text-align: right; }
        .receipt-body td:first-child { width: 60%; } /* Item Name */
        
        .totals-table {
            width: 100%;
            margin-top: 10px;
            border-top: 2px solid #333;
        }
        .totals-table td {
            padding: 5px 0;
            border-bottom: none;
            font-weight: bold;
        }
        .totals-table td:nth-child(2) {
            text-align: right;
            font-size: 14px;
        }
        .btn-print {
            display: block;
            width: 100%;
            padding: 10px;
            margin-top: 20px;
            background: #0077b6;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }
        .btn-print:hover {
            background: #005a8f;
        }
        
        /* Print styles */
        @media print {
            body {
                background: none;
            }
            .receipt {
                box-shadow: none;
                margin: 0;
                padding: 0;
            }
            .btn-print {
                display: none;
            }
        }
    </style>
</head>
<body>

    <div class="receipt">
        <div class="receipt-header">
            <h1>ALAMAG DRUG STORE</h1>
            <p>Alamag Drug Store Calaca Public Market
			, Calaca, Batangas</p>
            <p>Tel: (046) 123-4567</p>
            <hr style="border: 1px dashed #333;">
        </div>

        <div class="receipt-info">
            <p><strong>Invoice Ref:</strong> INV-<?= $sale_data['id'] ?></p>
            <p><strong>Date:</strong> <?= date("M d, Y h:i A", strtotime($sale_data['sale_date'])) ?></p>
            <p><strong>Cashier:</strong> <?= htmlspecialchars($sale_data['username'] ?? 'N/A') ?></p>
            <p><strong>Customer:</strong> <?= htmlspecialchars($sale_data['customer_name']) ?></p>
            <hr style="border: 1px dashed #333;">
        </div>

        <div class="receipt-body">
            <table>
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Qty</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transaction_items as $item): 
                        $subtotal = $item['quantity'] * $item['price_at_sale'];
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($item['name']) ?></td>
                        <td><?= $item['quantity'] ?> @ <?= number_format($item['price_at_sale'], 2) ?></td>
                        <td><?= number_format($subtotal, 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <table class="totals-table">
                <tr>
                    <td>SUBTOTAL:</td>
                    <td>₱<?= number_format($sale_data['subtotal'], 2) ?></td>
                </tr>
                <tr>
                    <td>TAX (0.00%):</td>
                    <td>₱<?= number_format($sale_data['tax_amount'], 2) ?></td>
                </tr>
                <tr>
                    <td>TOTAL DUE:</td>
                    <td>₱<?= number_format($sale_data['total_amount'], 2) ?></td>
                </tr>
                <tr><td colspan="2"><hr style="border: 1px solid #333; margin: 5px 0;"></td></tr>
                <tr>
                    <td>CASH TENDERED:</td>
                    <td>₱<?= number_format($sale_data['tendered_amount'], 2) ?></td>
                </tr>
                <tr>
                    <td>CHANGE DUE:</td>
                    <td>₱<?= number_format($sale_data['change_amount'], 2) ?></td>
                </tr>
            </table>
        </div>

        <div class="receipt-footer">
            <hr style="border: 1px dashed #333;">
            <p>*** THANK YOU FOR YOUR PURCHASE ***</p>
            <p>System by Alamag POS</p>
        </div>
        
        <button class="btn-print" onclick="window.print()">🖨️ Print Receipt</button>
    </div>

</body>
</html>