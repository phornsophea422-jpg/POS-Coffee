<?php
date_default_timezone_set('Asia/Phnom_Penh');
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

ini_set('upload_max_filesize', '10M');
ini_set('post_max_size', '10M');
ini_set('memory_limit', '128M');

$host = 'localhost';
$dbname = 'vatey_cafe11';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname`");
    $pdo->exec("USE `$dbname`");
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `users` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `username` VARCHAR(50) UNIQUE NOT NULL,
            `password` VARCHAR(255) NOT NULL,
            `role` ENUM('admin','menu_editor','seller') NOT NULL DEFAULT 'seller',
            `shift_type` ENUM('mon-fri','sat-sun') DEFAULT NULL
        );
        CREATE TABLE IF NOT EXISTS `products` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(100) NOT NULL,
            `price` DECIMAL(10,2) NOT NULL,
            `category` VARCHAR(50) NOT NULL,
            `description` TEXT
        );
        CREATE TABLE IF NOT EXISTS `sales` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `invoice_number` VARCHAR(50) NOT NULL,
            `cashier_id` INT NOT NULL,
            `cashier_name` VARCHAR(100) NOT NULL,
            `wait_number` INT NOT NULL,
            `subtotal` DECIMAL(10,2) NOT NULL,
            `discount_global` DECIMAL(10,2) DEFAULT 0,
            `tax_amount` DECIMAL(10,2) NOT NULL,
            `total_amount` DECIMAL(10,2) NOT NULL,
            `paid_usd` DECIMAL(10,2),
            `paid_khr` DECIMAL(10,2),
            `change_usd` DECIMAL(10,2),
            `change_khr` DECIMAL(10,2),
            `payment_method` ENUM('cash','qr') NOT NULL,
            `sale_date` DATE NOT NULL,
            `sale_time` TIME NOT NULL
        );
        CREATE TABLE IF NOT EXISTS `sale_items` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `sale_id` INT NOT NULL,
            `product_id` INT NOT NULL,
            `product_name` VARCHAR(100) NOT NULL,
            `description` TEXT,
            `quantity` INT NOT NULL,
            `price` DECIMAL(10,2) NOT NULL,
            `discount_percent` DECIMAL(5,2) DEFAULT 0,
            `line_total` DECIMAL(10,2) NOT NULL,
            FOREIGN KEY (`sale_id`) REFERENCES `sales`(`id`) ON DELETE CASCADE
        );
        CREATE TABLE IF NOT EXISTS `qr_codes` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `base64_image` LONGTEXT NOT NULL,
            `shift` ENUM('mon-fri','sat-sun') NOT NULL
        );
        CREATE TABLE IF NOT EXISTS `settings` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 10,
            `exchange_rate` DECIMAL(10,2) NOT NULL DEFAULT 4100,
            `shift_mon_fri_start` TIME NOT NULL DEFAULT '07:00:00',
            `shift_mon_fri_end` TIME NOT NULL DEFAULT '18:00:00',
            `shift_sat_sun_start` TIME NOT NULL DEFAULT '07:00:00',
            `shift_sat_sun_end` TIME NOT NULL DEFAULT '18:00:00',
            `last_invoice_number` INT NOT NULL DEFAULT 0
        );
    ");
    
    try {
        $pdo->exec("ALTER TABLE `qr_codes` MODIFY `base64_image` LONGTEXT NOT NULL");
    } catch (PDOException $e) {}
    try {
        $pdo->exec("ALTER TABLE `settings` ADD COLUMN `last_invoice_number` INT NOT NULL DEFAULT 0");
    } catch (PDOException $e) {}
    
    $stmt = $pdo->query("SELECT COUNT(*) FROM users");
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("
            INSERT INTO `users` (`username`, `password`, `role`, `shift_type`) VALUES
            ('admin', MD5('admin123'), 'admin', NULL),
            ('sokha', MD5('seller123'), 'seller', 'mon-fri'),
            ('dara', MD5('editor123'), 'menu_editor', 'sat-sun');
            INSERT INTO `products` (`name`, `price`, `category`, `description`) VALUES
            ('Americano', 2.50, 'Hot Drinks', 'Hot Americano'),
            ('Latte', 3.20, 'Hot Drinks', 'Smooth Latte'),
            ('Iced Americano', 3.00, 'Iced Drinks', 'Iced Americano'),
            ('Iced Caramel Macchiato', 3.80, 'Iced Drinks', 'Sweet & creamy'),
            ('Fruit Shake', 4.50, 'ក្រឡុក', 'Fruit Shake'),
            ('Smoothie', 4.00, 'ក្រឡុក', 'Creamy Smoothie');
            INSERT INTO `settings` (`id`) VALUES (1);
        ");
    }
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}

// ---------- AJAX HANDLER ----------
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    $action = $_GET['action'];
    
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
    
    if ($action === 'login') {
        $username = $_POST['username'] ?? '';
        $password = md5($_POST['password'] ?? '');
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
        $stmt->execute([$username, $password]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            echo json_encode(['success' => true, 'user' => ['id' => $user['id'], 'username' => $user['username'], 'role' => $user['role']]]);
        } else {
            echo json_encode(['error' => 'Invalid credentials']);
        }
        exit;
    }
    
    if ($action === 'logout') {
        session_destroy();
        echo json_encode(['success' => true]);
        exit;
    }
    
    if ($action === 'check_session') {
        if (isset($_SESSION['user_id'])) {
            echo json_encode(['logged_in' => true, 'user' => ['id' => $_SESSION['user_id'], 'username' => $_SESSION['username'], 'role' => $_SESSION['role']]]);
        } else {
            echo json_encode(['logged_in' => false]);
        }
        exit;
    }
    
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
    
    if ($action === 'reset_invoice') {
        require_role('admin');
        $stmt = $pdo->prepare("UPDATE settings SET last_invoice_number = 0 WHERE id = 1");
        $stmt->execute();
        echo json_encode(['success' => true, 'message' => 'Invoice counter reset to 0. Next invoice will be INV-001']);
        exit;
    }
    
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
    
    if ($action === 'save_sale') {
        require_login();
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data) {
            echo json_encode(['error' => 'Invalid JSON']);
            exit;
        }
        
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT last_invoice_number FROM settings WHERE id = 1 FOR UPDATE");
        $stmt->execute();
        $last = $stmt->fetch(PDO::FETCH_ASSOC)['last_invoice_number'];
        $newNumber = $last + 1;
        $invoice_number = 'INV-' . str_pad($newNumber, 3, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("UPDATE settings SET last_invoice_number = ? WHERE id = 1");
        $stmt->execute([$newNumber]);
        
        $cashier_id = $_SESSION['user_id'];
        $cashier_name = $_SESSION['username'];
        $wait = $data['wait_number'];
        $sub = $data['subtotal'];
        $disc_global = $data['discount_global'];
        $tax = $data['tax_amount'];
        $total = $data['total_amount'];
        $paid_usd = $data['paid_usd'] ?? null;
        $paid_khr = $data['paid_khr'] ?? null;
        $change_usd = $data['change_usd'] ?? null;
        $change_khr = $data['change_khr'] ?? null;
        $method = $data['payment_method'];
        $date = date('Y-m-d');
        $time = date('H:i:s');
        
        try {
            $stmt = $pdo->prepare("INSERT INTO sales (invoice_number, cashier_id, cashier_name, wait_number, subtotal, discount_global, tax_amount, total_amount, paid_usd, paid_khr, change_usd, change_khr, payment_method, sale_date, sale_time) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$invoice_number, $cashier_id, $cashier_name, $wait, $sub, $disc_global, $tax, $total, $paid_usd, $paid_khr, $change_usd, $change_khr, $method, $date, $time]);
            $sale_id = $pdo->lastInsertId();
            foreach ($data['items'] as $item) {
                $stmt2 = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, product_name, description, quantity, price, discount_percent, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt2->execute([$sale_id, $item['product_id'], $item['name'], $item['description'], $item['qty'], $item['price'], $item['disc'], $item['total']]);
            }
            $pdo->commit();
            echo json_encode(['success' => true, 'invoice_number' => $invoice_number]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }
    
    if ($action === 'get_sales_report') {
        require_login();
        $filter = $_GET['filter'] ?? 'all';
        $role = $_SESSION['role'];
        $user_id = $_SESSION['user_id'];
        $sql = "SELECT s.*, si.product_name, si.quantity, si.price, si.line_total, si.description FROM sales s LEFT JOIN sale_items si ON s.id = si.sale_id";
        $conditions = [];
        $params = [];
        if ($role === 'seller') {
            $conditions[] = "s.cashier_id = ?";
            $params[] = $user_id;
            $conditions[] = "s.sale_date = CURDATE()";
        }
        if ($filter === 'today' && $role !== 'seller') {
            $conditions[] = "s.sale_date = CURDATE()";
        } elseif ($filter === 'month' && $role !== 'seller') {
            $conditions[] = "MONTH(s.sale_date) = MONTH(CURDATE()) AND YEAR(s.sale_date) = YEAR(CURDATE())";
        }
        if (count($conditions)) {
            $sql .= " WHERE " . implode(" AND ", $conditions);
        }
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
                    'sale_date' => $row['sale_date'],
                    'sale_time' => $row['sale_time'],
                    'payment_method' => $row['payment_method'],
                    'total_amount' => (float)$row['total_amount'],
                    'items' => []
                ];
            }
            if ($row['product_name']) {
                $sales[$sid]['items'][] = [
                    'name' => $row['product_name'],
                    'description' => $row['description'],
                    'quantity' => (int)$row['quantity'],
                    'price' => (float)$row['price'],
                    'line_total' => (float)$row['line_total']
                ];
            }
        }
        echo json_encode(array_values($sales));
        exit;
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>VATEY CAFE POS | Complete Edition</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', system-ui; }
        body { background: #f3f2ef; margin: 0; padding: 20px; }
        .container { max-width: 1400px; margin: 0 auto; background: white; border-radius: 32px; box-shadow: 0 20px 35px -12px rgba(0,0,0,0.1); overflow: hidden; }
        .header { background: #4a2c2a; color: #f9e0c7; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; }
        .cafe-title { font-weight: bold; font-size: 1.5rem; }
        .lang-switch, .logout-btn { background: #d9b48b; border: none; padding: 6px 14px; border-radius: 40px; cursor: pointer; font-weight: bold; margin-left: 8px; }
        .logout-btn { background: #b23c1c; color: white; }
        .nav-tabs { display: flex; gap: 6px; background: #f1e5d8; padding: 10px 20px; flex-wrap: wrap; border-bottom: 1px solid #ddd; }
        .nav-btn { background: transparent; border: none; padding: 8px 18px; border-radius: 30px; font-weight: 600; cursor: pointer; }
        .nav-btn.active { background: #4a2c2a; color: white; }
        .content-panel { padding: 24px; background: #fffaf5; min-height: 550px; }
        .card { background: white; border-radius: 24px; padding: 20px; margin-bottom: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid #f0e2d4; }
        .grid-2, .grid-3 { display: grid; gap: 16px; }
        .grid-2 { grid-template-columns: repeat(auto-fit, minmax(280px,1fr)); }
        .grid-3 { grid-template-columns: repeat(auto-fill, minmax(200px,1fr)); }
        input, select, button { border-radius: 20px; border: 1px solid #e2d4ca; padding: 10px 16px; }
        button { background: #a97142; color: white; border: none; cursor: pointer; font-weight: bold; }
        button:hover { background: #7f5539; }
        .pos-cart { background: #fef7e8; padding: 16px; border-radius: 24px; }
        .qr-gallery img { width: 100px; border-radius: 12px; margin: 4px; cursor: pointer; }
        .user-item, .product-item { background: #fef9f0; border-radius: 20px; padding: 16px; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #eee; padding: 8px; text-align: left; }
        .summary-table { margin-bottom: 20px; background: #f8f4ec; border-radius: 16px; padding: 12px; }
        .receipt-print { width: 58mm; font-family: monospace; margin: 0 auto; }
        @media print { .receipt-print { margin: 0; } }
        .error-msg { color: red; background: #ffe0e0; padding: 10px; border-radius: 8px; margin: 10px; }
        #productSearch { width: 100%; margin-bottom: 10px; padding: 8px 12px; border-radius: 24px; border: 1px solid #e2d4ca; }
        .password-wrapper { position: relative; }
        .password-wrapper input { width: 100%; padding-right: 40px; }
        .toggle-password { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); cursor: pointer; user-select: none; font-size: 1.2rem; opacity: 0.7; }
        .toggle-password:hover { opacity: 1; }
    </style>
</head>
<body>
<div class="container" id="appRoot">Loading...</div>

<script>
    let currentUser = null;
    let currentLang = "kh";
    const translations = {
        kh: { pos: "លក់", products: "មុខម្ហូប", users: "អ្នកប្រើ", shifts: "វេន", qr: "QR", tax: "ពន្ធ", reports: "របាយការណ៍", logout: "ចាកចេញ" },
        en: { pos: "POS", products: "Products", users: "Users", shifts: "Shifts", qr: "QR", tax: "Tax", reports: "Reports", logout: "Logout" }
    };
    function t(key) { return (translations[currentLang][key] || key); }
    
    async function apiCall(action, method = 'POST', data = null, queryParams = {}) {
        let url = `?action=${action}`;
        for (let k in queryParams) url += `&${encodeURIComponent(k)}=${encodeURIComponent(queryParams[k])}`;
        let options = { method: method, headers: {} };
        if (data) {
            if (data instanceof FormData) options.body = data;
            else { options.headers['Content-Type'] = 'application/json'; options.body = JSON.stringify(data); }
        }
        let res = await fetch(url, options);
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        let json = await res.json();
        if (json.error) throw new Error(json.error);
        return json;
    }
    
    async function checkSession() {
        try {
            let res = await apiCall('check_session', 'GET');
            if (res.logged_in) { currentUser = res.user; renderDashboard(); }
            else renderLogin();
        } catch (err) {
            document.getElementById("appRoot").innerHTML = `<div class="error-msg">❌ Cannot connect to server. Make sure WAMP is running.<br>Error: ${err.message}</div>`;
        }
    }
    
    async function login(username, password) {
        let fd = new FormData();
        fd.append('username', username);
        fd.append('password', password);
        try {
            let res = await apiCall('login', 'POST', fd);
            if (res.success) { currentUser = res.user; renderDashboard(); }
            else alert(res.error || "Login failed");
        } catch (err) { alert("Network error: " + err.message); }
    }
    
    async function logout() { await apiCall('logout'); currentUser = null; renderLogin(); }
    
    function renderLogin() {
        document.getElementById("appRoot").innerHTML = `
            <div style="max-width:400px; margin:80px auto; background:white; border-radius:32px; padding:32px;">
                <h2>☕ VATEY CAFE POS</h2>
                <input type="text" id="username" placeholder="Username" style="width:100%; margin-bottom:12px;">
                <div class="password-wrapper">
                    <input type="password" id="password" placeholder="Password">
                    <span class="toggle-password" id="togglePassword">👁️</span>
                </div>
                <button id="loginBtn" style="width:100%; margin-top:20px;">Login</button>
                <button id="langBtn" style="margin-top:10px;">🌐 English/ខ្មែរ</button>
            </div>
        `;
        document.getElementById("loginBtn").onclick = () => login(document.getElementById("username").value, document.getElementById("password").value);
        document.getElementById("langBtn").onclick = () => { currentLang = currentLang === 'kh' ? 'en' : 'kh'; renderLogin(); };
        const toggle = document.getElementById("togglePassword");
        const pwd = document.getElementById("password");
        toggle.addEventListener("click", function() {
            const type = pwd.getAttribute("type") === "password" ? "text" : "password";
            pwd.setAttribute("type", type);
            this.textContent = type === "password" ? "👁️" : "🙈";
        });
    }
   let shiftMonitorInterval = null;

function stopShiftMonitor() {
    if (shiftMonitorInterval) {
        clearInterval(shiftMonitorInterval);
        shiftMonitorInterval = null;
    }
}

async function logout() {
    stopShiftMonitor();
    await apiCall('logout');
    currentUser = null;
    renderLogin();
}

async function renderDashboard() {
    if (!currentUser) return renderLogin();
    
    // Shift check on load for non-admin
    if (currentUser.role !== 'admin') {
        try {
            let shiftCheck = await apiCall('check_shift', 'GET');
            if (!shiftCheck.allowed) {
                alert("Your shift has ended or you are not scheduled now. Logging out.");
                await logout();
                return;
            }
        } catch (err) {
            console.error("Shift check failed", err);
        }
    }
    
    let role = currentUser.role;
    let tabs = ["pos"];
    if (role === "admin") tabs = ["pos", "products", "users", "shifts", "qr", "tax", "reports"];
    if (role === "menu_editor") tabs = ["pos", "products", "reports"];
    if (role === "seller") tabs = ["pos", "reports"];
    let activeTab = sessionStorage.getItem("activeTab") || tabs[0];
    let html = `
        <div class="header">
            <div class="cafe-title">☕ VATEY CAFE | 088 555 6696</div>
            <div>${currentUser.username} (${currentUser.role}) 
            <button class="logout-btn" id="logoutBtn">${t('logout')}</button>
            <button class="lang-switch" id="langBtn">🌐</button></div>
        </div>
        <div class="nav-tabs">
            ${tabs.map(tab => `<button class="nav-btn ${activeTab===tab?'active':''}" data-tab="${tab}">${t(tab)}</button>`).join('')}
        </div>
        <div class="content-panel" id="panel"></div>
    `;
    document.getElementById("appRoot").innerHTML = html;
    document.querySelectorAll(".nav-btn").forEach(btn => { btn.onclick = () => { sessionStorage.setItem("activeTab", btn.dataset.tab); renderDashboard(); }; });
    document.getElementById("logoutBtn").onclick = logout;
    document.getElementById("langBtn").onclick = () => { currentLang = currentLang==='kh'?'en':'kh'; renderDashboard(); };
    loadPanel(activeTab);
    
    // Start periodic shift monitoring (only for non-admin)
    if (currentUser.role !== 'admin') {
        if (shiftMonitorInterval) clearInterval(shiftMonitorInterval);
        shiftMonitorInterval = setInterval(async () => {
            try {
                let res = await apiCall('check_shift', 'GET');
                if (!res.allowed) {
                    alert("⚠️ Your shift has ended. You will be logged out.");
                    await logout();
                }
            } catch (err) {
                console.error("Shift check failed", err);
            }
        }, 30000);
    }
}
    // async function renderDashboard() {
    //     if (!currentUser) return renderLogin();
    //     let role = currentUser.role;
    //     let tabs = ["pos"];
    //     if (role === "admin") tabs = ["pos", "products", "users", "shifts", "qr", "tax", "reports"];
    //     if (role === "menu_editor") tabs = ["pos", "products", "reports"];
    //     if (role === "seller") tabs = ["pos", "reports"];
    //     let activeTab = sessionStorage.getItem("activeTab") || tabs[0];
    //     let html = `
    //         <div class="header">
    //             <div class="cafe-title">☕ VATEY CAFE | 088 555 6696</div>
    //             <div>${currentUser.username} (${currentUser.role}) 
    //             <button class="logout-btn" id="logoutBtn">${t('logout')}</button>
    //             <button class="lang-switch" id="langBtn">🌐</button></div>
    //         </div>
    //         <div class="nav-tabs">
    //             ${tabs.map(tab => `<button class="nav-btn ${activeTab===tab?'active':''}" data-tab="${tab}">${t(tab)}</button>`).join('')}
    //         </div>
    //         <div class="content-panel" id="panel"></div>
    //     `;
    //     document.getElementById("appRoot").innerHTML = html;
    //     document.querySelectorAll(".nav-btn").forEach(btn => { btn.onclick = () => { sessionStorage.setItem("activeTab", btn.dataset.tab); renderDashboard(); }; });
    //     document.getElementById("logoutBtn").onclick = logout;
    //     document.getElementById("langBtn").onclick = () => { currentLang = currentLang==='kh'?'en':'kh'; renderDashboard(); };
    //     loadPanel(activeTab);
    // }
    
    async function loadPanel(tab) {
        let panel = document.getElementById("panel");
        if (tab === "pos") await renderPOS(panel);
        else if (tab === "products") await renderProducts(panel);
        else if (tab === "users") await renderUsers(panel);
        else if (tab === "shifts") await renderShifts(panel);
        else if (tab === "qr") await renderQR(panel);
        else if (tab === "tax") await renderTax(panel);
        else if (tab === "reports") await renderReports(panel);
        else panel.innerHTML = "<p>No access</p>";
    }
    
    // ---------- POS with product search ----------
    async function renderPOS(container) {
        let cart = [];
        let globalDisc = 0;
        let waitNum = Math.floor(Math.random()*100)+1;
        let settings = await apiCall('get_settings', 'GET');
        let products = await apiCall('get_products', 'GET');
        let qrCodes = await apiCall('get_qr_codes', 'GET');
        let exchange = settings.exchange_rate;
        let taxRate = settings.tax_rate;
        
        function getShiftQR() {
            let day = new Date().getDay();
            let shift = (day===0||day===6) ? 'sat-sun' : 'mon-fri';
            return qrCodes.filter(q => q.shift === shift);
        }
        
        function renderProductButtons(filterText = "") {
            const prodDiv = document.getElementById("productList");
            if (!prodDiv) return;
            let filterLower = filterText.toLowerCase();
            let filtered = products.filter(p => p.name.toLowerCase().includes(filterLower) || p.category.toLowerCase().includes(filterLower));
            let cats = [...new Set(filtered.map(p => p.category))];
            let html = "";
            cats.forEach(cat => {
                html += `<h4>${cat}</h4>`;
                filtered.filter(p => p.category === cat).forEach(p => {
                    html += `<button class="addProd" data-id="${p.id}" data-name="${p.name}" data-price="${p.price}" data-desc="${p.description}">${p.name}<br/>$${p.price}</button>`;
                });
            });
            prodDiv.innerHTML = html;
            document.querySelectorAll(".addProd").forEach(btn => {
                btn.onclick = () => {
                    let id = parseInt(btn.dataset.id);
                    let name = btn.dataset.name;
                    let price = parseFloat(btn.dataset.price);
                    let existing = cart.find(i => i.id === id);
                    if (existing) existing.qty++;
                    else cart.push({id, name, price, desc: btn.dataset.desc, qty: 1, disc: 0});
                    refreshCartDisplay();
                };
            });
        }
        
        function refreshCartDisplay() {
            let subtotal = cart.reduce((s,i)=> s + i.price*i.qty*(1-i.disc/100),0);
            let tax = subtotal * taxRate/100;
            let total = subtotal + tax;
            let totalKHR = total * exchange;
            let cartHtml = `<div class="pos-cart"><h3>Cart</h3><table style="width:100%"><thead><td><th>Item</th><th>Qty</th><th>Disc%</th><th>Price</th><th>Total</th><th></th></tr></thead><tbody>`;
            cart.forEach((item,idx) => {
                let lineTotal = item.price * item.qty * (1 - item.disc/100);
                cartHtml += `<tr>
                    <td>${item.name}</td>
                    <td><input type="number" value="${item.qty}" min="1" class="qty" data-idx="${idx}" style="width:60px"></td>
                    <td><input type="number" value="${item.disc}" step="1" class="disc" data-idx="${idx}" style="width:60px"></td>
                    <td>$${item.price}</td>
                    <td>$${lineTotal.toFixed(2)}</td>
                    <td><button class="remove" data-idx="${idx}">X</button></td>
                </tr>`;
            });
            cartHtml += `</tbody></table>
            <div><strong>Subtotal:</strong> $${subtotal.toFixed(2)}</div>
            <div><strong>Tax (${taxRate}%):</strong> $${tax.toFixed(2)}</div>
            <div><strong>Total:</strong> $${total.toFixed(2)} / ${totalKHR.toFixed(0)} ៛</div>
            <label>Discount USD: <input type="number" id="globalDisc" value="${globalDisc}" step="0.5"></label><br/>
            <label>Cash USD: <input type="number" id="cashUSD" value="0" step="1"></label>
            <label>Cash KHR: <input type="number" id="cashKHR" value="0" step="100"></label>
            <div>Change: $<span id="change">0.00</span></div>
            <button id="cashBtn">💵 Pay Cash</button>
            <button id="clearBtn">Clear Cart</button>`;
            let qrList = getShiftQR();
            if (qrList.length) {
                cartHtml += `<div class="qr-section"><strong>QR Payment</strong><br/>`;
                qrList.forEach(q => cartHtml += `<img src="${q.base64_image}" width="80" onclick="window.open(this.src)">`);
                cartHtml += `<br/><button id="qrPayBtn">✅ Pay with QR</button></div>`;
            }
            cartHtml += `</div>`;
            document.getElementById("cartArea").innerHTML = cartHtml;
            
            document.querySelectorAll(".qty").forEach(inp => { inp.onchange = function() { cart[this.dataset.idx].qty = parseInt(this.value); refreshCartDisplay(); }; });
            document.querySelectorAll(".disc").forEach(inp => { inp.onchange = function() { cart[this.dataset.idx].disc = parseFloat(this.value); refreshCartDisplay(); }; });
            document.querySelectorAll(".remove").forEach(btn => { btn.onclick = function() { cart.splice(parseInt(this.dataset.idx),1); refreshCartDisplay(); }; });
            let gd = document.getElementById("globalDisc");
            if (gd) gd.onchange = function() { globalDisc = parseFloat(this.value)||0; refreshCartDisplay(); };
            let cashBtn = document.getElementById("cashBtn");
            if (cashBtn) cashBtn.onclick = () => finalize('cash');
            let qrBtn = document.getElementById("qrPayBtn");
            if (qrBtn) qrBtn.onclick = () => finalize('qr');
            let clearBtn = document.getElementById("clearBtn");
            if (clearBtn) clearBtn.onclick = () => { cart = []; globalDisc=0; refreshCartDisplay(); };
            let cashUSD = document.getElementById("cashUSD");
            let cashKHR = document.getElementById("cashKHR");
            let updateChange = function() {
                let final = total - globalDisc; if(final<0) final=0;
                let usd = parseFloat(document.getElementById("cashUSD")?.value||0);
                let khr = parseFloat(document.getElementById("cashKHR")?.value||0);
                let paid = usd + khr/exchange;
                let change = paid - final;
                if(change<0) change=0;
                let changeSpan = document.getElementById("change");
                if(changeSpan) changeSpan.innerText = change.toFixed(2);
            };
            if (cashUSD) cashUSD.oninput = updateChange;
            if (cashKHR) cashKHR.oninput = updateChange;
            updateChange();
        }
        
        async function finalize(method) {
            if(cart.length===0) return alert("Cart empty");
            let subtotal = cart.reduce((s,i)=> s + i.price*i.qty*(1-i.disc/100),0);
            let tax = subtotal * taxRate/100;
            let total = subtotal + tax;
            let finalTotal = total - globalDisc;
            if(finalTotal<0) finalTotal=0;
            let paidUSD=0, paidKHR=0, changeUSD=0, changeKHR=0;
            if(method === 'cash') {
                let cashUSD = parseFloat(document.getElementById("cashUSD")?.value||0);
                let cashKHR = parseFloat(document.getElementById("cashKHR")?.value||0);
                let paid = cashUSD + cashKHR/exchange;
                if(paid < finalTotal) { alert("Insufficient payment"); return; }
                paidUSD = cashUSD; paidKHR = cashKHR;
                changeUSD = paid - finalTotal;
                changeKHR = changeUSD * exchange;
            } else {
                paidUSD = finalTotal;
            }
            let saleData = {
                wait_number: waitNum,
                subtotal: subtotal,
                discount_global: globalDisc,
                tax_amount: tax,
                total_amount: finalTotal,
                paid_usd: paidUSD,
                paid_khr: paidKHR,
                change_usd: changeUSD,
                change_khr: changeKHR,
                payment_method: method,
                items: cart.map(i=>({ product_id: i.id, name: i.name, description: i.desc, qty: i.qty, price: i.price, disc: i.disc, total: i.price*i.qty*(1-i.disc/100) }))
            };
            let res = await apiCall('save_sale', 'POST', saleData);
            if(res.success) {
                let invoiceNumber = res.invoice_number;
                printReceipt({...saleData, invoice_number: invoiceNumber, cashierName: currentUser.username, date: new Date().toLocaleDateString(), time: new Date().toLocaleTimeString()});
                cart = []; globalDisc=0; refreshCartDisplay();
                alert("Sale saved! Invoice: " + invoiceNumber);
            } else alert("Error: "+res.error);
        }
        
        function printReceipt(sale) {
            let dateTime = sale.date && sale.time ? `${sale.date} ${sale.time}` : new Date().toLocaleString();
            let itemsHtml = "";
            sale.items.forEach(it => {
                itemsHtml += `<tr><td>${it.name}</td><td>${it.qty}</td><td>$${it.price.toFixed(2)}</td><td>${it.disc}%</td><td>$${it.total.toFixed(2)}</td></tr>`;
            });
            let totalQty = sale.items.reduce((sum, it) => sum + it.qty, 0);
            let paymentLine = sale.payment_method === "qr" ? "Payment: QR Code (Full amount)" : `Cash USD: $${sale.paid_usd.toFixed(2)}<br/>Cash KHR: ${sale.paid_khr.toFixed(0)} ៛<br/>Change USD: $${sale.change_usd.toFixed(2)}<br/>Change KHR: ${sale.change_khr.toFixed(0)} ៛`;
            const receiptHtml = `
                <div class="receipt-print" style="width:58mm; font-family:'Courier New', monospace; font-size:10px; margin:0 auto;">
                    <center><b>VATEY CAFE</b><br/>📞 088 555 6696<br/>ភូមិប្រហួត សង្កាត់រកាក្រៅ<br/>ក្រុងដូនកែវ ខេត្តតាកែវ</center>
                    <hr/><div>Cashier: ${sale.cashierName}</div>
                    <div>Date: ${dateTime}</div>
                    <div>Invoice: ${sale.invoice_number} Wait#: ${sale.wait_number}</div>
                    <hr/>
                    <table style="width:100%; font-size:9px;" cellpadding="2"><thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Disc%</th><th>Total</th></tr></thead><tbody>${itemsHtml}</tbody></table>
                    <hr/>
                    <div>Total Qty: ${totalQty}</div>
                    <div>Subtotal: $${sale.subtotal.toFixed(2)}</div>
                    <div>Discount: $${(sale.discount_global || 0).toFixed(2)}</div>
                    <div>Tax (${taxRate}%): $${sale.tax_amount.toFixed(2)}</div>
                    <div><b>TOTAL (VAT incl): $${sale.total_amount.toFixed(2)} / ${(sale.total_amount * exchange).toFixed(0)} ៛</b></div>
                    <div>${paymentLine}</div>
                    <hr/>
                    <center>សូមអញ្ជើញមកម្តងទៀត !<br/>សូមអរគុណ</center>
                </div>
            `;
            let win = window.open('', '_blank');
            win.document.write(`<html><head><title>Receipt</title><style>body{margin:0;padding:0;font-family:'Courier New', monospace;}</style></head><body>${receiptHtml}</body></html>`);
            win.document.close();
            win.print();
        }
        
        let html = `<div class="grid-2"><div><h3>Menu</h3><input type="text" id="productSearch" placeholder="🔍 Search products..."><div class="grid-3" id="productList"></div></div><div id="cartArea"></div></div><div>Wait #: <input id="waitNum" value="${waitNum}"></div>`;
        container.innerHTML = html;
        renderProductButtons("");
        document.getElementById("productSearch").addEventListener("keyup", function(e) { renderProductButtons(this.value); });
        document.getElementById("waitNum").onchange = (e) => waitNum = e.target.value;
        refreshCartDisplay();
    }
    
    // ---------- PRODUCTS MANAGER ----------
    async function renderProducts(container) {
        async function refresh() {
            let prods = await apiCall('get_products', 'GET');
            let html = `<div class="card"><h3>Products</h3><button id="addProductBtn">+ Add New Product</button><div class="product-list">`;
            prods.forEach(p => {
                html += `<div class="product-item"><strong>${escapeHtml(p.name)}</strong><br/>Category: ${escapeHtml(p.category)}<br/>Price: $${p.price}<br/><button class="editProductBtn" data-id="${p.id}">Edit</button> <button class="delProductBtn" data-id="${p.id}">Delete</button></div>`;
            });
            html += `</div></div>`;
            container.innerHTML = html;
            document.getElementById("addProductBtn").onclick = async () => {
                let name = prompt("Product name:"); if (!name) return;
                let cat = prompt("Category:", "Hot Drinks");
                let price = parseFloat(prompt("Price USD:")); if (isNaN(price)) return;
                let desc = prompt("Description:");
                let fd = new FormData(); fd.append('name', name); fd.append('category', cat); fd.append('price', price); fd.append('description', desc);
                let res = await apiCall('add_product', 'POST', fd);
                if (res.success) { alert("Product added"); refresh(); } else alert("Error");
            };
            document.querySelectorAll(".editProductBtn").forEach(btn => btn.onclick = async () => {
                let id = btn.dataset.id;
                let prod = prods.find(p => p.id == id);
                let name = prompt("New name:", prod.name); if (!name) return;
                let cat = prompt("New category:", prod.category);
                let price = parseFloat(prompt("New price:", prod.price)); if (isNaN(price)) return;
                let desc = prompt("New description:", prod.description);
                let fd = new FormData(); fd.append('id', id); fd.append('name', name); fd.append('category', cat); fd.append('price', price); fd.append('description', desc);
                let res = await apiCall('update_product', 'POST', fd);
                if (res.success) { alert("Updated"); refresh(); } else alert("Error");
            });
            document.querySelectorAll(".delProductBtn").forEach(btn => btn.onclick = async () => {
                if (!confirm("Delete this product?")) return;
                let fd = new FormData(); fd.append('id', btn.dataset.id);
                let res = await apiCall('delete_product', 'POST', fd);
                if (res.success) { alert("Deleted"); refresh(); } else alert("Error");
            });
        }
        refresh();
    }
    
    // ---------- USERS MANAGER ----------
    async function renderUsers(container) {
        async function refresh() {
            let users = await apiCall('get_users', 'GET');
            let html = `<div class="card"><h3>Users</h3><button id="addUserBtn">+ New User</button><div class="user-list">`;
            users.forEach(u => {
                html += `<div class="user-item"><strong>${escapeHtml(u.username)}</strong> (${u.role})<br/>Shift: <select data-id="${u.id}" class="shiftSelect"><option value="">No shift</option><option value="mon-fri" ${u.shift_type==='mon-fri'?'selected':''}>Mon-Fri</option><option value="sat-sun" ${u.shift_type==='sat-sun'?'selected':''}>Sat-Sun</option></select><br/><button class="chpwdBtn" data-id="${u.id}">Change Password</button> <button class="delUserBtn" data-id="${u.id}">Delete</button></div>`;
            });
            html += `</div></div>`;
            container.innerHTML = html;
            document.getElementById("addUserBtn").onclick = async () => {
                let uname = prompt("Username:"); if (!uname) return;
                let pwd = prompt("Password:"); if (!pwd) return;
                let role = prompt("Role (admin/menu_editor/seller):", "seller");
                let shift = (role === "admin") ? "" : prompt("Shift (mon-fri/sat-sun):", "mon-fri");
                let fd = new FormData(); fd.append('username', uname); fd.append('password', pwd); fd.append('role', role); fd.append('shift_type', shift);
                let res = await apiCall('add_user', 'POST', fd);
                if (res.success) { alert("User added"); refresh(); } else alert("Error");
            };
            document.querySelectorAll(".shiftSelect").forEach(sel => sel.onchange = async () => {
                let fd = new FormData(); fd.append('id', sel.dataset.id); fd.append('shift_type', sel.value);
                await apiCall('update_user_shift', 'POST', fd); alert("Shift updated");
            });
            document.querySelectorAll(".chpwdBtn").forEach(btn => btn.onclick = async () => {
                let newPwd = prompt("New password:"); if (!newPwd) return;
                let fd = new FormData(); fd.append('id', btn.dataset.id); fd.append('new_password', newPwd);
                let res = await apiCall('change_password', 'POST', fd);
                if (res.success) alert("Password changed"); else alert("Error");
            });
            document.querySelectorAll(".delUserBtn").forEach(btn => btn.onclick = async () => {
                if (!confirm("Delete this user?")) return;
                let fd = new FormData(); fd.append('id', btn.dataset.id);
                let res = await apiCall('delete_user', 'POST', fd);
                if (res.success) { alert("Deleted"); refresh(); } else alert(res.error || "Error");
            });
        }
        refresh();
    }
    
    // ---------- SHIFT SETTINGS ----------
    async function renderShifts(container) {
        let sets = await apiCall('get_settings', 'GET');
        container.innerHTML = `<div class="card"><h3>Shift Hours</h3><label>Mon-Fri: <input id="mfStart" value="${sets.shift_mon_fri_start}"> to <input id="mfEnd" value="${sets.shift_mon_fri_end}"></label><br/><label>Sat-Sun: <input id="ssStart" value="${sets.shift_sat_sun_start}"> to <input id="ssEnd" value="${sets.shift_sat_sun_end}"></label><br/><button id="saveShiftBtn">Save</button></div>`;
        document.getElementById("saveShiftBtn").onclick = async () => {
            let fd = new FormData(); fd.append('tax_rate', sets.tax_rate); fd.append('exchange_rate', sets.exchange_rate);
            fd.append('shift_mf_start', document.getElementById("mfStart").value); fd.append('shift_mf_end', document.getElementById("mfEnd").value);
            fd.append('shift_ss_start', document.getElementById("ssStart").value); fd.append('shift_ss_end', document.getElementById("ssEnd").value);
            let res = await apiCall('update_settings', 'POST', fd);
            if (res.success) alert("Shift times updated"); else alert("Error");
        };
    }
    
    // ---------- QR MANAGER ----------
    async function renderQR(container) {
        async function refresh() {
            let qrs = await apiCall('get_qr_codes', 'GET');
            let html = `<div class="card"><h3>QR Codes</h3><input type="file" id="qrFile" accept="image/*"><button id="uploadQrBtn">Upload QR</button><div class="qr-gallery">`;
            qrs.forEach(q => {
                html += `<div style="display:inline-block; margin:10px;"><img src="${q.base64_image}" width="80"/><br/><select data-id="${q.id}" class="qrShiftSelect"><option value="mon-fri" ${q.shift==='mon-fri'?'selected':''}>Mon-Fri</option><option value="sat-sun" ${q.shift==='sat-sun'?'selected':''}>Sat-Sun</option></select><button class="delQrBtn" data-id="${q.id}">X</button></div>`;
            });
            html += `</div></div>`;
            container.innerHTML = html;
            document.getElementById("uploadQrBtn").onclick = () => {
                let file = document.getElementById("qrFile").files[0];
                if (!file) { alert("Select an image"); return; }
                if (file.size > 5*1024*1024) { alert("Max 5MB"); return; }
                let reader = new FileReader();
                reader.onload = async (e) => {
                    let fd = new FormData(); fd.append('base64', e.target.result); fd.append('shift', 'mon-fri');
                    let res = await apiCall('add_qr_code', 'POST', fd);
                    if (res.success) { alert("QR uploaded"); refresh(); } else alert("Upload failed");
                };
                reader.readAsDataURL(file);
            };
            document.querySelectorAll(".qrShiftSelect").forEach(sel => sel.onchange = async () => {
                let fd = new FormData(); fd.append('id', sel.dataset.id); fd.append('shift', sel.value);
                await apiCall('update_qr_shift', 'POST', fd); alert("Shift updated");
            });
            document.querySelectorAll(".delQrBtn").forEach(btn => btn.onclick = async () => {
                if (!confirm("Delete QR?")) return;
                let fd = new FormData(); fd.append('id', btn.dataset.id);
                await apiCall('delete_qr_code', 'POST', fd); refresh();
            });
        }
        refresh();
    }
    
    // ---------- TAX & INVOICE RESET ----------
    async function renderTax(container) {
        let sets = await apiCall('get_settings', 'GET');
        let nextInvoice = parseInt(sets.last_invoice_number || 0) + 1;
        container.innerHTML = `<div class="card"><h3>Tax & Exchange Rate</h3><label>Tax %: <input id="taxRate" type="number" step="0.5" value="${sets.tax_rate}"></label><br/><label>Exchange Rate (1 USD to KHR): <input id="exRate" value="${sets.exchange_rate}"></label><br/><button id="saveTaxBtn">Save</button><hr/><h4>Invoice Number Control</h4><p>Current next invoice number: <strong>INV-${String(nextInvoice).padStart(3, '0')}</strong></p><button id="resetInvoiceBtn" style="background:#c0392b;">🔄 Reset Invoice to 001</button></div>`;
        document.getElementById("saveTaxBtn").onclick = async () => {
            let fd = new FormData(); fd.append('tax_rate', document.getElementById("taxRate").value); fd.append('exchange_rate', document.getElementById("exRate").value);
            fd.append('shift_mf_start', sets.shift_mon_fri_start); fd.append('shift_mf_end', sets.shift_mon_fri_end);
            fd.append('shift_ss_start', sets.shift_sat_sun_start); fd.append('shift_ss_end', sets.shift_sat_sun_end);
            let res = await apiCall('update_settings', 'POST', fd);
            if (res.success) alert("Saved"); else alert("Error");
        };
        document.getElementById("resetInvoiceBtn").onclick = async () => {
            if (!confirm("⚠️ Reset invoice number to 001? This will not delete existing invoices, but next sale will start from INV-001. Continue?")) return;
            let res = await apiCall('reset_invoice', 'POST');
            if (res.success) { alert(res.message); renderTax(container); } else alert("Reset failed");
        };
    }
    
    // ---------- REPORTS ----------
    async function renderReports(container) {
        let isAdmin = currentUser.role === 'admin';
        let isSeller = currentUser.role === 'seller';
        let filterHtml = '';
        let showMonthly = false;
        if (!isSeller) {
            filterHtml = `<label>Filter: <select id="filterSelect"><option value="all">All</option><option value="today">Today</option><option value="month">This Month</option></select></label>`;
            if (isAdmin) showMonthly = true;
        }
        let html = `<div class="card"><h3>Sales Report</h3>${filterHtml}<div class="summary-table"><h4>Daily Summary</h4><table id="dailyTable" width="100%"><thead><tr><th>Date</th><th>Hot ($)</th><th>Iced ($)</th><th>ក្រឡុក ($)</th><th>Total ($)</th><th>Total (៛)</th></tr></thead><tbody></tbody></table></div>${showMonthly ? `<div class="summary-table"><h4>Monthly Summary</h4><table id="monthlyTable" width="100%"><thead><tr><th>Month</th><th>Hot ($)</th><th>Iced ($)</th><th>ក្រឡុក ($)</th><th>Total ($)</th><th>Total (៛)</th></tr></thead><tbody></tbody></table></div>` : ''}<h4>Transaction Details</h4><table id="transTable" width="100%"><thead><tr><th>Invoice</th><th>Cashier</th><th>Date/Time</th><th>Items</th><th>Total ($)</th><th>Method</th></tr></thead><tbody></tbody></table></div>`;
        container.innerHTML = html;
        
        async function load() {
            try {
                let filter = document.getElementById("filterSelect")?.value || 'all';
                let sales = await apiCall('get_sales_report', 'GET', null, {filter});
                if (!sales.length) {
                    document.getElementById("dailyTable").querySelector("tbody").innerHTML = "<tr><td colspan='6'>No sales</td></tr>";
                    if (showMonthly) document.getElementById("monthlyTable").querySelector("tbody").innerHTML = "<tr><td colspan='6'>No data</td></tr>";
                    document.getElementById("transTable").querySelector("tbody").innerHTML = "<tr><td colspan='6'>No transactions</td></tr>";
                    return;
                }
                let settings = await apiCall('get_settings', 'GET');
                let exchange = parseFloat(settings.exchange_rate);
                let products = await apiCall('get_products', 'GET');
                function getCategory(name) { let p = products.find(p => p.name === name); return p ? p.category : ''; }
                let dailyMap = new Map();
                for (let sale of sales) {
                    let date = sale.sale_date;
                    if (!dailyMap.has(date)) dailyMap.set(date, { hot:0, iced:0, cocktail:0, total:0 });
                    let entry = dailyMap.get(date);
                    for (let item of sale.items) {
                        let cat = getCategory(item.name).toLowerCase();
                        let val = parseFloat(item.line_total);
                        if (cat.includes('hot')) entry.hot += val;
                        else if (cat.includes('iced')) entry.iced += val;
                        else if (cat.includes('ក្រឡុក') || cat.includes('cocktail') || cat.includes('shake')) entry.cocktail += val;
                        entry.total += val;
                    }
                }
                let dailyRows = "";
                for (let [date, d] of dailyMap.entries()) {
                    dailyRows += `<tr><td>${date}</td><td>$${d.hot.toFixed(2)}</td><td>$${d.iced.toFixed(2)}</td><td>$${d.cocktail.toFixed(2)}</td><td>$${d.total.toFixed(2)}</td><td>${(d.total*exchange).toFixed(0)} ៛</td></tr>`;
                }
                document.getElementById("dailyTable").querySelector("tbody").innerHTML = dailyRows || "<tr><td colspan='6'>No sales</td></tr>";
                if (showMonthly) {
                    let monthlyMap = new Map();
                    for (let sale of sales) {
                        let [year, month] = sale.sale_date.split('-');
                        let key = `${month}/${year}`;
                        if (!monthlyMap.has(key)) monthlyMap.set(key, { hot:0, iced:0, cocktail:0, total:0 });
                        let entry = monthlyMap.get(key);
                        for (let item of sale.items) {
                            let cat = getCategory(item.name).toLowerCase();
                            let val = parseFloat(item.line_total);
                            if (cat.includes('hot')) entry.hot += val;
                            else if (cat.includes('iced')) entry.iced += val;
                            else if (cat.includes('ក្រឡុក') || cat.includes('cocktail') || cat.includes('shake')) entry.cocktail += val;
                            entry.total += val;
                        }
                    }
                    let monthlyRows = "";
                    for (let [key, m] of monthlyMap.entries()) {
                        monthlyRows += `<tr><td>${key}</td><td>$${m.hot.toFixed(2)}</td><td>$${m.iced.toFixed(2)}</td><td>$${m.cocktail.toFixed(2)}</td><td>$${m.total.toFixed(2)}</td><td>${(m.total*exchange).toFixed(0)} ៛</td></tr>`;
                    }
                    document.getElementById("monthlyTable").querySelector("tbody").innerHTML = monthlyRows || "<tr><td colspan='6'>No data</td></tr>";
                }
                let transRows = "";
                for (let sale of sales) {
                    let itemsList = sale.items.map(i => `${i.name} x${i.quantity}`).join(", ");
                    transRows += `<tr><td>${sale.invoice_number}</td><td>${sale.cashier_name}</td><td>${sale.sale_date} ${sale.sale_time}</td><td>${itemsList}</td><td>$${parseFloat(sale.total_amount).toFixed(2)}</td><td>${sale.payment_method}</td></tr>`;
                }
                document.getElementById("transTable").querySelector("tbody").innerHTML = transRows || "<tr><td colspan='6'>No transactions</td></tr>";
            } catch (err) { console.error(err); alert("Error loading report: " + err.message); }
        }
        load();
        if (!isSeller && document.getElementById("filterSelect")) document.getElementById("filterSelect").onchange = load;
    }
    
    function escapeHtml(str) { if (!str) return ''; return str.replace(/[&<>]/g, function(m) { if (m === '&') return '&amp;'; if (m === '<') return '&lt;'; if (m === '>') return '&gt;'; return m; }); }
    checkSession();
</script>
</body>
</html>