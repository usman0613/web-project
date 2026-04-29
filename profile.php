<?php
/**
 * User Profile Management Page
 * Allows logged-in users to view and update their profile information.
 * 
 * Security Features:
 * - Session-based authentication
 * - CSRF token validation
 * - Input validation and sanitization
 * - Password hashing with bcrypt
 * - Prepared statements for SQL queries
 * - Output escaping for XSS prevention
 */

session_start();
require_once 'includes/db_connect.php';
require_once 'includes/config.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = ''; // 'success' or 'error'
$current_name = '';
$current_email = '';

// Fetch current user information
$stmt = $conn->prepare("SELECT name, email FROM users WHERE id = ?");
if ($stmt === false) {
    $message = "❌ Database error: " . $conn->error;
    $message_type = 'error';
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user_data = $result->fetch_assoc();
        $current_name = $user_data['name'];
        $current_email = $user_data['email'];
    }
    $stmt->close();
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token FIRST
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $message = "❌ Security validation failed. Please try again.";
        $message_type = 'error';
    } else {
        // Validate and sanitize input
        $new_name = sanitizeInput($_POST['name'] ?? '');
        $new_email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
        $new_password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        $errors = [];
        
        // Validation checks
        if (empty($new_name)) {
            $errors[] = "Name is required.";
        }
        
        if ($new_email === false) {
            $errors[] = "Valid email address is required.";
        }
        
        // Only check password if user is changing it
        if (!empty($new_password)) {
            if (strlen($new_password) < 6) {
                $errors[] = "New password must be at least 6 characters long.";
            }
            
            if ($new_password !== $confirm_password) {
                $errors[] = "Passwords do not match.";
            }
        }
        
        // Check if new email is already taken (by another user)
        if ($new_email !== $current_email) {
            $stmt_check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            if ($stmt_check) {
                $stmt_check->bind_param("si", $new_email, $user_id);
                $stmt_check->execute();
                $check_result = $stmt_check->get_result();
                
                if ($check_result->num_rows > 0) {
                    $errors[] = "This email is already registered.";
                }
                $stmt_check->close();
            }
        }
        
        // If validation passed, update the profile
        if (empty($errors)) {
            if (!empty($new_password)) {
                // Update name, email, and password
                $hashed_password = hashPassword($new_password);
                $stmt_update = $conn->prepare("UPDATE users SET name = ?, email = ?, password = ? WHERE id = ?");
                
                if ($stmt_update === false) {
                    $message = "❌ Database error: " . $conn->error;
                    $message_type = 'error';
                } else {
                    $stmt_update->bind_param("sssi", $new_name, $new_email, $hashed_password, $user_id);
                    
                    if ($stmt_update->execute()) {
                        // Update session variables
                        $_SESSION['user_name'] = $new_name;
                        
                        $message = "✅ Profile updated successfully! Password changed.";
                        $message_type = 'success';
                        $current_name = $new_name;
                        $current_email = $new_email;
                    } else {
                        $message = "❌ Error updating profile: " . $stmt_update->error;
                        $message_type = 'error';
                    }
                    $stmt_update->close();
                }
            } else {
                // Update name and email only (no password change)
                $stmt_update = $conn->prepare("UPDATE users SET name = ?, email = ? WHERE id = ?");
                
                if ($stmt_update === false) {
                    $message = "❌ Database error: " . $conn->error;
                    $message_type = 'error';
                } else {
                    $stmt_update->bind_param("ssi", $new_name, $new_email, $user_id);
                    
                    if ($stmt_update->execute()) {
                        // Update session variables
                        $_SESSION['user_name'] = $new_name;
                        
                        $message = "✅ Profile updated successfully!";
                        $message_type = 'success';
                        $current_name = $new_name;
                        $current_email = $new_email;
                    } else {
                        $message = "❌ Error updating profile: " . $stmt_update->error;
                        $message_type = 'error';
                    }
                    $stmt_update->close();
                }
            }
        } else {
            // Display all validation errors
            $message = implode("<br>", $errors);
            $message_type = 'error';
        }
    }
}

include 'includes/header.php';
?>

<div class="profile-container" style="max-width: 600px; margin: 40px auto; padding: 20px;">
    <h2>👤 My Profile</h2>
    
    <?php if ($message): ?>
        <div class="message <?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>
    
    <div class="card" style="background: white; padding: 30px; border-radius: 5px; box-shadow: 0 2px 5px rgba(0,0,0,0.1);">
        <form method="post" class="profile-form">
            <!-- Full Name -->
            <div class="form-group" style="margin-bottom: 20px;">
                <label for="name" style="display: block; font-weight: bold; margin-bottom: 5px;">Full Name:</label>
                <input type="text" id="name" name="name" 
                       value="<?php echo htmlspecialchars($current_name); ?>" 
                       required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px;">
            </div>
            
            <!-- Email -->
            <div class="form-group" style="margin-bottom: 20px;">
                <label for="email" style="display: block; font-weight: bold; margin-bottom: 5px;">Email Address:</label>
                <input type="email" id="email" name="email" 
                       value="<?php echo htmlspecialchars($current_email); ?>" 
                       required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px;">
            </div>
            
            <!-- New Password (Optional) -->
            <div class="form-group" style="margin-bottom: 20px;">
                <label for="password" style="display: block; font-weight: bold; margin-bottom: 5px;">New Password (leave blank to keep current):</label>
                <input type="password" id="password" name="password" 
                       placeholder="Enter new password (min 6 characters)" 
                       style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px;">
                <small style="color: #666; display: block; margin-top: 5px;">Only enter if you want to change your password.</small>
            </div>
            
            <!-- Confirm Password (Optional) -->
            <div class="form-group" style="margin-bottom: 20px;">
                <label for="confirm_password" style="display: block; font-weight: bold; margin-bottom: 5px;">Confirm New Password:</label>
                <input type="password" id="confirm_password" name="confirm_password" 
                       placeholder="Confirm new password" 
                       style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px;">
            </div>
            
            <!-- CSRF Token -->
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <!-- Buttons -->
            <div style="display: flex; gap: 10px;">
                <button type="submit" class="btn btn-primary" style="background: #4CAF50; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">
                    💾 Save Changes
                </button>
                <a href="index.php" class="btn btn-secondary" style="background: #6c757d; color: white; padding: 10px 20px; border-radius: 4px; text-decoration: none; display: inline-block;">
                    ← Back to Home
                </a>
            </div>
        </form>
    </div>
    
    <!-- Security Tips -->
    <div class="security-tips" style="margin-top: 30px; padding: 20px; background: #f0f8ff; border-left: 4px solid #007bff; border-radius: 4px;">
        <h4 style="margin-top: 0; color: #007bff;">🔒 Security Tips</h4>
        <ul style="margin: 10px 0; padding-left: 20px;">
            <li>Use a strong password with a mix of letters, numbers, and symbols.</li>
            <li>Never share your password with anyone.</li>
            <li>Update your password regularly for better security.</li>
            <li>Always log out when using a shared computer.</li>
        </ul>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
