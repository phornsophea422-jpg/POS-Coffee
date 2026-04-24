<?php
require_once 'config.php';

$action = $_GET['action'] ?? '';

function require_login() {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
}

function require_role($role) {
    require_login();
    if ($_SESSION['role'] !== $role && $_SESSION['role'] !== 'admin') {
        echo json_encode(['error' => 'Permission denied']);
        exit;
    }
}

// ---------- LOGIN ----------
if ($action === 'login') {
    $username = $_POST['username'] ?? '';
    $password = md5($_POST['password'] ?? '');
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
    $stmt->execute([$username, $password]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        // Shift check for non-admin
        if ($user['role'] !== 'admin') {
            $dayOfWeek = date('w');
            $shiftType = ($dayOfWeek == 0 || $dayOfWeek == 6) ? 'sat-sun' : 'mon-fri';
            if ($user['shift_type'] !== $shiftType) {
                echo json_encode(['error' => 'You are not allowed to login during this shift day.']);
                exit;
            }
            $settings = $pdo->query("SELECT * FROM settings LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            $now = date('H:i:s');
            $start = ($shiftType == 'mon-fri') ? $settings['shift_mon_fri_start'] : $settings['shift_sat_sun_start'];
            $end   = ($shiftType == 'mon-fri') ? $settings['shift_mon_fri_end']   : $settings['shift_sat_sun_end'];
            if ($now < $start || $now > $end) {
                echo json_encode(['error' => 'Outside working hours for your shift.']);
                exit;
            }
        }
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['shift_type'] = $user['shift_type'];
        echo json_encode(['success' => true, 'user' => ['id' => $user['id'], 'username' => $user['username'], 'role' => $user['role']]]);
    } else {
        echo json_encode(['error' => 'Invalid credentials']);
    }
    exit;
}

// ---------- LOGOUT ----------
if ($action === 'logout') {
    session_destroy();
    echo json_encode(['success' => true]);
    exit;
}

// ---------- CHECK SESSION ----------
if ($action === 'check_session') {
    if (isset($_SESSION['user_id'])) {
        echo json_encode(['logged_in' => true, 'user' => ['id' => $_SESSION['user_id'], 'username' => $_SESSION['username'], 'role' => $_SESSION['role']]]);
    } else {
        echo json_encode(['logged_in' => false]);
    }
    exit;
}

// ---------- PRODUCTS ----------
if ($action === 'get_products') {
    require_login();
    $stmt = $pdo->query("SELECT * FROM products ORDER BY category, name");
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}
if ($action === 'add_product') {
    require_role('menu_editor');
    $stmt = $pdo->prepare("INSERT INTO products (name, price, category, description) VALUES (?, ?, ?, ?)");
    $stmt->execute([$_POST['name'], $_POST['price'], $_POST['category'], $_POST['description'] ?? '']);
    echo json_encode(['success' => true]);
    exit;
}
if ($action === 'update_product') {
    require_role('menu_editor');
    $stmt = $pdo->prepare("UPDATE products SET name=?, price=?, category=?, description=? WHERE id=?");
    $stmt->execute([$_POST['name'], $_POST['price'], $_POST['category'], $_POST['description'] ?? '', $_POST['id']]);
    echo json_encode(['success' => true]);
    exit;
}
if ($action === 'delete_product') {
    require_role('menu_editor');
    $stmt = $pdo->prepare("DELETE FROM products WHERE id=?");
    $stmt->execute([$_POST['id']]);
    echo json_encode(['success' => true]);
    exit;
}

// ---------- USERS (admin only) ----------
if ($action === 'get_users') {
    require_role('admin');
    $stmt = $pdo->query("SELECT id, username, role, shift_type FROM users");
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}
if ($action === 'add_user') {
    require_role('admin');
    $stmt = $pdo->prepare("INSERT INTO users (username, password, role, shift_type) VALUES (?, MD5(?), ?, ?)");
    $stmt->execute([$_POST['username'], $_POST['password'], $_POST['role'], $_POST['shift_type'] ?: null]);
    echo json_encode(['success' => true]);
    exit;
}
if ($action === 'update_user_shift') {
    require_role('admin');
    $stmt = $pdo->prepare("UPDATE users SET shift_type=? WHERE id=?");
    $stmt->execute([$_POST['shift_type'] ?: null, $_POST['id']]);
    echo json_encode(['success' => true]);
    exit;
}
if ($action === 'change_password') {
    require_role('admin');
    $stmt = $pdo->prepare("UPDATE users SET password=MD5(?) WHERE id=?");
    $stmt->execute([$_POST['new_password'], $_POST['id']]);
    echo json_encode(['success' => true]);
    exit;
}
if ($action === 'delete_user') {
    require_role('admin');
    if ($_POST['id'] == $_SESSION['user_id']) {
        echo json_encode(['error' => 'Cannot delete yourself']);
        exit;
    }
    $stmt = $pdo->prepare("DELETE FROM users WHERE id=?");
    $stmt->execute([$_POST['id']]);
    echo json_encode(['success' => true]);
    exit;
}

// ---------- SETTINGS ----------
if ($action === 'get_settings') {
    require_login();
    $stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
    echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
    exit;
}
if ($action === 'update_settings') {
    require_role('admin');
    $stmt = $pdo->prepare("UPDATE settings SET tax_rate=?, exchange_rate=?, shift_mon_fri_start=?, shift_mon_fri_end=?, shift_sat_sun_start=?, shift_sat_sun_end=? WHERE id=1");
    $stmt->execute([$_POST['tax_rate'], $_POST['exchange_rate'], $_POST['shift_mf_start'], $_POST['shift_mf_end'], $_POST['shift_ss_start'], $_POST['shift_ss_end']]);
    echo json_encode(['success' => true]);
    exit;
}

// ---------- QR CODES ----------
if ($action === 'get_qr_codes') {
    require_login();
    $stmt = $pdo->query("SELECT * FROM qr_codes");
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}
if ($action === 'add_qr_code') {
    require_role('admin');
    $stmt = $pdo->prepare("INSERT INTO qr_codes (base64_image, shift) VALUES (?, ?)");
    $stmt->execute([$_POST['base64'], $_POST['shift']]);
    echo json_encode(['success' => true]);
    exit;
}
if ($action === 'update_qr_shift') {
    require_role('admin');
    $stmt = $pdo->prepare("UPDATE qr_codes SET shift=? WHERE id=?");
    $stmt->execute([$_POST['shift'], $_POST['id']]);
    echo json_encode(['success' => true]);
    exit;
}
if ($action === 'delete_qr_code') {
    require_role('admin');
    $stmt = $pdo->prepare("DELETE FROM qr_codes WHERE id=?");
    $stmt->execute([$_POST['id']]);
    echo json_encode(['success' => true]);
    exit;
}

// ---------- SAVE SALE ----------
if ($action === 'save_sale') {
    require_login();
    $data = json_decode(file_get_contents('php://input'), true);
    $invoice_number = $data['invoice_number'];
    $cashier_id = $_SESSION['user_id'];
    $cashier_name = $_SESSION['username'];
    $wait_number = $data['wait_number'];
    $subtotal = $data['subtotal'];
    $discount_global = $data['discount_global'];
    $tax_amount = $data['tax_amount'];
    $total_amount = $data['total_amount'];
    $paid_usd = $data['paid_usd'] ?? null;
    $paid_khr = $data['paid_khr'] ?? null;
    $change_usd = $data['change_usd'] ?? null;
    $change_khr = $data['change_khr'] ?? null;
    $payment_method = $data['payment_method'];
    $sale_date = date('Y-m-d');
    $sale_time = date('H:i:s');
    
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO sales (invoice_number, cashier_id, cashier_name, wait_number, subtotal, discount_global, tax_amount, total_amount, paid_usd, paid_khr, change_usd, change_khr, payment_method, sale_date, sale_time) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$invoice_number, $cashier_id, $cashier_name, $wait_number, $subtotal, $discount_global, $tax_amount, $total_amount, $paid_usd, $paid_khr, $change_usd, $change_khr, $payment_method, $sale_date, $sale_time]);
        $sale_id = $pdo->lastInsertId();
        
        foreach ($data['items'] as $item) {
            $stmt2 = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, product_name, description, quantity, price, discount_percent, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt2->execute([$sale_id, $item['product_id'], $item['name'], $item['description'], $item['qty'], $item['price'], $item['disc'], $item['total']]);
        }
        $pdo->commit();
        echo json_encode(['success' => true, 'sale_id' => $sale_id]);
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ---------- SALES REPORT ----------
if ($action === 'get_sales_report') {
    require_login();
    $filter = $_GET['filter'] ?? 'all';
    $user_id = $_SESSION['user_id'];
    $role = $_SESSION['role'];
    
    $sql = "SELECT s.*, si.product_name, si.quantity, si.price, si.line_total, si.description FROM sales s LEFT JOIN sale_items si ON s.id = si.sale_id";
    $where = [];
    $params = [];
    if ($role === 'seller') {
        $where[] = "s.cashier_id = ?";
        $params[] = $user_id;
        $where[] = "s.sale_date = CURDATE()";
    }
    if ($filter === 'today' && $role !== 'seller') {
        $where[] = "s.sale_date = CURDATE()";
    } elseif ($filter === 'month' && $role !== 'seller') {
        $where[] = "MONTH(s.sale_date) = MONTH(CURDATE()) AND YEAR(s.sale_date) = YEAR(CURDATE())";
    }
    if (count($where)) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " ORDER BY s.sale_date DESC, s.sale_time DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $sales = [];
    foreach ($rows as $row) {
        $sid = $row['id'];
        if (!isset($sales[$sid])) {
            $sales[$sid] = [
                'id' => $row['id'],
                'invoice_number' => $row['invoice_number'],
                'cashier_name' => $row['cashier_name'],
                'wait_number' => $row['wait_number'],
                'subtotal' => $row['subtotal'],
                'discount_global' => $row['discount_global'],
                'tax_amount' => $row['tax_amount'],
                'total_amount' => $row['total_amount'],
                'paid_usd' => $row['paid_usd'],
                'paid_khr' => $row['paid_khr'],
                'change_usd' => $row['change_usd'],
                'change_khr' => $row['change_khr'],
                'payment_method' => $row['payment_method'],
                'sale_date' => $row['sale_date'],
                'sale_time' => $row['sale_time'],
                'items' => []
            ];
        }
        if ($row['product_name']) {
            $sales[$sid]['items'][] = [
                'name' => $row['product_name'],
                'description' => $row['description'],
                'quantity' => $row['quantity'],
                'price' => $row['price'],
                'line_total' => $row['line_total']
            ];
        }
    }
    echo json_encode(array_values($sales));
    exit;
}
?>