<?php
// Admin Account Setup Script
session_start();
include 'includes/db_connect.php';
include 'includes/config.php';

$message = '';

// Check if already set up
if ($_SERVER["REQUEST_METHOD"] == "GET" && isset($_GET['setup'])) {
    $username = 'admin';
    $password = '1234';
    
    // Try to update existing admin
    $update_sql = "UPDATE admin SET password = ? WHERE username = ?";
    $update_stmt = $conn->prepare($update_sql);
    
    if ($update_stmt) {
        $update_stmt->bind_param("ss", $password, $username);
        $update_stmt->execute();
        $affected_rows = $update_stmt->affected_rows;
        $update_stmt->close();
        
        if ($affected_rows > 0) {
            $message = "✅ Admin account updated successfully!\n";
            $message .= "Username: $username\n";
            $message .= "Password: $password\n";
            $message .= "\nLogin at: http://localhost/grocery_db/admin/index.php";
        } else {
            // No existing admin, insert new one
            $insert_sql = "INSERT INTO admin (username, password) VALUES (?, ?)";
            $insert_stmt = $conn->prepare($insert_sql);
            
            if ($insert_stmt) {
                $insert_stmt->bind_param("ss", $username, $password);
                if ($insert_stmt->execute()) {
                    $message = "✅ Admin account created successfully!\n";
                    $message .= "Username: $username\n";
                    $message .= "Password: $password\n";
                    $message .= "\nLogin at: http://localhost/grocery_db/admin/index.php";
                } else {
                    $message = "❌ Error: " . $insert_stmt->error;
                }
                $insert_stmt->close();
            }
        }
    } else {
        $message = "❌ Database error: " . $conn->error;
    }
    
    $conn->close();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Admin Setup - Grocery Shop</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                background-color: #f4f4f4;
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100vh;
                margin: 0;
            }
            .setup-container {
                background: white;
                padding: 40px;
                border-radius: 8px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.1);
                text-align: center;
                max-width: 500px;
            }
            .setup-container h1 {
                color: #4CAF50;
                margin-bottom: 20px;
            }
            .setup-container pre {
                background: #f9f9f9;
                padding: 20px;
                border-radius: 4px;
                border-left: 4px solid #4CAF50;
                text-align: left;
                font-size: 1.1em;
                line-height: 1.6;
            }
            .setup-container a {
                display: inline-block;
                margin-top: 20px;
                padding: 10px 20px;
                background-color: #4CAF50;
                color: white;
                text-decoration: none;
                border-radius: 4px;
                font-weight: bold;
            }
            .setup-container a:hover {
                background-color: #45a049;
            }
        </style>
    </head>
    <body>
        <div class="setup-container">
            <h1>🔐 Admin Setup Complete</h1>
            <pre><?php echo $message; ?></pre>
            <a href="admin/index.php">Go to Admin Login →</a>
        </div>
    </body>
    </html>
    <?php
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Setup - Grocery Shop</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }
        .setup-container {
            background: white;
            padding: 40px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            text-align: center;
            max-width: 500px;
        }
        .setup-container h1 {
            color: #4CAF50;
            margin-bottom: 20px;
        }
        .setup-container p {
            color: #666;
            margin-bottom: 30px;
            font-size: 1.1em;
            line-height: 1.6;
        }
        .setup-container button {
            padding: 12px 30px;
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            font-size: 1.1em;
            transition: background-color 0.3s;
        }
        .setup-container button:hover {
            background-color: #45a049;
        }
        .info {
            background: #e8f5e9;
            padding: 15px;
            border-radius: 4px;
            border-left: 4px solid #4CAF50;
            text-align: left;
            margin: 20px 0;
        }
        .info strong {
            color: #2e7d32;
        }
    </style>
</head>
<body>
    <div class="setup-container">
        <h1>🔧 Admin Account Setup</h1>
        
        <p>Click the button below to create/update admin credentials:</p>
        
        <div class="info">
            <strong>Username:</strong> admin<br>
            <strong>Password:</strong> 1234
        </div>
        
        <form method="GET">
            <button type="submit" name="setup" value="1">Create Admin Account</button>
        </form>
        
        <p style="margin-top: 30px; color: #999; font-size: 0.9em;">
            After setup, login at: <a href="admin/index.php" style="color: #4CAF50;">admin/index.php</a>
        </p>
    </div>
</body>
</html>
