<?php
session_start();
include 'includes/db_connect.php';

$message = '';

// Delete all admin accounts first
$delete_sql = "DELETE FROM admin WHERE username = 'admin'";
if ($conn->query($delete_sql)) {
    $message .= "✅ Removed duplicate admin accounts\n";
} else {
    $message .= "❌ Error removing duplicates: " . $conn->error . "\n";
}

// Create fresh admin account
$username = 'admin';
$password = '1234';  // plain text - will be shown to user

$insert_sql = "INSERT INTO admin (username, password) VALUES (?, ?)";
$insert_stmt = $conn->prepare($insert_sql);

if ($insert_stmt) {
    $insert_stmt->bind_param("ss", $username, $password);
    if ($insert_stmt->execute()) {
        $message .= "✅ Fresh admin account created!\n";
        $message .= "Username: admin\n";
        $message .= "Password: 1234\n";
    } else {
        $message .= "❌ Insert failed: " . $insert_stmt->error . "\n";
    }
    $insert_stmt->close();
} else {
    $message .= "❌ Prepare failed: " . $conn->error . "\n";
}

// Verify
$verify_sql = "SELECT * FROM admin WHERE username = 'admin'";
$result = $conn->query($verify_sql);
$message .= "\nAccounts in database: " . $result->num_rows . "\n";

$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: monospace; padding: 20px; background: #f4f4f4; }
        pre { background: white; padding: 20px; border-radius: 8px; }
        a { display: inline-block; margin-top: 20px; padding: 10px 20px; background: #4CAF50; color: white; text-decoration: none; border-radius: 4px; }
    </style>
</head>
<body>
    <h2>🧹 Admin Cleanup Complete</h2>
    <pre><?php echo htmlspecialchars($message); ?></pre>
    <a href="admin/index.php">Go to Admin Login →</a>
</body>
</html>
