<?php
// Security Configuration & Utilities

// Enable error display (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CSRF Token Generation & Validation
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token ?? '');
}

// Password Hashing
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

// Password Verification
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Input Sanitization
function sanitizeInput($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// Secure Redirect
function secureRedirect($location) {
    header("Location: " . htmlspecialchars($location, ENT_QUOTES, 'UTF-8'));
    exit();
}

// Check User Authentication
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        secureRedirect('login.php');
    }
}

// Check Admin Authentication
function requireAdmin() {
    if (!isset($_SESSION['admin_id'])) {
        secureRedirect('index.php');
    }
}

// Check if admin has specific role/permission
function requireAdminRole($required_role = 'admin') {
    requireAdmin();
    // Admin role check can be added later if needed
}

// Log Activities (for audit trail)
function logActivity($user_id, $action, $details = '') {
    global $conn;
    
    // If connection doesn't exist, skip logging
    if (!isset($conn) || $conn === null) {
        return false;
    }
    
    $timestamp = date('Y-m-d H:i:s');
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $admin_id = isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : null;
    
    // Build SQL - activity_logs table has both user_id and admin_id columns
    $sql = "INSERT INTO activity_logs (user_id, admin_id, action, details, ip_address, timestamp) 
            VALUES (?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        // Types: i=integer, s=string
        $stmt->bind_param("iissss", $user_id, $admin_id, $action, $details, $ip_address, $timestamp);
        @$stmt->execute(); // @ suppresses errors if table doesn't exist
        $stmt->close();
        return true;
    }
    return false;
}

?>
