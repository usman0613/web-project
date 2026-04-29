<?php
session_start();
include 'includes/db_connect.php';
include 'includes/config.php';

$debug_info = '';

// Check admin table structure
$debug_info .= "=== ADMIN TABLE STRUCTURE ===\n";
$result = $conn->query("DESCRIBE admin");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $debug_info .= $row['Field'] . " (" . $row['Type'] . ")\n";
    }
} else {
    $debug_info .= "Error getting table structure: " . $conn->error . "\n";
}

$debug_info .= "\n=== ADMIN ACCOUNTS IN DATABASE ===\n";
$result = $conn->query("SELECT * FROM admin");
if ($result) {
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $debug_info .= "ID: " . $row['admin_id'] . "\n";
            $debug_info .= "Username: " . $row['username'] . "\n";
            $debug_info .= "Password: " . $row['password'] . "\n";
            $debug_info .= "---\n";
        }
    } else {
        $debug_info .= "No admin accounts found!\n";
    }
} else {
    $debug_info .= "Error querying admin table: " . $conn->error . "\n";
}

// Try to manually create admin if not exists
$debug_info .= "\n=== CREATING/UPDATING ADMIN ===\n";
$username = 'admin';
$password = '1234';

// First try UPDATE
$update_sql = "UPDATE admin SET password = ? WHERE username = ?";
$update_stmt = $conn->prepare($update_sql);

if ($update_stmt) {
    $update_stmt->bind_param("ss", $password, $username);
    $update_stmt->execute();
    $affected = $update_stmt->affected_rows;
    $debug_info .= "UPDATE attempted. Rows affected: $affected\n";
    $update_stmt->close();
    
    if ($affected == 0) {
        // No rows updated, try INSERT
        $debug_info .= "No existing admin found, attempting INSERT...\n";
        $insert_sql = "INSERT INTO admin (username, password) VALUES (?, ?)";
        $insert_stmt = $conn->prepare($insert_sql);
        
        if ($insert_stmt) {
            $insert_stmt->bind_param("ss", $username, $password);
            if ($insert_stmt->execute()) {
                $debug_info .= "✅ Admin inserted successfully (ID: " . $conn->insert_id . ")\n";
            } else {
                $debug_info .= "❌ INSERT failed: " . $insert_stmt->error . "\n";
            }
            $insert_stmt->close();
        } else {
            $debug_info .= "❌ Prepare failed: " . $conn->error . "\n";
        }
    } else {
        $debug_info .= "✅ Admin password updated successfully\n";
    }
} else {
    $debug_info .= "❌ Prepare failed: " . $conn->error . "\n";
}

$debug_info .= "\n=== VERIFYING LOGIN ===\n";
$sql = "SELECT admin_id, password FROM admin WHERE username = ?";
$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $debug_info .= "✅ Admin found in database!\n";
        $debug_info .= "Stored password: " . $row['password'] . "\n";
        $debug_info .= "Input password: $password\n";
        
        if ($row['password'] === $password) {
            $debug_info .= "✅ PASSWORD MATCHES!\n";
        } else {
            $debug_info .= "❌ PASSWORD MISMATCH\n";
        }
    } else {
        $debug_info .= "❌ Admin NOT found in database\n";
    }
    $stmt->close();
} else {
    $debug_info .= "❌ Prepare failed: " . $conn->error . "\n";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Debug - Grocery Shop</title>
    <style>
        body {
            font-family: monospace;
            background-color: #f4f4f4;
            padding: 20px;
        }
        .debug-container {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            max-width: 800px;
            margin: 0 auto;
        }
        pre {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 4px;
            border-left: 4px solid #4CAF50;
            overflow-x: auto;
        }
        a {
            display: inline-block;
            margin-top: 20px;
            padding: 10px 20px;
            background-color: #4CAF50;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="debug-container">
        <h1>🔧 Admin Debug Information</h1>
        <pre><?php echo htmlspecialchars($debug_info); ?></pre>
        <a href="admin/index.php">Try Login →</a>
    </div>
</body>
</html>
