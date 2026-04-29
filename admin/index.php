<?php
session_start(); 
include '../includes/db_connect.php';
include '../includes/config.php';
$error_message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = sanitizeInput($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error_message = "❌ Please enter both username and password.";
        } else {
            $sql = "SELECT admin_id, password FROM admin WHERE username = ?";
            $stmt = $conn->prepare($sql);
            
            if ($stmt === false) {
                 $error_message = "❌ Database error: " . $conn->error;
            } else {
                $stmt->bind_param("s", $username);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows === 1) {
                    $row = $result->fetch_assoc();
                    $stored_password = trim($row['password']);
                    $input_password = trim($password);
                    
                    // Check password: support both plain text and hashed
                    $password_valid = false;
                    
                    // If stored password looks like a bcrypt hash (starts with $2), use password_verify
                    if (strpos($stored_password, '$2') === 0) {
                        $password_valid = password_verify($input_password, $stored_password);
                    } else {
                        // Otherwise, it's plain text - direct comparison
                        $password_valid = ($input_password === $stored_password);
                    }
                    
                    if ($password_valid) {
                        // Regenerate session ID to prevent session fixation attacks
                        session_regenerate_id(true);
                        
                        // Now set session variables with the new session ID
                        $_SESSION['admin_logged_in'] = TRUE;
                        $_SESSION['admin_id'] = $row['admin_id'];
                        $_SESSION['admin_username'] = $username;
                        
                        // If password is plain text, upgrade to bcrypt
                        if (strpos($stored_password, '$2') !== 0 && $input_password === $stored_password) {
                            $hashed_pwd = hashPassword($input_password);
                            $update_sql = "UPDATE admin SET password = ? WHERE admin_id = ?";
                            $update_stmt = $conn->prepare($update_sql);
                            if ($update_stmt) {
                                $update_stmt->bind_param("si", $hashed_pwd, $row['admin_id']);
                                $update_stmt->execute();
                                $update_stmt->close();
                            }
                        }
                        
                        logActivity($row['admin_id'], 'ADMIN_LOGIN', 'Admin logged in successfully');
                        
                        secureRedirect('dashboard.php');
                    } else {
                        $error_message = "❌ Incorrect username or password.";
                        logActivity(null, 'ADMIN_LOGIN_FAILED', 'Failed login attempt for admin: ' . $username);
                    }
                } else {
                    $error_message = "❌ Incorrect username or password.";
                    logActivity(null, 'ADMIN_LOGIN_FAILED', 'Failed login attempt for non-existent admin: ' . $username);
                }

                $stmt->close();
            }
        }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Login - Grocery Shop</title>
    <link rel="stylesheet" href="../assets/css/style.css"> 
</head>
<body class="admin-login-body">

<div class="form-container">
    <h2>🔑 Admin Login</h2>
    
    <?php if ($error_message): ?>
        <p class="message error"><?php echo $error_message; ?></p>
    <?php endif; ?>

    <form action="index.php" method="POST" autocomplete="off">
        <label for="username">Username:</label>
        <input type="text" id="username" name="username" placeholder="Enter admin username" required>

        <label for="password">Password:</label>
        <input type="password" id="password" name="password" placeholder="Enter admin password" required>

        <button type="submit">Login</button>
    </form>
    <p style="text-align: center; margin-top: 15px;"><a href="../index.php">Go to Home Page</a></p>
</div>

</body>
</html>
<?php 
$conn->close();
?>