<?php
session_start();
include 'includes/db_connect.php';
include 'includes/config.php';
include 'includes/header.php';

$error_message = '';

if (isset($_SESSION['user_id'])) {
    secureRedirect('index.php');
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error_message = "❌ Security validation failed. Please try again.";
    } else {
        $email = sanitizeInput($_POST['email']);
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error_message = "❌ Please enter both email and password.";
        } else {
            $sql = "SELECT id, name, password FROM users WHERE email = ?";
            $stmt = $conn->prepare($sql);
            
            if ($stmt === false) {
                 $error_message = "❌ Database error: " . $conn->error;
            } else {
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows === 1) {
                    $row = $result->fetch_assoc();
                    
                    // Use password_verify for hashed passwords (fallback for plain text for existing accounts)
                    if (verifyPassword($password, $row['password']) || $password === $row['password']) {
                        // Regenerate session ID to prevent session fixation attacks
                        session_regenerate_id(true);
                        
                        // Now set session variables with the new session ID
                        $_SESSION['user_logged_in'] = TRUE;
                        $_SESSION['user_id'] = $row['id'];
                        $_SESSION['user_name'] = $row['name'];
                        
                        // If password is plain text (not hashed), upgrade to hashed version
                        if ($password === $row['password']) {
                            $hashed_pwd = hashPassword($password);
                            $update_sql = "UPDATE users SET password = ? WHERE id = ?";
                            $update_stmt = $conn->prepare($update_sql);
                            if ($update_stmt) {
                                $update_stmt->bind_param("si", $hashed_pwd, $row['id']);
                                $update_stmt->execute();
                                $update_stmt->close();
                            }
                        }
                        
                        // Log activity
                        logActivity($row['id'], 'USER_LOGIN', 'User logged in successfully');
                        
                        secureRedirect('index.php');
                    } else {
                        $error_message = "❌ Incorrect email or password.";
                        logActivity(null, 'LOGIN_FAILED', 'Failed login attempt for email: ' . $email);
                    }
                } else {
                    $error_message = "❌ Incorrect email or password.";
                    logActivity(null, 'LOGIN_FAILED', 'Failed login attempt for non-existent email: ' . $email);
                }

                $stmt->close();
            }
        }
    }
}
?>

<div class="form-container">
    <h2>User Login</h2>
    
    <?php if ($error_message): ?>
        <p class="message error"><?php echo $error_message; ?></p>
    <?php endif; ?>

    <form action="login.php" method="POST" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
        
        <label for="email">Email Address:</label>
        <input type="email" id="email" name="email" placeholder="Enter your email" required>

        <label for="password">Password:</label>
        <input type="password" id="password" name="password" placeholder="Enter your password" required>

        <button type="submit">Login</button>
    </form>
    <p style="text-align: center; margin-top: 15px;">New User? <a href="register.php">Register Here</a></p>
</div>

<?php 
include 'includes/footer.php';
$conn->close();
?>