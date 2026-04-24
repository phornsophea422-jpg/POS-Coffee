<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = 'localhost';
$dbname = 'vatey_cafe11';
$user = 'root';
$pass = '';

echo "<h1>🔍 Database Diagnostic Tool</h1>";

// 1. Test MySQL connection
try {
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "<p style='color:green'>✅ Connected to MySQL successfully.</p>";
} catch (PDOException $e) {
    die("<p style='color:red'>❌ MySQL connection failed: " . $e->getMessage() . "</p>");
}

// 2. Check if database exists
$stmt = $pdo->query("SHOW DATABASES LIKE '$dbname'");
if ($stmt->rowCount() == 0) {
    echo "<p style='color:red'>❌ Database '$dbname' does not exist.</p>";
    echo "<p>Creating database now...</p>";
    $pdo->exec("CREATE DATABASE `$dbname`");
    echo "<p style='color:green'>✅ Database created.</p>";
}
$pdo->exec("USE `$dbname`");
echo "<p style='color:green'>✅ Using database '$dbname'.</p>";

// 3. Check if users table exists and show its content
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('users', $tables)) {
    echo "<p style='color:red'>❌ 'users' table does not exist.</p>";
    echo "<p>Creating tables and default users...</p>";
    
    // Create users table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            role ENUM('admin','menu_editor','seller') NOT NULL DEFAULT 'seller',
            shift_type ENUM('mon-fri','sat-sun') DEFAULT NULL
        )
    ");
    
    // Insert default users
    $pdo->exec("
        INSERT IGNORE INTO users (username, password, role, shift_type) VALUES
        ('admin', MD5('admin123'), 'admin', NULL),
        ('sokha', MD5('seller123'), 'seller', 'mon-fri'),
        ('dara', MD5('editor123'), 'menu_editor', 'sat-sun')
    ");
    echo "<p style='color:green'>✅ Users table and default users created.</p>";
} else {
    echo "<p style='color:green'>✅ 'users' table exists.</p>";
}

// 4. Show all users
$users = $pdo->query("SELECT id, username, password, role, shift_type FROM users")->fetchAll(PDO::FETCH_ASSOC);
echo "<h2>📋 Current Users in Database:</h2>";
echo "<table border='1' cellpadding='5'><tr><th>ID</th><th>Username</th><th>Password (MD5 hash)</th><th>Role</th><th>Shift</th></tr>";
foreach ($users as $u) {
    echo "<tr>
            <td>{$u['id']}</td>
            <td>{$u['username']}</td>
            <td>{$u['password']}</td>
            <td>{$u['role']}</td>
            <td>{$u['shift_type']}</td>
          </tr>";
}
echo "</table>";

// 5. Test login with admin/admin123
echo "<h2>🔐 Login Test</h2>";
$testUsername = 'admin';
$testPassword = 'admin123';
$hashed = md5($testPassword);
$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
$stmt->execute([$testUsername, $hashed]);
if ($stmt->fetch()) {
    echo "<p style='color:green'>✅ Login with '$testUsername' / '$testPassword' SUCCESSFUL.</p>";
} else {
    echo "<p style='color:red'>❌ Login with '$testUsername' / '$testPassword' FAILED.</p>";
    echo "<p>Possible reasons: wrong password hash or user missing.</p>";
}

// 6. Simple login form for you to test manually
echo "<hr>";
echo "<h2>📝 Manual Login Test</h2>";
echo "<form method='post'>
        <input type='text' name='username' placeholder='Username' required>
        <input type='password' name='password' placeholder='Password' required>
        <button type='submit'>Test Login</button>
      </form>";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'];
    $password = md5($_POST['password']);
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
    $stmt->execute([$username, $password]);
    if ($stmt->fetch()) {
        echo "<p style='color:green'>✅ Login SUCCESSFUL for '$username'!</p>";
    } else {
        echo "<p style='color:red'>❌ Login FAILED for '$username'. Wrong username or password.</p>";
    }
}
?>