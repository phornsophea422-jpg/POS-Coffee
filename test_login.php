<?php
session_start();
$host = 'localhost';
$dbname = 'vatey_cafe11';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
} catch (PDOException $e) {
    die("DB connection failed: " . $e->getMessage());
}

// Create tables and default users if they don't exist
$pdo->exec("
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin','menu_editor','seller') NOT NULL DEFAULT 'seller',
        shift_type ENUM('mon-fri','sat-sun') DEFAULT NULL
    );
");
$stmt = $pdo->query("SELECT COUNT(*) FROM users");
if ($stmt->fetchColumn() == 0) {
    $pdo->exec("
        INSERT INTO users (username, password, role, shift_type) VALUES
        ('admin', MD5('admin123'), 'admin', NULL),
        ('sokha', MD5('seller123'), 'seller', 'mon-fri'),
        ('dara', MD5('editor123'), 'menu_editor', 'sat-sun')
    ");
    echo "✅ Default users created.<br>";
}

// Handle login form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'];
    $password = md5($_POST['password']);
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
    $stmt->execute([$username, $password]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $_SESSION['user'] = $user;
        echo "<h2>✅ Login successful! Welcome, {$user['username']} ({$user['role']})</h2>";
        echo '<a href="test_login.php">Back to login page</a>';
        exit;
    } else {
        $error = "Invalid username or password";
    }
}
?>
<!DOCTYPE html>
<html>
<head><title>Test Login</title></head>
<body>
    <h2>Test Login to vatey_cafe11</h2>
    <?php if (isset($error)) echo "<p style='color:red'>$error</p>"; ?>
    <form method="post">
        <input type="text" name="username" placeholder="Username" required><br>
        <input type="password" name="password" placeholder="Password" required><br>
        <button type="submit">Login</button>
    </form>
    <hr>
    <p>Default credentials: admin / admin123 &nbsp;|&nbsp; sokha / seller123 &nbsp;|&nbsp; dara / editor123</p>
</body>
</html>