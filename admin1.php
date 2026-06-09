<?php
session_start();
$username = $_SESSION['username'] ?? "Unknown User";
$role = $_SESSION['role'] ?? "User";
$recorded_by = "$username ($role)";

// ✅ Database connection
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "alamag_drug_store";

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// =================== POS TRANSACTION ===================
if (isset($_POST['complete_pos_transaction'])) {
    $customer_name = filter_input(INPUT_POST, 'customer_name', FILTER_SANITIZE_STRING) ?: 'Walk-in Customer';
    $transaction_items_json = $_POST['transaction_items'];
    $transaction_items = json_decode($transaction_items_json, true);
    $invoice_ref = 'INV-' . time();
    $date_now = date("Y-m-d H:i:s");
    $total_sale_items = 0;
    $history_details = "SALE TRANSACTION (Ref: $invoice_ref) | Customer: $customer_name | Items: ";
    
    $discount = 0;
    $discount_label = '';
    if (!empty($_POST['scd']) && $_POST['scd'] == '1') {
        $discount = 0.20; // 20% discount
        $discount_label = 'SCD';
    } elseif (!empty($_POST['pwd']) && $_POST['pwd'] == '1') {
        $discount = 0.20; // 20% discount
        $discount_label = 'PWD';
    }

    $sale_success = true; // ✅ Initialize sale_success
    $total_sale_items = 0;
    $history_details = "SALE TRANSACTION (Ref: $invoice_ref) | Customer: $customer_name | Discount: " . ($discount*100) . "% | Items: ";

    $cash_tendered = floatval($_POST['cash_tendered'] ?? 0);

    foreach ($transaction_items as $item) {
        $item_id = $item['id'];
        $qty_sold = $item['qty'];
        $item_name = $item['name'];
        $item_price = $item['price'];
        $subtotal = $qty_sold * $item_price;
        $subtotal_after_discount = $subtotal * (1 - $discount);
        $total_sale_items += $subtotal_after_discount;

        // --- Stock check & update ---
        $stmt_check = $conn->prepare("SELECT stock FROM manage_item WHERE id = ?");
        $stmt_check->bind_param("i", $item_id);
        $stmt_check->execute();
        $res_check = $stmt_check->get_result();
        $current_stock = $res_check->fetch_assoc()['stock'] ?? 0;
        $stmt_check->close();

        if ($qty_sold > $current_stock) {
            echo "<script>alert('❌ Insufficient stock for {$item_name}.');</script>";
            $sale_success = false;
            break;
        }

        $new_stock = $current_stock - $qty_sold;
        $stmt_update = $conn->prepare("UPDATE manage_item SET stock = ? WHERE id = ?");
        $stmt_update->bind_param("ii", $new_stock, $item_id);
        $stmt_update->execute();
        $stmt_update->close();

        // Record in sales_report
        $week_number = date("W");
        $month_number = date("m");
        $year = date("Y");
        $stmt_report = $conn->prepare("INSERT INTO sales_report (item_id, item_name, price, quantity, total_sale, sale_date, week_number, month_number, year, recorded_by, discount_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt_report->bind_param("isdiisssssi", $item_id, $item_name, $item_price, $qty_sold, $subtotal_after_discount, $date_now, $week_number, $month_number, $year, $recorded_by, $discount_label);
        $stmt_report->execute();
        $stmt_report->close();

        $history_details .= "{$qty_sold}x {$item_name} @ ₱{$item_price} (Subtotal: ₱{$subtotal_after_discount}); ";
    }

    if ($sale_success) {
        $history_details .= " | Total Due: ₱" . number_format($total_sale_items,2) . " | Discount: " . ($discount*100) . "%";

    // ✅ Record in system_history
    $history_details = "SALE TRANSACTION | Customer: John Doe | Items: ...";
	$stmt = $conn->prepare("INSERT INTO system_history (recorded_by, action_type, item, stock, price, sale) VALUES (?, ?, ?, ?, ?, ?)");
	$action_type = "POS Sale";
	$stock_change = 0;
	$price = 0;
	$stmt->bind_param("sssidd", $recorded_by, $action_type, $history_details, $stock_change, $price, $total_sale_items);
	$stmt->execute();
	$stmt->close(); // ✅ correct
        if ($cash_tendered >= $total_sale_items) {
            echo "<script>alert('✅ Transaction {$invoice_ref} completed successfully!');</script>";
        } else {
            echo "<script>alert('⚠️ Cash tendered is less than total due. Transaction not completed.');</script>";
        }
    } else {
        echo "<script>alert('⚠️ Transaction cancelled due to insufficient stock.');</script>";
    }

    echo "<script>window.location.href=window.location.href;</script>";
    exit();
}

// =================== ADD ITEM (MANAGE ITEMS) ===================
if (isset($_POST['add_item'])) {
    $name = trim($_POST['name']);
    $manufacturer = trim($_POST['manufacturer']);
    $stock = intval($_POST['stock']);
    $price = floatval($_POST['price']);
    $expiry_date = $_POST['expiry_date'];
    $date_now = date("Y-m-d H:i:s");

    // ❌ Prevent adding expired items
    if (strtotime($expiry_date) < strtotime(date("Y-m-d"))) {
        echo "<script>alert('❌ Cannot add expired item.');</script>";
        exit();
    }

    // Insert item
    $stmt = $conn->prepare("
        INSERT INTO manage_item (name, manufacturer, stock, price, expiry_date)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("ssids", $name, $manufacturer, $stock, $price, $expiry_date);
    $stmt->execute();
    $stmt->close();

    // ✅ Record to system_history
    $action_type = "ADD ITEM";
    $item_details = "Added Item: $name | Manufacturer: $manufacturer | Expiry: $expiry_date";

    $stmt_history = $conn->prepare("
        INSERT INTO system_history (recorded_by, action_type, item, stock, price, sale, date)
        VALUES (?, ?, ?, ?, ?, 0, ?)
    ");
    $stmt_history->bind_param(
        "sssids",
        $recorded_by,
        $action_type,
        $item_details,
        $stock,
        $price,
        $date_now
    );
    $stmt_history->execute();
    $stmt_history->close();

    echo "<script>alert('✅ Item added and recorded in system history');</script>";
    echo "<script>window.location.href=window.location.href;</script>";
    exit();
}

if (isset($_POST['update_item'])) {
    $item_id = $_POST['item_id'];
    $new_stock = intval($_POST['new_stock']);
    $new_price = floatval($_POST['new_price']);

    // ✅ Update manage_item table
    $stmt_update = $conn->prepare("UPDATE manage_item SET stock = ?, price = ? WHERE id = ?");
    $stmt_update->bind_param("idi", $new_stock, $new_price, $item_id);
    $stmt_update->execute();
    $stmt_update->close();

    // ✅ Record in system_history
    $action_type = "Update Stock/Price";
    $history_details = "Updated Item ID $item_id: New Stock = $new_stock, New Price = ₱$new_price";
    $stmt_history = $conn->prepare("INSERT INTO system_history (date, recorded_by, action_type, item, stock, price) VALUES (?, ?, ?, ?, ?, ?)");
    $date_now = date("Y-m-d H:i:s");
    $stmt_history->bind_param("ssssii", $date_now, $recorded_by, $action_type, $history_details, $new_stock, $new_price);
    $stmt_history->execute();
    $stmt_history->close();

    // Redirect to refresh page
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}
if (isset($_POST['delete_item'])) {
    $stmt = $conn->prepare("DELETE FROM manage_item WHERE id = ?");
    $stmt->bind_param("i", $_POST['delete_item_id']);
    $stmt->execute();
    $stmt->close();
    header("Location: ".$_SERVER['PHP_SELF']);
    exit();
}
if (isset($_POST['add_user'])) {
    $new_username = trim($_POST['new_username']);
    $new_password = trim($_POST['new_password']);
    $new_role = $_POST['new_role'];

    // 🔍 Check if username already exists
    $check = $conn->prepare("SELECT id FROM manage_user WHERE username = ?");
    $check->bind_param("s", $new_username);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        echo "<script>alert('❌ Username already exists. Please choose another username.');</script>";
    } else {
        // ✅ Insert new user
        $stmt = $conn->prepare("INSERT INTO manage_user (username, password, role) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $new_username, $new_password, $new_role);
        $stmt->execute();
        $stmt->close();

        // ✅ Record in system_history
        $history_details = "Added new user: $new_username | Role: $new_role";
        $action_type = "ADD USER";
		$item_details = "Added new user: $new_username | Role: $new_role";
		$date_now = date("Y-m-d H:i:s");

		$stmt = $conn->prepare("
				INSERT INTO system_history (date, recorded_by, action_type, item, stock, price, sale)
				VALUES (?, ?, ?, ?, 0, 0, 0)");
		$stmt->bind_param("ssss", $date_now, $recorded_by, $action_type, $item_details);
		$stmt->execute();
		$stmt->close();

        echo "<script>alert('✅ User added successfully!');</script>";
        echo "<script>window.location.href=window.location.href;</script>";
    }

    $check->close();
}
if (isset($_POST['update_user'])) {
    $edit_id = $_POST['edit_id'];
    $edit_username = trim($_POST['edit_username']);
    $edit_password = trim($_POST['edit_password']);
    $role = $_POST['role'];

    $check = $conn->prepare("SELECT id FROM manage_user WHERE username = ? AND id != ?");
    $check->bind_param("si", $edit_username, $edit_id);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        echo "<script>alert('❌ Username already exists. Choose another one.');</script>";
    } else {
        $stmt = $conn->prepare("UPDATE manage_user SET username = ?, password = ?, role = ? WHERE id = ?");
        $stmt->bind_param("sssi", $edit_username, $edit_password, $role, $edit_id);
        $stmt->execute();
        $stmt->close();

        // ✅ Record in system_history
        $history_details = "Updated user ID $edit_id: New Username: $edit_username | Role: $role";
        $date_now = date("Y-m-d H:i:s");
        $stmt_history = $conn->prepare("INSERT INTO system_history (date, item, stock, price, sale, recorded_by) VALUES (?, ?, 0, 0, 0, ?)");
        $stmt_history->bind_param("sss", $date_now, $history_details, $recorded_by);
        $stmt_history->execute();
        $stmt_history->close();

        echo "<script>alert('✅ User updated successfully!');</script>";
        echo "<script>window.location.href=window.location.href;</script>";
    }

    $check->close();
}
if (isset($_POST['delete_user'])) {
    $delete_id = $_POST['delete_id'];

    // Get username before deleting for history
    $stmt_get = $conn->prepare("SELECT username FROM manage_user WHERE id = ?");
    $stmt_get->bind_param("i", $delete_id);
    $stmt_get->execute();
    $res = $stmt_get->get_result();
    $username_to_delete = $res->fetch_assoc()['username'] ?? 'Unknown';
    $stmt_get->close();

    $stmt = $conn->prepare("DELETE FROM manage_user WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $stmt->close();

    // ✅ Record in system_history
    $history_details = "Deleted user: $username_to_delete (ID: $delete_id)";
    $date_now = date("Y-m-d H:i:s");
    $stmt_history = $conn->prepare("INSERT INTO system_history (date, item, stock, price, sale, recorded_by) VALUES (?, ?, 0, 0, 0, ?)");
    $stmt_history->bind_param("sss", $date_now, $history_details, $recorded_by);
    $stmt_history->execute();
    $stmt_history->close();

    header("Location: ".$_SERVER['PHP_SELF']);
    exit();
}



// =================== FETCH ITEMS ===================
$search = $_GET['search'] ?? "";
$search_param = "%$search%";
$stmt_search = $conn->prepare("SELECT * FROM manage_item WHERE name LIKE ?");
$stmt_search->bind_param("s", $search_param);
$stmt_search->execute();
$items = $stmt_search->get_result();

$pos_items_result = $conn->query("SELECT id, name, price, stock FROM manage_item WHERE stock > 0 ORDER BY name ASC");
$pos_items_array = [];
if ($pos_items_result) {
    while ($row = $pos_items_result->fetch_assoc()) {
        $pos_items_array[] = $row;
    }
}
$pos_items_json = json_encode($pos_items_array);

// =================== EXPIRY NOTIFICATION ===================
$days_before_expiry = 30; // change if needed

$expiry_stmt = $conn->prepare("
    SELECT name, expiry_date,
           DATEDIFF(expiry_date, CURDATE()) AS days_left
    FROM manage_item
    WHERE expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
    ORDER BY expiry_date ASC
");
$expiry_stmt->bind_param("i", $days_before_expiry);
$expiry_stmt->execute();
$expiring_items = $expiry_stmt->get_result();

// =================== LOW STOCK NOTIFICATION ===================
$low_stock_min = 10;
$low_stock_max = 20;

$low_stock_stmt = $conn->prepare("
    SELECT name, stock
    FROM manage_item
    WHERE stock BETWEEN ? AND ?
    ORDER BY stock ASC
");
$low_stock_stmt->bind_param("ii", $low_stock_min, $low_stock_max);
$low_stock_stmt->execute();
$low_stock_items = $low_stock_stmt->get_result();


$history = $conn->query("SELECT * FROM system_history ORDER BY date DESC");
$users = $conn->query("SELECT * FROM manage_user");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Dashboard | Alamag Drug Store</title>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@500&display=swap" rel="stylesheet">
<style>
    body {
      margin: 0;
      font-family: 'Arial', sans-serif;
      background: #e0fbfc;
      display: flex;
      height: 100vh;
      overflow: hidden;
    }
    .sidebar {
      background: #0077b6;
      color: white;
      width: 240px;
      padding: 20px;
      display: flex;
      flex-direction: column;
      box-shadow: 4px 0 10px rgba(0,0,0,0.2);
    }
    .sidebar h2 {
      margin-bottom: 40px;
      font-size: 1.4rem;
      color: #fff;
    }
    .nav-btn {
      background: transparent;
      border: none;
      color: white;
      text-align: left;
      padding: 14px;
      margin-bottom: 12px;
      font-size: 1rem;
      cursor: pointer;
      border-radius: 8px;
      transition: background 0.3s, transform 0.3s;
    }
    .nav-btn:hover, .nav-btn.active {
      background: #00b4d8;
      transform: translateX(10px);
    }
    .main {
      flex-grow: 1;
      padding: 30px;
      overflow-y: auto;
      width: 100%;
    }
    .section { display: none; }
    .section.active { display: block; }
    .search-input {
      padding: 8px 12px;
      border-radius: 6px;
      border: 1px solid #ccc;
      font-size: 14px;
      outline: none;
    }
    .search-btn {
      padding: 8px 12px;
      border: none;
      background: #0077b6;
      color: white;
      border-radius: 6px;
      cursor: pointer;
      margin-left: 5px;
    }
    .search-btn:hover {
      background: #023e8a;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      background: white;
      border-radius: 10px;
      overflow: hidden;
      box-shadow: 0 5px 20px rgba(0,0,0,0.1);
      margin-top: 50px;
    }
    th, td {
      padding: 15px;
      text-align: left;
      border-bottom: 1px solid #eee;
    }
    th { background: #90e0ef; }
    td button, .add-btn {
      padding: 6px 10px;
      margin: 3px;
      border: none;
      background: #00b4d8;
      color: white;
      border-radius: 6px;
      cursor: pointer;
    }
    td button:hover, .add-btn:hover { background: #0077b6; }
	    .report-icon {
      position: fixed;
      bottom: 25px;
      right: 25px;
      background: #28a745;
      color: white;
      font-size: 2rem;
      padding: 18px 22px;
      border-radius: 50%;
      text-decoration: none;
      box-shadow: 0 6px 15px rgba(0,0,0,0.3);
      transition: 0.3s;
    }
    .report-icon:hover {
      background: #218838;
      transform: scale(1.1);
    }
	input[type="text"],
	input[type="number"],
	input[type="date"],
	input[type="password"],
	select {
    padding: 10px 14px;
    border-radius: 10px;
    border: 2px solid #90e0ef;
    outline: none;
    font-size: 14px;
    background: #ffffff;
    transition: 0.25s ease-in-out;
    box-shadow: 0 0 5px rgba(0,0,0,0.1);
	}

	input[type="text"]:focus,
	input[type="number"]:focus,
	input[type="date"]:focus,
	input[type="password"]:focus,
	select:focus {
    border-color: #0077b6;
    box-shadow: 0 0 8px rgba(0,119,182,0.5);
    transform: scale(1.03);
	}
	input::placeholder {
    color: #8da9c4;
	}
	/* 🔵 Widen role dropdowns in Manage Users */
	.users select,
	.users input[name="new_role"],
	.users select[name="role"] {
    width: 160px !important;
	}

	/* 🔵 Widen username & password fields slightly */
	.users input[type="text"],
	.users input[type="password"] {
    width: 160px;
	}
	/* POS Specific Styles */
	.pos-container {
		display: flex;
		margin-top: 20px;
	}
	.transaction-panel {
		flex: 1; 
		background: white;
		padding: 20px;
		border-radius: 10px;
		box-shadow: 0 2px 10px rgba(0,0,0,0.1);
	}
	.pos-header {
		display: flex;
		justify-content: space-between;
		align-items: center;
		margin-bottom: 20px;
		border-bottom: 2px solid #0077b6;
		padding-bottom: 10px;
	}
	.pos-transaction-table {
		width: 100%;
		border-collapse: collapse;
		margin: 20px 0;
	}
	.pos-transaction-table th, .pos-transaction-table td {
		padding: 10px;
		border-bottom: 1px dashed #ccc;
		font-size: 0.9em;
	}
	.pos-transaction-table th {
		background: #00b4d8;
		color: white;
		border-bottom: 1px solid #0077b6;
	}
	.pos-transaction-table tfoot td {
		border-top: 2px solid #0077b6;
		font-weight: bold;
		background: #eaf8ff;
	}
	.pos-controls {
		display: flex;
		justify-content: space-between;
		padding-top: 15px;
	}
	.pos-controls button {
		padding: 10px 15px;
		border-radius: 6px;
		border: none;
		font-weight: bold;
		cursor: pointer;
		transition: background 0.2s;
	}
	#add-item-to-pos {
		background: #0077b6;
		color: white;
	}
	#add-item-to-pos:hover {
		background: #005a8f;
	}
	#remove-item-from-pos {
		background: #f44336;
		color: white;
	}
	#remove-item-from-pos:hover {
		background: #d32f2f;
	}
	#complete-transaction {
		background: #28a745;
		color: white;
	}
	#complete-transaction:hover {
		background: #1e7e34;
	}
	.discount-btn {
    padding: 8px 14px;
    border: 2px solid #0077b6;
    background: white;
    color: #0077b6;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
    transition: all 0.2s ease-in-out;
    margin-right: 10px;
}

.discount-btn.active {
    background: #0077b6;
    color: white;
    transform: scale(1.05);
}
.expiry-alert {
    background: #fff3cd;
    border-left: 6px solid #ffc107;
    padding: 15px 20px;
    border-radius: 10px;
    margin-bottom: 20px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.expiry-alert h3 {
    margin: 0 0 10px 0;
    color: #856404;
}

.expiry-alert ul {
    margin: 0;
    padding-left: 20px;
}

.expiry-alert li {
    margin-bottom: 6px;
    font-size: 14px;
}

.expired {
    color: #dc3545;
    font-weight: bold;
}

.expiring-soon {
    color: #d39e00;
    font-weight: bold;
}

/* 🔐 Password visibility toggle styles */
.password-container {
    position: relative;
    display: inline-block;
    width: 160px;
}

.password-container input[type="password"],
.password-container input[type="text"] {
    width: 70%;
    padding-right: 35px;
}

.toggle-password-btn {
    position: absolute;
    right: 8px;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    cursor: pointer;
    font-size: 18px;
    color: #0077b6;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: color 0.2s;
}

.toggle-password-btn:hover {
    color: #005a8f;
}

  </style>
<script>
  let pos_items_data = <?= $pos_items_json; ?>;
  let transaction_list = [];

  function switchSection(section) {
    document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
    document.getElementById(section).classList.add('active');
    document.querySelectorAll('.nav-btn').forEach(b => b.classList.remove('active'));
    event.target.classList.add('active');
    
    // Auto-select first item in POS on switch
    if (section === 'pos') {
        filterPOSItems(); // Initial filtering/rendering
    }
  }
  function logout() { window.location.href = "login.php"; }
  
  // 🔐 Toggle Password Visibility Function
  function togglePasswordVisibility(button) {
    const container = button.closest('.password-container');
    const input = container.querySelector('input[type="password"], input[type="text"]');
    
    if (input.type === 'password') {
      input.type = 'text';
      button.textContent = '👁️‍🗨️'; // Eye open icon
    } else {
      input.type = 'password';
      button.textContent = '👁️'; // Eye closed icon
    }
  }
  
  // =======================================================
  // ✅ POS JS LOGIC (Updated with Search)
  // =======================================================

  function filterPOSItems() {
      const select = document.getElementById('pos_item_select');
      const searchInput = document.getElementById('pos_search_input');
      const searchTerm = searchInput.value.toLowerCase();
      
      // Clear current options
      select.innerHTML = '';
      
      // Filter items
      const filteredItems = pos_items_data.filter(item => 
          item.name.toLowerCase().includes(searchTerm)
      );
      
      if (filteredItems.length > 0) {
          filteredItems.forEach(item => {
              const option = document.createElement('option');
              option.value = item.id;
              option.textContent = item.name + ' (Stock: ' + item.stock + ')';
              select.appendChild(option);
          });
          // After filtering, update details for the first item
          updateItemDetails();
      } else {
          const option = document.createElement('option');
          option.value = '';
          option.textContent = 'No items found or in stock';
          select.appendChild(option);
          // Clear details
          document.getElementById('pos_item_price').textContent = '₱0.00';
          document.getElementById('pos_item_stock').textContent = 'Stock: 0';
          document.getElementById('pos_qty').max = 1;
          document.getElementById('pos_qty').value = 0;
      }
  }


  function updateItemDetails() {
      const select = document.getElementById('pos_item_select');
      const item_id = select.value;
      const selected_item = pos_items_data.find(item => item.id == item_id);
      
      if (selected_item) {
          document.getElementById('pos_item_price').textContent = '₱' + parseFloat(selected_item.price).toFixed(2);
          document.getElementById('pos_item_stock').textContent = 'Stock: ' + selected_item.stock;
          document.getElementById('pos_qty').max = selected_item.stock; // Set max for input
          document.getElementById('pos_qty').value = 1; // Reset quantity
      } else {
          document.getElementById('pos_item_price').textContent = '₱0.00';
          document.getElementById('pos_item_stock').textContent = 'Stock: 0';
          document.getElementById('pos_qty').max = 1;
          document.getElementById('pos_qty').value = 0;
      }
  }

  function addItemToTransaction() {
      const select = document.getElementById('pos_item_select');
      const item_id = select.value;
      const qty_input = document.getElementById('pos_qty');
      const qty = parseInt(qty_input.value);
      
      // ❌ CHECK 3: Prevent adding item if quantity is zero or less
      if (!item_id || qty <= 0) {
          alert('Please select an item and a quantity greater than zero.');
          return;
      }
      
      const selected_item = pos_items_data.find(item => item.id == item_id);
      
      if (!selected_item) return;

      if (qty > parseInt(selected_item.stock)) {
          alert(`Quantity exceeds available stock (${selected_item.stock}) for ${selected_item.name}.`);
          return;
      }
      
      const item_price = parseFloat(selected_item.price);
      const subtotal = qty * item_price;
      
      // Check if item is already in transaction list
      const existing_item_index = transaction_list.findIndex(item => item.id == item_id);
      
      if (existing_item_index > -1) {
          // Item exists: update quantity
          const existing_item = transaction_list[existing_item_index];
          const new_total_qty = existing_item.qty + qty;
          
          // Re-check stock with total quantity
          if (new_total_qty > parseInt(selected_item.stock)) {
             alert(`Total quantity (${new_total_qty}) exceeds available stock (${selected_item.stock}) for ${selected_item.name}.`);
             return;
          }
          
          existing_item.qty = new_total_qty;
          existing_item.subtotal = new_total_qty * item_price;
      } else {
          // New item: add to list
          transaction_list.push({
              id: item_id,
              name: selected_item.name,
              price: item_price,
              qty: qty,
              subtotal: subtotal
          });
      }
      
      renderTransactionList();
      
      // Set focus back to search/quantity for quick entry
      qty_input.value = 1;
      document.getElementById('pos_search_input').focus();
  }

  function removeItemFromTransaction() {
      const select = document.getElementById('transaction_select');
      const index_to_remove = select.value;
      
      if (index_to_remove === "") {
          alert('Please select an item from the transaction list to remove.');
          return;
      }
      
      // Remove the item from the array
      transaction_list.splice(index_to_remove, 1);
      
      renderTransactionList();
  }

  function renderTransactionList() {
      const tbody = document.getElementById('pos_transaction_body');
      const select = document.getElementById('transaction_select');
      let total_due = 0;
      
      // Clear existing content
      tbody.innerHTML = '';
      select.innerHTML = '<option value="">-- Select Item to Remove --</option>';

      // Populate list
      transaction_list.forEach((item, index) => {
          total_due += item.subtotal;
          
          // Table Row
          const row = tbody.insertRow();
          row.insertCell(0).textContent = item.qty;
          row.insertCell(1).textContent = item.name;
          row.insertCell(2).textContent = '₱' + item.price.toFixed(2);
          row.insertCell(3).textContent = '₱' + item.subtotal.toFixed(2);
          
          // Select Option for Removal
          const option = document.createElement('option');
          option.value = index;
          option.textContent = item.name + ' (' + item.qty + 'x)';
          select.appendChild(option);
      });
      
      // Update totals
      document.getElementById('pos_total_due').textContent = '₱' + total_due.toFixed(2);
      document.getElementById('pos_total_due_input').value = total_due.toFixed(2);
      
      // Update data for form submission
      document.getElementById('pos_transaction_data').value = JSON.stringify(transaction_list);
  }
function calculateDiscountedTotal() {
    const total_due = parseFloat(document.getElementById('pos_total_due_input').value);
    const scd_checked = document.getElementById('scd_hidden').value == '1';
    const pwd_checked = document.getElementById('pwd_hidden').value == '1';

    let discount = 0;
    if (scd_checked || pwd_checked) {
        discount = 0.20; // 20% discount
    }

    const discounted_total = total_due * (1 - discount);
    document.getElementById('pos_total_due').textContent = '₱' + discounted_total.toFixed(2);
    return discounted_total;
}
function toggleDiscount(type) {
    const scdBtn = document.getElementById('scd_button');
    const pwdBtn = document.getElementById('pwd_button');
    const scdHidden = document.getElementById('scd_hidden');
    const pwdHidden = document.getElementById('pwd_hidden');

    if (type === 'scd') {
        scdBtn.classList.toggle('active');
        scdHidden.value = scdBtn.classList.contains('active') ? 1 : 0;
        // Disable other discount
        if (scdBtn.classList.contains('active')) {
            pwdBtn.classList.remove('active');
            pwdHidden.value = 0;
        }
    } else if (type === 'pwd') {
        pwdBtn.classList.toggle('active');
        pwdHidden.value = pwdBtn.classList.contains('active') ? 1 : 0;
        // Disable other discount
        if (pwdBtn.classList.contains('active')) {
            scdBtn.classList.remove('active');
            scdHidden.value = 0;
        }
    }

    calculateDiscountedTotal();
    calculateChange();
}

// Optional: Update change calculation
function calculateChange() {
    const cash = parseFloat(document.getElementById('pos_cash_tendered').value) || 0;
    const total = calculateDiscountedTotal();
    const change = cash - total;
    document.getElementById('pos_change').textContent = '₱' + change.toFixed(2);
}
function completeTransaction() {
    if (transaction_list.length === 0) {
        alert('Cannot complete transaction. No items added.');
        return false;
    }

    const discounted_total = calculateDiscountedTotal();
    const cash_tendered = parseFloat(document.getElementById('pos_cash_tendered').value);

    if (isNaN(cash_tendered) || cash_tendered < discounted_total) {
        alert('Cash Tendered must be greater than or equal to Total Amount Due.');
        return false;
    }

    // Update hidden total for form submission
    document.getElementById('pos_total_due_input').value = discounted_total.toFixed(2);

    return true; // Submit form to PHP
}

window.addEventListener('submit', function(e) {
    if (e.target.id === 'pos_transaction_form') {
        e.preventDefault(); // Stop default
        // Collect data
        const customer = document.querySelector('input[name="customer_name"]').value || 'Walk-in';
        let receipt = `Receipt\nCustomer: ${customer}\n\n`;
        transaction_list.forEach(i => {
            receipt += `${i.qty}x ${i.name} @ ₱${i.price.toFixed(2)} = ₱${i.subtotal.toFixed(2)}\n`;
        });
        const total = calculateDiscountedTotal();
        const cash = parseFloat(document.getElementById('pos_cash_tendered').value);
        const change = cash - total;
        receipt += `\nTotal: ₱${total.toFixed(2)}\nCash: ₱${cash.toFixed(2)}\nChange: ₱${change.toFixed(2)}`;
        const printWindow = window.open('', '', 'width=400,height=600');
        printWindow.document.write('<pre>' + receipt + '</pre>');
        printWindow.document.close();
        printWindow.print();
        // Submit form after printing
        e.target.submit();
    }
});

</script>
</head>

<body>
  <div class="sidebar">
    <h2>Alamag Dashboard</h2>
    <button class="nav-btn" onclick="switchSection('pos')">Point of Sale (POS)</button>
    <button class="nav-btn active" onclick="switchSection('items')">Manage Items</button>
    <button class="nav-btn" onclick="switchSection('inventory')">System History</button>
    <button class="nav-btn" onclick="switchSection('users')">Manage Users</button>
    <button class="nav-btn" onclick="logout()">Logout</button>
  </div>

  <div class="main">
  <?php if ($expiring_items->num_rows > 0): ?>
<div class="expiry-alert">
    <h3>⚠️ Expiry Notifications</h3>
    <ul>
        <?php while ($item = $expiring_items->fetch_assoc()): ?>
            <li class="<?= ($item['days_left'] < 0) ? 'expired' : 'expiring-soon' ?>">
                <?= htmlspecialchars($item['name']); ?> —
                Expiry Date: <?= $item['expiry_date']; ?>
                <?php if ($item['days_left'] < 0): ?>
                    (❌ EXPIRED)
                <?php else: ?>
                    (⏳ <?= $item['days_left']; ?> days left)
                <?php endif; ?>
            </li>
        <?php endwhile; ?>
    </ul>
</div>
<?php endif; ?>
<?php if ($low_stock_items->num_rows > 0): ?>
<div class="expiry-alert" style="border-left:6px solid #ff6b6b; background:#ffecec;">
    <h3 style="color:#b02a37;">⚠️ Low Stock Alert</h3>
    <ul>
        <?php while ($item = $low_stock_items->fetch_assoc()): ?>
            <li style="color:#842029; font-weight:bold;">
                <?= htmlspecialchars($item['name']); ?> —
                Remaining Stock: <?= $item['stock']; ?>
            </li>
        <?php endwhile; ?>
    </ul>
</div>
<?php endif; ?>

    <div id="pos" class="section">
        <div class="pos-header">
            <h2>Point of Sale (POS)</h2>
            <a href="report.php" class="search-btn">GO TO REPORTS</a>
        </div>
        
        <div class="pos-container">
            <div class="transaction-panel">
                <h3>**TRANSACTION**</h3>
                
                <form id="pos_transaction_form" method="POST" onsubmit="return completeTransaction();">
                    <input type="hidden" name="complete_pos_transaction" value="1">
                    <input type="hidden" name="transaction_items" id="pos_transaction_data" value="[]">
                    
                    <div style="display: flex; gap: 10px; margin-bottom: 20px;">
                        <input type="text" name="customer_name" placeholder="Customer Name (Optional)" class="search-input" style="width: 100%;">
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 10px; border-bottom: 1px solid #eee; padding-bottom: 15px;">
                        
                        <div style="display: flex; gap: 10px; align-items: center;">
                            <label>Search Item:</label>
                            <input type="text" id="pos_search_input" oninput="filterPOSItems()" placeholder="Type item name to filter..." class="search-input" style="flex-grow: 1;">
                        </div>
                        
                        <div style="display: flex; gap: 10px; align-items: center;">
                            <label style="white-space: nowrap;">Select Item:</label>
                            <select id="pos_item_select" onchange="updateItemDetails()" class="search-input" style="flex-grow: 1;">
                                </select>
                            <span style="min-width: 80px;" id="pos_item_price">₱0.00</span>
                            <input type="number" id="pos_qty" value="1" min="1" max="100" placeholder="Qty" class="search-input" style="width: 60px;">
                            <button type="button" onclick="addItemToTransaction()" class="add-btn" id="add-item-to-pos" style="margin: 0;">ADD ITEM</button>
                        </div>
                    </div>
                    
                    <div style="margin: 10px 0; color: #0077b6; font-weight: bold;" id="pos_item_stock">Stock: 0</div>


                    <table class="pos-transaction-table">
                        <thead>
                            <tr>
                                <th style="width: 10%;">QTY</th>
                                <th style="width: 50%;">Item Description</th>
                                <th style="width: 20%;">Price/Unit</th>
                                <th style="width: 20%;">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody id="pos_transaction_body">
                            </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3" style="text-align: right;">Total Amount Due:</td>
                                <td id="pos_total_due">₱0.00</td>
                            </tr>
                        </tfoot>
                    </table>
					
					<div style="margin: 10px 0;">
    <button type="button" id="scd_button" class="discount-btn" onclick="toggleDiscount('scd')">SCD Discount (20%)</button>
    <button type="button" id="pwd_button" class="discount-btn" onclick="toggleDiscount('pwd')">PWD Discount (20%)</button>
</div>

<input type="hidden" id="scd_hidden" name="scd" value="0">
<input type="hidden" id="pwd_hidden" name="pwd" value="0">





                    <div class="pos-controls">
                        <div style="display: flex; flex-direction: column; gap: 10px;">
                            <input type="hidden" id="pos_total_due_input" name="total_due" value="0.00">
                            
                            <label>Cash Tendered:</label>
                            <input type="number" id="pos_cash_tendered" name="cash_tendered" value="0" min="0" step="0.01" oninput="calculateChange()" class="search-input" style="width: 150px; font-weight: bold; background: #eaf8ff;">
                            
                            <label>Change:</label>
                            <span style="font-size: 1.2em; color: #28a745; font-weight: bold;" id="pos_change">₱0.00</span>
                        </div>
                        
                        <div style="display: flex; flex-direction: column; gap: 10px; align-items: flex-end;">
                            <select id="transaction_select" class="search-input" style="width: 200px;">
                                <option value="">-- Select Item to Remove --</option>
                            </select>
                            <button type="button" onclick="removeItemFromTransaction()" id="remove-item-from-pos">REMOVE ITEM</button>
                            <button type="submit" id="complete-transaction">COMPLETE TRANSACTION</button>
                        </div>
                    </div>
                </form>
            </div>
            
        </div>
    </div>


    <div id="items" class="section active">
      <div style="display: flex; justify-content: space-between; align-items: center;">
        <h2>Manage Items</h2>
        <form method="GET" style="display: flex; align-items: center; gap: 5px;">
          <input type="text" name="search" placeholder="Search item..."
            value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>"
            class="search-input">
          <button type="submit" class="search-btn">Search</button>
        </form>
      </div>

      <form method="POST" style="margin-top:15px; display:flex; gap:5px; align-items:center; flex-wrap:wrap;">
        <input type="text" name="name" placeholder="Generic Name" class="search-input" required>
        <input type="text" name="manufacturer" placeholder="Manufacturer" class="search-input" required> 
        <input type="number" name="stock" placeholder="Stock" class="search-input" min="1" required>
        <input type="number" step="0.01" name="price" placeholder="Price" class="search-input" min="0.01" required>
        <input type="date" name="expiry_date" class="search-input" required>
        <button type="submit" name="add_item" class="add-btn">➕ Add Item</button>
      </form>

      <table>
        <tr>
          <th>Name</th>
          <th>Manufacturer</th> 
          <th>Stock</th>
          <th>Price</th>
          <th>Expiry Date</th>
          <th>Action</th>
        </tr>
        <?php while($row = $items->fetch_assoc()): ?>
        <tr>
          <td><?= $row['name']; ?></td>
          <td><?= $row['manufacturer']; ?></td> 
          <td style="<?= ($row['stock'] <= 20 ? 'color:red;font-weight:bold;' : '') ?>"><?= $row['stock']; ?></td>
          <td>₱<?= $row['price']; ?></td>
          <td><?= $row['expiry_date']; ?></td>
          <td>
		<form method="POST" style="display:inline-block;">
			<input type="hidden" name="item_id" value="<?= $row['id']; ?>">

		<strong style="color:#0077b6;">Update Stock & Price:</strong><br>

			<input type="number" name="new_stock" value="<?= $row['stock']; ?>" min="1" required placeholder="Stock">
			<input type="number" step="0.01" name="new_price" value="<?= $row['price']; ?>" min="0.01" required placeholder="Price">

			<button type="submit" name="update_item" title="Update Stock & Price">📝 Update Stock & Price</button>
		</form>

		<form method="POST" style="display:inline-block;" onsubmit="return confirm('Delete this item?');">
			<input type="hidden" name="delete_item_id" value="<?= $row['id']; ?>">
			<button type="submit" name="delete_item" style="background:red;">🗑️ Delete</button>
		</form>
</td>

        </tr>
        <?php endwhile; ?>
      </table>
    </div>

    <div id="inventory" class="section">
      <h2>System History</h2>
      <table>
        <tr><th>Date</th><th>Recorded By</th><th>Activity/Item</th><th>Stock</th><th>Price</th><th>Sale</th></tr>
        <?php 
        // Re-fetch history to include recorded_by
        $history->data_seek(0); 
        while($row = $history->fetch_assoc()): ?>
        <tr>
          <td><?= $row['date']; ?></td>
          <td><?= $row['recorded_by'] ?? 'N/A'; ?></td>
          <td><?= $row['item']; ?></td>
          <td><?= $row['stock']; ?></td>
          <td>₱<?= number_format($row['price'], 2); ?></td>
          <td>₱<?= number_format($row['sale'], 2); ?></td>
        </tr>
        <?php endwhile; ?>
      </table>
    </div>

<div id="users" class="section">
  <h2>Manage Users</h2>

  <form method="POST" style="margin-bottom: 20px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
    <input type="text" name="new_username" placeholder="Username" class="search-input" required>
    <div class="password-container">
      <input type="password" name="new_password" placeholder="Password" required>
      <button type="button" class="toggle-password-btn" onclick="togglePasswordVisibility(this)" title="Toggle password visibility">👁️</button>
    </div>
    <select name="new_role" class="search-input">
      <option value="Administrator">Administrator</option>
      <option value="User">User</option>
    </select>
    <button type="submit" name="add_user" class="add-btn">➕ Add User</button>
  </form>

  <table>
    <tr><th>Username</th><th>Password</th><th>Role</th><th>Actions</th></tr>
    <?php while($row = $users->fetch_assoc()): ?>
    <tr>
      <td>
        <form method="POST" style="display:inline;">
          <input type="hidden" name="edit_id" value="<?= $row['id']; ?>">
          <input type="text" name="edit_username" value="<?= htmlspecialchars($row['username']); ?>" required>
      </td>
      <td>
          <div class="password-container">
            <input type="password" name="edit_password" value="<?= htmlspecialchars($row['password']); ?>" required>
            <button type="button" class="toggle-password-btn" onclick="togglePasswordVisibility(this)" title="Toggle password visibility">👁️</button>
          </div>
      </td>
      <td>
          <select name="role">
            <option value="Administrator" <?= $row['role']=="Administrator"?"selected":""; ?>>Administrator</option>
            <option value="User" <?= $row['role']=="User"?"selected":""; ?>>User</option>
          </select>
      </td>
      <td>
          <button type="submit" name="update_user">Update</button>
          </form>
          <form method="POST" onsubmit="return confirm('Delete this user?');" style="display:inline;">
            <input type="hidden" name="delete_id" value="<?= $row['id']; ?>">
            <button type="submit" name="delete_user" style="background:red;">Delete</button>
          </form>
      </td>
    </tr>
    <?php endwhile; ?>
  </table>
</div>
  </div>
  
  
</body>
</html>