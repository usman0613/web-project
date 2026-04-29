<?php
session_start();
include 'includes/db_connect.php';
include 'includes/config.php';
include 'includes/header.php';

$error_message = '';
$success_message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // CSRF Token Validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error_message = "❌ Security token validation failed. Please try again.";
    } else {
        // Validate inputs with filter_input()
        $name = sanitizeInput($_POST['name'] ?? '');
        $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
        $password = sanitizeInput($_POST['password'] ?? '');

        // Comprehensive validation checks
        $errors = [];
        if (empty($name) || strlen($name) < 2) {
            $errors[] = "Name must be at least 2 characters.";
        }
        if ($email === false) {
            $errors[] = "Please enter a valid email address.";
        }
        if (empty($password)) {
            $errors[] = "Password is required.";
        } elseif (strlen($password) < 6) {
            $errors[] = "Password must be at least 6 characters.";
        } elseif (strlen($password) > 128) {
            $errors[] = "Password is too long.";
        }
        
        if (!empty($errors)) {
            $error_message = "❌ " . implode(" | ", $errors);
        } else {
            // Check if email already exists
            $check_email_sql = "SELECT id FROM users WHERE email = ?";
            $stmt_check = $conn->prepare($check_email_sql);
        
        if ($stmt_check === false) {
            $error_message = "❌ Database error: " . $conn->error;
        } else {
            $stmt_check->bind_param("s", $email);
            $stmt_check->execute();
            $result = $stmt_check->get_result();

            if ($result->num_rows > 0) {
                $error_message = "❌ This email is already registered. Please log in or use a different email.";
            } else {
                // Hash the password
                $hashed_password = hashPassword($password);
                
                $insert_sql = "INSERT INTO users (name, email, password) VALUES (?, ?, ?)";
                $stmt_insert = $conn->prepare($insert_sql);
                
                if ($stmt_insert === false) {
                    $error_message = "❌ Database error: " . $conn->error;
                } else {
                    $stmt_insert->bind_param("sss", $name, $email, $hashed_password);

                    if ($stmt_insert->execute()) {
                        $success_message = "✅ Registration successful! You can now log in.";
                    } else {
                        $error_message = "❌ Error: " . $stmt_insert->error;
                    }
                    
                    $stmt_insert->close();
                }
            }
            $stmt_check->close();
        }
    }
    }
}
?>

<div class="form-container">
    <h2>User Registration</h2>
    
    <?php if ($error_message): ?>
        <p class="message error"><?php echo $error_message; ?></p>
    <?php endif; ?>
    
    <?php if ($success_message): ?>
        <p class="message success"><?php echo $success_message; ?></p>
        <p><a href="login.php">Click here</a> to go to the login page.</p>
    <?php endif; ?>

    <form action="register.php" method="POST" autocomplete="off">
        <!-- CSRF Token for security -->
        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
        
        <label for="name">Full Name:</label>
        <input type="text" id="name" name="name" placeholder="Enter your full name" required>

        <label for="email">Email Address:</label>
        <input type="email" id="email" name="email" placeholder="Enter your email" required>

        <label for="password">Password:</label>
        <input type="password" id="password" name="password" placeholder="Minimum 6 characters" required>
        <small>Password must be at least 6 characters long.</small>

        <button type="submit">Register Now</button>
    </form>
    <p style="text-align: center; margin-top: 15px;">Already have an account? <a href="login.php">Login Here</a></p>
</div>

<?php 
include 'includes/footer.php';
$conn->close();
?>