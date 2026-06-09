<?php
session_start();

// Get logged-in username and role
$username = htmlspecialchars($_SESSION['username'] ?? "Unknown User");
$role = htmlspecialchars($_SESSION['role'] ?? "User");
$recorded_by = "$username ($role)";
$date = date("Y-m-d H:i:s");

// Database connection
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "alamag_drug_store";
$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle filter selection
$filter_type = $_GET['filter_type'] ?? 'daily';
$filter_value = $_GET['filter_value'] ?? date('Y-m-d');

// Months for dropdown
$months = [
    1=>'January',2=>'February',3=>'March',4=>'April',
    5=>'May',6=>'June',7=>'July',8=>'August',
    9=>'September',10=>'October',11=>'November',12=>'December'
];

// Build SQL based on filter
$sql = "SELECT * FROM sales_report WHERE 1=1 ";
$params = [];
$types = "";

switch($filter_type){
    case 'daily':
        $sql .= " AND DATE(sale_date) = ?";
        $params[] = $filter_value;
        $types .= "s";
        break;

    case 'weekly':
        $sql .= " AND WEEK(sale_date, 1) = ? AND YEAR(sale_date) = ?";
        $params[] = date("W", strtotime($filter_value));
        $params[] = date("Y", strtotime($filter_value));
        $types .= "ii";
        break;

    case 'monthly':
        $month_num = $_GET['month'] ?? date('m');
        $year_num = $_GET['year'] ?? date('Y');
        $sql .= " AND MONTH(sale_date) = ? AND YEAR(sale_date) = ?";
        $params[] = $month_num;
        $params[] = $year_num;
        $types .= "ii";
        $filter_value = "$month_num-$year_num"; // for display
        break;

    case 'quarterly':
        $quarter = $_GET['quarter'] ?? ceil(date('n') / 3);
        $year_num = $_GET['year'] ?? date('Y');
        $sql .= " AND QUARTER(sale_date) = ? AND YEAR(sale_date) = ?";
        $params[] = $quarter;
        $params[] = $year_num;
        $types .= "ii";
        $filter_value = "Q$quarter-$year_num";
        break;

    case 'yearly':
        $year_num = $_GET['year'] ?? date('Y');
        $sql .= " AND YEAR(sale_date) = ?";
        $params[] = $year_num;
        $types .= "i";
        $filter_value = $year_num;
        break;
}

// Prepare and execute
$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

// Fetch results grouped by invoice reference
$transactions = [];
while ($row = $result->fetch_assoc()) {
    $ref = $row['invoice_ref'] ?? $row['id'];
    if (!isset($transactions[$ref])) {
        $discount = (isset($row['discount_type']) && in_array($row['discount_type'], ['scd','pwd'])) ? 0.20 : 0;
        $transactions[$ref] = [
            'sale_date' => $row['sale_date'],
            'customer' => $row['customer_name'] ?? 'Walk-in',
            'discount' => $discount,
            'items' => [],
            'total' => 0
        ];
    }
    $transactions[$ref]['items'][] = [
        'name' => $row['item_name'],
        'price' => $row['price'],
        'qty' => $row['quantity'],
        'subtotal' => $row['total_sale']
    ];
    $transactions[$ref]['total'] += $row['total_sale'];
	$transactions[$ref]['discount'] += $row['discount_amount'] ?? 0;

}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Sales Report | Alamag Drug Store</title>
<style>
    body { font-family: Arial, sans-serif; background: #e0fbfc; padding: 20px; }
   h2 {
    color: #023e8a;
    margin-bottom: 10px;
}

/* FILTER CARD */
.filter-form {
    background: #ffffff;
    padding: 18px 20px;
    border-radius: 14px;
    box-shadow: 0 10px 25px rgba(0, 119, 182, 0.15);
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    max-width: 100%;
    margin-bottom: 30px;
}

/* Labels */
.filter-form label {
    font-weight: 600;
    color: #0077b6;
}

/* Inputs & Selects */
.filter-form select,
.filter-form input[type="date"] {
    padding: 8px 12px;
    border-radius: 10px;
    border: 1px solid #90e0ef;
    background: #f8fdff;
    outline: none;
    font-size: 14px;
    transition: 0.25s;
}

.filter-form select:focus,
.filter-form input[type="date"]:focus {
    border-color: #0077b6;
    box-shadow: 0 0 0 2px rgba(0,119,182,0.2);
}

/* View Button */
.filter-form button {
    padding: 8px 18px;
    border-radius: 10px;
    border: none;
    background: linear-gradient(135deg, #0077b6, #00b4d8);
    color: #fff;
    font-weight: 600;
    cursor: pointer;
    transition: 0.3s;
}

.filter-form button:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 15px rgba(0, 180, 216, 0.4);
}

/* TABLE */
table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 30px;
    background: #fff;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 8px 20px rgba(0,0,0,0.08);
}

th, td {
    padding: 12px;
    border-bottom: 1px solid #e0e0e0;
}

th {
    background: linear-gradient(135deg, #90e0ef, #ade8f4);
    color: #023e8a;
}

/* BACK BUTTON – FIXED BOTTOM RIGHT */
.back-btn {
    position: fixed;
    bottom: 25px;
    right: 25px;
    background: linear-gradient(135deg, #0077b6, #023e8a);
    color: #fff;
    padding: 12px 18px;
    border-radius: 50px;
    text-decoration: none;
    font-weight: 600;
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.25);
    transition: 0.3s;
    z-index: 999;
}

.back-btn:hover {
    transform: translateY(-3px) scale(1.05);
    box-shadow: 0 15px 30px rgba(0, 0, 0, 0.35);
}
</style>
</head>
<body>

<h2>Sales Report</h2>
<a href="admin1.php" class="back-btn">⬅ Back to Dashboard</a>

<form method="GET" class="filter-form">
    <label>Filter by:
        <select name="filter_type" onchange="this.form.submit()">
            <option value="daily" <?= $filter_type=='daily'?'selected':''; ?>>Daily</option>
            <option value="weekly" <?= $filter_type=='weekly'?'selected':''; ?>>Weekly</option>
            <option value="monthly" <?= $filter_type=='monthly'?'selected':''; ?>>Monthly</option>
            <option value="quarterly" <?= $filter_type=='quarterly'?'selected':''; ?>>Quarterly</option>
            <option value="yearly" <?= $filter_type=='yearly'?'selected':''; ?>>Yearly</option>
        </select>
    </label>

    <?php if($filter_type=='daily' || $filter_type=='weekly'): ?>
        <input type="date" name="filter_value" value="<?= date('Y-m-d', strtotime($_GET['filter_value'] ?? date('Y-m-d'))); ?>">
    <?php elseif($filter_type=='monthly'): ?>
        <select name="month">
            <?php foreach($months as $num=>$name): ?>
                <option value="<?= $num; ?>" <?= (($_GET['month']??date('n'))==$num)?'selected':''; ?>><?= $name; ?></option>
            <?php endforeach; ?>
        </select>
        <select name="year">
            <option value="<?= date('Y'); ?>" selected><?= date('Y'); ?></option>
        </select>
    <?php elseif($filter_type=='quarterly'): ?>
        <select name="quarter">
            <?php for($q=1;$q<=4;$q++): ?>
                <option value="<?= $q; ?>" <?= (($_GET['quarter']??ceil(date('n')/3))==$q)?'selected':''; ?>>Q<?= $q; ?></option>
            <?php endfor; ?>
        </select>
        <select name="year">
            <option value="<?= date('Y'); ?>" selected><?= date('Y'); ?></option>
        </select>
    <?php elseif($filter_type=='yearly'): ?>
        <select name="year">
            <option value="<?= date('Y'); ?>" selected><?= date('Y'); ?></option>
        </select>
    <?php endif; ?>

    <button type="submit">View</button>
</form>

<?php if($transactions): ?>
<?php foreach($transactions as $ref => $trans): ?>
<?php $discounted_total = $trans['total'] - ($trans['total']*$trans['discount']); ?>
<table>
    <tr><th colspan="2">Sale Ref: <?= $ref; ?></th></tr>
    <tr><td>Date/Time</td><td><?= $trans['sale_date']; ?></td></tr>
    <tr><td>Customer</td><td><?= $trans['customer']; ?></td></tr>
    <tr><td>Discount</td><td><?= $trans['discount']>0?"20% (SCD/PWD)":"None"; ?></td></tr>
    <tr><td>Total Due</td><td>₱<?= number_format($discounted_total,2); ?></td></tr>
    <tr><td>Items</td>
        <td>
            <table>
                <tr><th>Qty</th><th>Item</th><th>Price</th><th>Subtotal</th></tr>
                <?php foreach($trans['items'] as $item): ?>
                <tr>
                    <td><?= $item['qty']; ?></td>
                    <td><?= $item['name']; ?></td>
                    <td>₱<?= number_format($item['price'],2); ?></td>
                    <td>₱<?= number_format($item['subtotal'],2); ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </td>
    </tr>
</table>
<?php endforeach; ?>
<?php else: ?>
<p>No transactions found for the selected period.</p>
<?php endif; ?>

</body>
</html>
