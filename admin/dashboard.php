<?php
session_start();
include '../includes/db_connect.php';
include '../includes/config.php';

// Check admin authentication
requireAdmin();

// Create logs directory if it doesn't exist
if (!is_dir('../logs')) {
    mkdir('../logs', 0777, true);
}

// Function to log MySQL queries locally
function log_mysql_query_local($query) {
    $log_file = '../logs/mysql_queries.log';
    $timestamp = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $user = isset($_SESSION['admin_username']) ? $_SESSION['admin_username'] : 'guest';
    
    // Clean and shorten query
    $clean_query = preg_replace('/\s+/', ' ', trim($query));
    $clean_query = substr($clean_query, 0, 500);
    
    $log_entry = "$timestamp | IP: $ip | User: $user | Query: $clean_query\n";
    file_put_contents($log_file, $log_entry, FILE_APPEND);
}

// Function to handle image upload for products
function handleImageUpload($file, $upload_dir) {
    // Validate file was uploaded
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        return ['success' => false, 'error' => 'No file uploaded'];
    }
    
    // Validate file size (2MB = 2097152 bytes)
    $max_size = 2 * 1024 * 1024;
    if ($file['size'] > $max_size) {
        return ['success' => false, 'error' => 'File size exceeds 2MB limit'];
    }
    
    // Validate MIME type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    $allowed_mimes = ['image/jpeg', 'image/png', 'image/gif'];
    if (!in_array($mime_type, $allowed_mimes)) {
        return ['success' => false, 'error' => 'Invalid file type. Only JPG, PNG, GIF allowed'];
    }
    
    // Validate file extension
    $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed_ext = ['jpg', 'jpeg', 'png', 'gif'];
    if (!in_array($file_ext, $allowed_ext)) {
        return ['success' => false, 'error' => 'Invalid file extension'];
    }
    
    // Create upload directory if it doesn't exist
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    // Generate unique filename
    $filename = uniqid('product_', true) . '.' . $file_ext;
    $target_path = $upload_dir . $filename;
    
    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $target_path)) {
        // Set file permissions
        chmod($target_path, 0644);
        return ['success' => true, 'filename' => $filename];
    } else {
        return ['success' => false, 'error' => 'Failed to move uploaded file'];
    }
}

$admin_username = $_SESSION['admin_username'];
$message = '';

// Validate and sanitize 'view' parameter with whitelist
$allowed_views = ['home', 'products', 'users', 'orders', 'database', 'logs'];
$view = sanitizeInput($_GET['view'] ?? '');
if (empty($view) || !in_array($view, $allowed_views, true)) {
    $view = 'home';
}

// Handle database export
if (isset($_POST['export_db'])) {
    // CSRF Token Validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = "❌ Security token validation failed. Please try again.";
    } else {
    $backup_file = 'backup_' . date("Y-m-d_H-i-s") . '.sql';
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $backup_file . '"');
    
    $tables = ['users', 'product', 'orders', 'order_items'];
    foreach ($tables as $table) {
        echo "-- Table: $table\n";
        $result = $conn->query("SHOW CREATE TABLE $table");
        if ($result && $row = $result->fetch_assoc()) {
            echo $row['Create Table'] . ";\n\n";
            
            $data = $conn->query("SELECT * FROM $table");
            while ($row = $data->fetch_assoc()) {
                $values = array_map(function($v) use ($conn) {
                    return "'" . $conn->real_escape_string($v) . "'";
                }, array_values($row));
                echo "INSERT INTO $table VALUES (" . implode(', ', $values) . ");\n";
            }
            echo "\n";
        }
    }
    exit();
    }
}

// Handle database import
if (isset($_POST['import_db']) && isset($_FILES['sql_file'])) {
    // CSRF Token Validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = "❌ Security token validation failed. Please try again.";
    } elseif ($_FILES['sql_file']['error'] == UPLOAD_ERR_OK) {
        $tmp_name = $_FILES['sql_file']['tmp_name'];
        $sql_content = file_get_contents($tmp_name);
        
        $queries = explode(';', $sql_content);
        $success_count = 0;
        $error_count = 0;
        
        foreach ($queries as $query) {
            $query = trim($query);
            if (!empty($query)) {
                if ($conn->query($query)) {
                    $success_count++;
                } else {
                    $error_count++;
                }
            }
        }
        
        if ($error_count == 0) {
            $message = "✅ Database imported successfully. $success_count queries executed.";
        } else {
            $message = "⚠️ Import completed with $error_count errors. $success_count queries successful.";
        }
    } else {
        $message = "❌ Error uploading file.";
    }
}

// Handle logs clearing with validated input
$clear = filter_input(INPUT_GET, 'clear', FILTER_VALIDATE_BOOLEAN);
if ($clear === true && $view == 'logs') {
    // Whitelist allowed log types
    $allowed_log_types = ['system', 'mysql_local', 'mysql_docker'];
    $log_type = sanitizeInput($_GET['type'] ?? '');
    if (empty($log_type) || !in_array($log_type, $allowed_log_types, true)) {
        $log_type = 'system';
    }
    
    if ($log_type == 'system') {
        $log_file = '../logs/system.log';
        if (file_exists($log_file)) {
            file_put_contents($log_file, '');
            $message = "✅ System logs cleared successfully.";
        }
    } elseif ($log_type == 'mysql_local') {
        $log_file = '../logs/mysql_queries.log';
        if (file_exists($log_file)) {
            file_put_contents($log_file, '');
            $message = "✅ MySQL query logs cleared successfully.";
        }
    } elseif ($log_type == 'mysql_docker') {
        $output = shell_exec('docker exec mysql-master truncate -s 0 /var/log/mysql/general.log 2>&1');
        if (strpos($output, 'No such container') === false) {
            $message = "✅ MySQL Docker logs cleared successfully.";
        } else {
            $message = "❌ Could not clear MySQL Docker logs.";
        }
    }
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF Token Validation for all POST actions
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = "❌ Security token validation failed. Please try again.";
    } elseif (isset($_POST['action'])) {
        $action = $_POST['action'];
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        
        if ($action == 'delete_user' && $id > 0) {
            // Use prepared statement to prevent SQL injection
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            if ($stmt === false) {
                $message = "❌ Database error: " . $conn->error;
            } else {
                $stmt->bind_param("i", $id);
                if ($stmt->execute()) {
                    $message = "✅ User deleted successfully";
                } else {
                    $message = "❌ Error deleting user: " . $stmt->error;
                }
                $stmt->close();
            }
        } elseif ($action == 'update_order_status' && isset($_POST['order_id'])) {
            // Validate order ID and status
            $order_id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
            $status = sanitizeInput($_POST['status'] ?? '');
            $allowed_statuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
            
            if ($order_id === false || $order_id <= 0) {
                $message = "❌ Invalid order ID.";
            } elseif (!in_array($status, $allowed_statuses, true)) {
                $message = "❌ Invalid order status.";
            } else {
                // Use prepared statement to prevent SQL injection
                $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
                if ($stmt === false) {
                    $message = "❌ Database error: " . $conn->error;
                } else {
                    $stmt->bind_param("si", $status, $order_id);
                    if ($stmt->execute()) {
                        $message = "✅ Order status updated successfully";
                    } else {
                        $message = "❌ Error updating order: " . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        } elseif ($action == 'add_product') {
            // Validate all inputs
            $name = sanitizeInput($_POST['name'] ?? '');
            $description = sanitizeInput($_POST['description'] ?? '');
            $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
            $category = sanitizeInput($_POST['category'] ?? '');
            $stock = filter_input(INPUT_POST, 'stock', FILTER_VALIDATE_INT);
            
            $errors = [];
            if (empty($name)) $errors[] = "Product name is required.";
            if ($price === false || $price < 0) $errors[] = "Valid price is required.";
            if (empty($category)) $errors[] = "Category is required.";
            if ($stock === false || $stock < 0) $errors[] = "Valid stock quantity is required.";
            
            // Handle image upload if provided
            $image_filename = '';
            if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] != UPLOAD_ERR_NO_FILE) {
                $upload_result = handleImageUpload($_FILES['product_image'], '../assets/images/uploads/');
                if (!$upload_result['success']) {
                    $errors[] = "Image upload failed: " . $upload_result['error'];
                } else {
                    $image_filename = $upload_result['filename'];
                }
            }
            
            if (!empty($errors)) {
                $message = "❌ " . implode(" | ", $errors);
            } else {
                // Use prepared statement to prevent SQL injection
                $stmt = $conn->prepare("INSERT INTO product (name, description, price, category, stock, image_url) VALUES (?, ?, ?, ?, ?, ?)");
                if ($stmt === false) {
                    $message = "❌ Database error: " . $conn->error;
                } else {
                    $stmt->bind_param("ssdsis", $name, $description, $price, $category, $stock, $image_filename);
                    if ($stmt->execute()) {
                        $message = "✅ Product added successfully" . (!empty($image_filename) ? " with image" : "");
                    } else {
                        $message = "❌ Error adding product: " . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        } elseif ($action == 'delete_product' && $id > 0) {
            // Get product image before deleting
            $stmt_get = $conn->prepare("SELECT image_url FROM product WHERE id = ?");
            if ($stmt_get) {
                $stmt_get->bind_param("i", $id);
                $stmt_get->execute();
                $result_get = $stmt_get->get_result();
                $product_to_delete = $result_get->fetch_assoc();
                $stmt_get->close();
                
                // Delete the image file if it exists
                if ($product_to_delete && !empty($product_to_delete['image_url'])) {
                    $image_path = '../assets/images/uploads/' . $product_to_delete['image_url'];
                    if (file_exists($image_path)) {
                        unlink($image_path);
                    }
                }
            }
            
            // Use prepared statement to prevent SQL injection
            $stmt = $conn->prepare("DELETE FROM product WHERE id = ?");
            if ($stmt === false) {
                $message = "❌ Database error: " . $conn->error;
            } else {
                $stmt->bind_param("i", $id);
                if ($stmt->execute()) {
                    $message = "✅ Product deleted successfully";
                } else {
                    $message = "❌ Error deleting product: " . $stmt->error;
                }
                $stmt->close();
            }
        } elseif ($action == 'edit_product' && $id > 0) {
            // Validate all inputs
            $name = sanitizeInput($_POST['name'] ?? '');
            $description = sanitizeInput($_POST['description'] ?? '');
            $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
            $category = sanitizeInput($_POST['category'] ?? '');
            $stock = filter_input(INPUT_POST, 'stock', FILTER_VALIDATE_INT);
            $keep_current_image = filter_input(INPUT_POST, 'keep_current_image', FILTER_VALIDATE_INT);
            
            $errors = [];
            if (empty($name)) $errors[] = "Product name is required.";
            if ($price === false || $price < 0) $errors[] = "Valid price is required.";
            if (empty($category)) $errors[] = "Category is required.";
            if ($stock === false || $stock < 0) $errors[] = "Valid stock quantity is required.";
            
            // Get current product info
            $current_product = null;
            $stmt_current = $conn->prepare("SELECT image_url FROM product WHERE id = ?");
            if ($stmt_current) {
                $stmt_current->bind_param("i", $id);
                $stmt_current->execute();
                $result_current = $stmt_current->get_result();
                $current_product = $result_current->fetch_assoc();
                $stmt_current->close();
            }
            
            $image_filename = $current_product['image_url'] ?? '';
            
            // Handle image upload if provided (and not keeping current)
            if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] != UPLOAD_ERR_NO_FILE && !$keep_current_image) {
                $upload_result = handleImageUpload($_FILES['product_image'], '../assets/images/uploads/');
                if (!$upload_result['success']) {
                    $errors[] = "Image upload failed: " . $upload_result['error'];
                } else {
                    // Delete old image if it exists
                    if (!empty($current_product['image_url'])) {
                        $old_image_path = '../assets/images/uploads/' . $current_product['image_url'];
                        if (file_exists($old_image_path)) {
                            unlink($old_image_path);
                        }
                    }
                    $image_filename = $upload_result['filename'];
                }
            }
            
            if (!empty($errors)) {
                $message = "❌ " . implode(" | ", $errors);
            } else {
                // Use prepared statement to prevent SQL injection
                $stmt = $conn->prepare("UPDATE product SET name = ?, description = ?, price = ?, category = ?, stock = ?, image_url = ? WHERE id = ?");
                if ($stmt === false) {
                    $message = "❌ Database error: " . $conn->error;
                } else {
                    $stmt->bind_param("ssdsisi", $name, $description, $price, $category, $stock, $image_filename, $id);
                    if ($stmt->execute()) {
                        $message = "✅ Product updated successfully";
                    } else {
                        $message = "❌ Error updating product: " . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        }
    }
}

// Handle index management with proper input validation
if (isset($_POST['add_index'])) {
    // CSRF Validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = "❌ Security token validation failed.";
    } else {
        // Validate input parameters
        $table_name = sanitizeInput($_POST['table_name'] ?? '');
        $column_name = sanitizeInput($_POST['column_name'] ?? '');
        $index_name = sanitizeInput($_POST['index_name'] ?? '');
        $index_type = sanitizeInput($_POST['index_type'] ?? '');
        
        // Whitelist allowed index types
        $allowed_types = ['INDEX', 'UNIQUE', 'FULLTEXT'];
        
        // Validation checks
        $errors = [];
        if (empty($table_name)) $errors[] = "Table name is required.";
        if (empty($column_name)) $errors[] = "Column name is required.";
        if (empty($index_name)) $errors[] = "Index name is required.";
        if (!in_array($index_type, $allowed_types, true)) $errors[] = "Invalid index type.";
        
        if (!empty($errors)) {
            $message = "❌ " . implode(" | ", $errors);
        } else {
            try {
                $sql = "CREATE " . $index_type . " INDEX `" . $index_name . "` ON `" . $table_name . "` (`" . $column_name . "`)";
                if ($conn->query($sql)) {
                    $message = "✅ Index '" . htmlspecialchars($index_name) . "' added successfully to " . htmlspecialchars($table_name) . "." . htmlspecialchars($column_name);
                } else {
                    $message = "❌ Error creating index: " . $conn->error;
                }
            } catch (Exception $e) {
                $message = "❌ Error: " . $e->getMessage();
            }
        }
    }
}

if (isset($_POST['drop_index'])) {
    // CSRF Validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = "❌ Security token validation failed.";
    } else {
        // Validate input parameters
        $table_name = sanitizeInput($_POST['table_name'] ?? '');
        $index_name = sanitizeInput($_POST['index_name'] ?? '');
        
        if (empty($table_name) || empty($index_name)) {
            $message = "❌ Table name and index name are required.";
        } else {
            try {
                $sql = "DROP INDEX `" . $index_name . "` ON `" . $table_name . "`";
                if ($conn->query($sql)) {
                    $message = "✅ Index '" . htmlspecialchars($index_name) . "' dropped successfully from " . htmlspecialchars($table_name);
                } else {
                    $message = "❌ Error dropping index: " . $conn->error;
                }
            } catch (Exception $e) {
                $message = "❌ Error: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #f5f5f5; }
        .header { background: #2c3e50; color: white; padding: 15px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; }
        .nav { display: flex; align-items: center; flex-wrap: wrap; }
        .nav a { color: white; margin: 0 5px; text-decoration: none; padding: 5px 10px; border-radius: 3px; font-size: 14px; }
        .nav a:hover { background: rgba(255,255,255,0.1); }
        .nav a.active { background: #3498db; color: white; }
        .container { max-width: 1200px; margin: 20px auto; padding: 0 15px; }
        .card { background: white; border-radius: 5px; padding: 20px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; }
        .btn { padding: 8px 15px; border: none; border-radius: 3px; cursor: pointer; text-decoration: none; display: inline-block; font-size: 14px; }
        .btn-primary { background: #3498db; color: white; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-danger { background: #e74c3c; color: white; }
        .btn-success { background: #2ecc71; color: white; }
        .btn-warning { background: #f39c12; color: white; }
        .btn-info { background: #9b59b6; color: white; }
        .form-group { margin-bottom: 15px; }
        .form-control { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 3px; }
        .dashboard-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin: 20px 0; }
        .stat-card { text-align: center; padding: 20px; background: white; border-radius: 5px; }
        .stat-number { font-size: 24px; font-weight: bold; color: #2c3e50; }
        .logs { background: #2c3e50; color: white; padding: 15px; border-radius: 5px; max-height: 400px; overflow-y: auto; font-family: 'Courier New', monospace; font-size: 12px; line-height: 1.4; }
        .message { padding: 10px 15px; margin: 10px 0; border-radius: 3px; border-left: 4px solid; }
        .success { background: #d4edda; color: #155724; border-color: #c3e6cb; }
        .error { background: #f8d7da; color: #721c24; border-color: #f5c6cb; }
        .warning { background: #fff3cd; color: #856404; border-color: #ffeaa7; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .import-box { border: 2px dashed #3498db; padding: 20px; text-align: center; background: #f8f9fa; border-radius: 5px; }
        .log-type-nav { margin-bottom: 20px; }
        .status-box { padding: 10px; border-radius: 3px; margin: 10px 0; }
        .status-good { background: #d4edda; color: #155724; }
        .status-bad { background: #f8d7da; color: #721c24; }
        .status-warning { background: #fff3cd; color: #856404; }
        .log-line { margin: 2px 0; padding: 2px 0; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .legend { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
        .legend-item { display: flex; align-items: center; margin-right: 15px; }
        .legend-color { width: 15px; height: 15px; margin-right: 5px; border-radius: 2px; }
        .query-select { color: #3498db; }
        .query-insert { color: #2ecc71; }
        .query-update { color: #f39c12; }
        .query-delete { color: #e74c3c; }
        .query-other { color: #9b59b6; }
        .timestamp { color: #95a5a6; }
    </style>
</head>
<body>
    <div class="header">
        <h2>Admin Panel</h2>
        <div class="nav">
            <span style="margin-right: 15px;">Welcome, <?php echo htmlspecialchars($admin_username); ?></span>
            <a href="?view=home" class="<?php echo $view == 'home' ? 'active' : ''; ?>">Dashboard</a>
            <a href="?view=products" class="<?php echo $view == 'products' ? 'active' : ''; ?>">Products</a>
            <a href="?view=users" class="<?php echo $view == 'users' ? 'active' : ''; ?>">Users</a>
            <a href="?view=orders" class="<?php echo $view == 'orders' ? 'active' : ''; ?>">Orders</a>
            <a href="?view=database" class="<?php echo $view == 'database' ? 'active' : ''; ?>">Database</a>
            <a href="?view=logs" class="<?php echo $view == 'logs' ? 'active' : ''; ?>">Logs</a>
            <a href="logout.php" class="btn btn-danger">Logout</a>
        </div>
    </div>

    <div class="container">
        <?php if ($message): ?>
            <div class="message <?php 
                if (strpos($message, '✅') !== false) echo 'success';
                elseif (strpos($message, '❌') !== false) echo 'error';
                elseif (strpos($message, '⚠️') !== false) echo 'warning';
                else echo 'success';
            ?>"><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if ($view == 'home'): ?>
            <!-- Dashboard Home -->
            <h3>Dashboard Overview</h3>
            <?php
            $stats = [
                'Products' => $conn->query("SELECT COUNT(*) FROM product")->fetch_row()[0],
                'Users' => $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0],
                'Orders' => $conn->query("SELECT COUNT(*) FROM orders")->fetch_row()[0],
                'Revenue' => $conn->query("SELECT SUM(total_amount) FROM orders WHERE status='Delivered'")->fetch_row()[0] ?? 0
            ];
            ?>
            <div class="dashboard-grid">
                <?php foreach ($stats as $name => $value): ?>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $name == 'Revenue' ? 'Rs ' . number_format($value, 2) : $value; ?></div>
                    <div><?php echo $name; ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="card">
                <h4>Quick Actions</h4>
                <div style="margin-top: 15px; display: flex; gap: 10px;">
                    <a href="?view=products" class="btn btn-primary">Add Product</a>
                    <a href="?view=users" class="btn btn-success">View Users</a>
                    <a href="?view=database" class="btn btn-warning">Manage Database</a>
                    <a href="?view=logs" class="btn btn-info">View Logs</a>
                </div>
            </div>

        <?php elseif ($view == 'products'): ?>
            <!-- Products Management -->
            <div class="card">
                <h3>Products Management</h3>
                
                <?php
                $edit_product = null;
                $edit_id = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
                
                if ($edit_id !== false && $edit_id > 0) {
                    $stmt = $conn->prepare("SELECT * FROM product WHERE id = ?");
                    if ($stmt) {
                        $stmt->bind_param("i", $edit_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $edit_product = $result->fetch_assoc();
                        $stmt->close();
                    }
                }
                ?>
                
                <form method="POST" enctype="multipart/form-data" style="margin: 20px 0;">
                    <!-- CSRF Token for security -->
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    <input type="hidden" name="action" value="<?php echo $edit_product ? 'edit_product' : 'add_product'; ?>">
                    <?php if ($edit_product): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_product['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label>Product Name:</label>
                        <input type="text" name="name" class="form-control" value="<?php echo $edit_product ? htmlspecialchars($edit_product['name']) : ''; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Description:</label>
                        <textarea name="description" class="form-control" rows="3"><?php echo $edit_product && isset($edit_product['description']) ? htmlspecialchars($edit_product['description']) : ''; ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>Price:</label>
                        <input type="number" name="price" step="0.01" class="form-control" value="<?php echo $edit_product ? $edit_product['price'] : ''; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Category:</label>
                        <input type="text" name="category" class="form-control" value="<?php echo $edit_product ? htmlspecialchars($edit_product['category']) : ''; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Stock:</label>
                        <input type="number" name="stock" class="form-control" value="<?php echo $edit_product ? $edit_product['stock'] : ''; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Product Image:</label>
                        <input type="file" name="product_image" class="form-control" accept="image/*">
                        <?php if ($edit_product && !empty($edit_product['image_url'])): ?>
                            <div style="margin-top: 10px;">
                                <small>Current image:</small><br>
                                <img src="../assets/images/uploads/<?php echo htmlspecialchars($edit_product['image_url']); ?>" alt="<?php echo htmlspecialchars($edit_product['name']); ?>" style="max-width: 100px; height: auto; border-radius: 4px; margin-top: 5px;">
                            </div>
                            <label style="margin-top: 10px;">
                                <input type="checkbox" name="keep_current_image" value="1"> Keep current image
                            </label>
                        <?php endif; ?>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <?php echo $edit_product ? 'Update Product' : 'Add Product'; ?>
                    </button>
                    
                    <?php if ($edit_product): ?>
                        <a href="?view=products" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
                
                <h4>Product List</h4>
                <table>
                    <tr><th>ID</th><th>Name</th><th>Image</th><th>Price</th><th>Stock</th><th>Category</th><th>Actions</th></tr>
                    <?php
                    $result = $conn->query("SELECT * FROM product ORDER BY id DESC");
                    while ($row = $result->fetch_assoc()):
                        $image_path = !empty($row['image_url']) ? '../assets/images/uploads/' . htmlspecialchars($row['image_url']) : '';
                    ?>
                    <tr>
                        <td><?php echo $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                        <td>
                            <?php if (!empty($image_path) && file_exists($image_path)): ?>
                                <img src="<?php echo $image_path; ?>" alt="<?php echo htmlspecialchars($row['name']); ?>" style="max-width: 50px; height: auto; border-radius: 3px;">
                            <?php else: ?>
                                <span style="color: #999;">No image</span>
                            <?php endif; ?>
                        </td>
                        <td>Rs <?php echo number_format($row['price'], 2); ?></td>
                        <td><?php echo $row['stock']; ?></td>
                        <td><?php echo htmlspecialchars($row['category']); ?></td>
                        <td>
                            <a href="?view=products&edit=<?php echo $row['id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                            <form method="POST" style="display:inline;">
                                <!-- CSRF Token for security -->
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                <input type="hidden" name="action" value="delete_product">
                                <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Delete this product?')">Delete</button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>

        <?php elseif ($view == 'users'): ?>
            <!-- Users Management -->
            <div class="card">
                <h3>Users Management</h3>
                <table>
                    <tr><th>ID</th><th>Name</th><th>Email</th><th>Password</th><th>Actions</th></tr>
                    <?php
                    $result = $conn->query("SELECT * FROM users ORDER BY id");
                    while ($row = $result->fetch_assoc()):
                    ?>
                    <tr>
                        <td><?php echo $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                        <td><?php echo htmlspecialchars($row['email']); ?></td>
                        <td><?php echo htmlspecialchars($row['password']); ?></td>
                        <td>
                            <form method="POST" style="display:inline;">
                                <!-- CSRF Token for security -->
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                <input type="hidden" name="action" value="delete_user">
                                <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Delete this user?')">Delete</button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>

        <?php elseif ($view == 'orders'): ?>
            <!-- Orders Management -->
            <div class="card">
                <h3>Orders Management</h3>
                <table>
                    <tr><th>Order ID</th><th>User Email</th><th>Total</th><th>Status</th><th>Actions</th></tr>
                    <?php
                    $result = $conn->query("
                        SELECT o.*, u.email 
                        FROM orders o 
                        JOIN users u ON o.user_id = u.id 
                        ORDER BY o.id DESC
                    ");
                    while ($row = $result->fetch_assoc()):
                    ?>
                    <tr>
                        <td>#<?php echo $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['email']); ?></td>
                        <td>Rs <?php echo number_format($row['total_amount'], 2); ?></td>
                        <td><?php echo $row['status']; ?></td>
                        <td>
                            <form method="POST" style="display:inline;">
                                <!-- CSRF Token for security -->
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                <input type="hidden" name="action" value="update_order_status">
                                <input type="hidden" name="order_id" value="<?php echo $row['id']; ?>">
                                <select name="status" style="padding: 5px; margin-right: 5px;">
                                    <option value="Pending" <?php echo $row['status'] == 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="Processing" <?php echo $row['status'] == 'Processing' ? 'selected' : ''; ?>>Processing</option>
                                    <option value="Shipped" <?php echo $row['status'] == 'Shipped' ? 'selected' : ''; ?>>Shipped</option>
                                    <option value="Delivered" <?php echo $row['status'] == 'Delivered' ? 'selected' : ''; ?>>Delivered</option>
                                    <option value="Cancelled" <?php echo $row['status'] == 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Update</button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>

        <?php elseif ($view == 'database'): ?>
            <!-- Database Management -->
            <div class="card">
                <h3>Database Management</h3>
                
                <!-- Import/Export Section -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 20px 0;">
                    <!-- Export Section -->
                    <div class="card">
                        <h4>Export Database</h4>
                        <p>Download complete database backup as SQL file.</p>
                        <form method="POST">
                            <!-- CSRF Token for security -->
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            <button type="submit" name="export_db" class="btn btn-success" style="width: 100%;">
                                📥 Export Database
                            </button>
                        </form>
                    </div>
                    
                    <!-- Import Section -->
                    <div class="card">
                        <h4>Import Database</h4>
                        <p>Restore database from SQL backup file.</p>
                        <form method="POST" enctype="multipart/form-data">
                            <!-- CSRF Token for security -->
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            <input type="hidden" name="import_db" value="1">
                            <div class="import-box">
                                <p><strong>⚠️ Warning: This will overwrite existing data!</strong></p>
                                <input type="file" name="sql_file" accept=".sql,.txt" required class="form-control" style="margin: 10px 0;">
                                <button type="submit" class="btn btn-warning" onclick="return confirm('WARNING: This will replace all current data. Continue?')">
                                    📤 Import Database
                                </button>
                                <p style="font-size: 12px; margin-top: 10px; color: #666;">
                                    Upload .sql or .txt file containing SQL queries
                                </p>
                            </div>
                        </form>
                    </div>
                </div>
                
                <div class="card" style="margin-top: 20px;">
                    <h4>Quick Database Tools</h4>
                    <div style="display: flex; gap: 10px; margin-top: 15px;">
                        <button onclick="optimizeTables()" class="btn btn-info">
                            🔧 Optimize Tables
                        </button>
                        <a href="?view=database&action=check" class="btn btn-primary">
                            🔍 Check Database
                        </a>
                        <button onclick="clearAllData()" class="btn btn-danger">
                            🗑️ Clear All Data
                        </button>
                    </div>
                </div>
                
                <h4 style="margin-top: 30px;">Database Tables</h4>
                <table>
                    <tr><th>Table Name</th><th>Rows</th><th>Size</th><th>Actions</th></tr>
                    <?php
                    $result = $conn->query("SHOW TABLES");
                    while ($row = $result->fetch_array()):
                        $table = $row[0];
                        $count = $conn->query("SELECT COUNT(*) as cnt FROM `$table`")->fetch_assoc()['cnt'];
                    ?>
                    <tr>
                        <td><?php echo $table; ?></td>
                        <td><?php echo $count; ?></td>
                        <td>N/A</td>
                        <td>
                            <a href="?view=database&table=<?php echo $table; ?>" class="btn btn-primary btn-sm">View Data</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </table>
                
                <?php 
                // Whitelist allowed table names
                $allowed_tables = ['users', 'product', 'orders', 'order_details', 'admin', 'activity_logs'];
                $table = sanitizeInput($_GET['table'] ?? '');
                
                if (!empty($table) && in_array($table, $allowed_tables, true)): ?>
                    <h4>Table: <?php echo htmlspecialchars($table); ?></h4>
                    <?php
                    $data = $conn->query("SELECT * FROM `$table` LIMIT 10");
                    if ($data && $data->num_rows > 0):
                    ?>
                    <table>
                        <tr>
                            <?php
                            $fields = $data->fetch_fields();
                            foreach ($fields as $field):
                                echo "<th>" . $field->name . "</th>";
                            endforeach;
                            ?>
                        </tr>
                        <?php
                        $data->data_seek(0);
                        while ($row = $data->fetch_assoc()):
                            echo "<tr>";
                            foreach ($row as $cell):
                                echo "<td>" . htmlspecialchars(substr($cell, 0, 30)) . (strlen($cell) > 30 ? '...' : '') . "</td>";
                            endforeach;
                            echo "</tr>";
                        endwhile;
                        ?>
                    </table>
                    <?php endif; ?>
                <?php endif; ?>
                
                <!-- Index Management Section -->
                <div style="margin-top: 40px;">
                    <h3>Index Management</h3>
                    
                    <!-- Form to Add Index -->
                    <div class="card" style="margin-top: 20px;">
                        <h4>Add New Index</h4>
                        <form method="POST">
                            <input type="hidden" name="add_index" value="1">
                            
                            <div class="form-group">
                                <label>Select Table:</label>
                                <select name="table_name" class="form-control" required onchange="loadColumns(this.value)">
                                    <option value="">-- Select Table --</option>
                                    <?php
                                    $tables_result = $conn->query("SHOW TABLES");
                                    while ($table_row = $tables_result->fetch_array()):
                                    ?>
                                    <option value="<?php echo $table_row[0]; ?>"><?php echo $table_row[0]; ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Select Column:</label>
                                <select name="column_name" id="column_select" class="form-control" required>
                                    <option value="">-- Select Table First --</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Index Name:</label>
                                <input type="text" name="index_name" class="form-control" required placeholder="e.g., idx_email">
                            </div>
                            
                            <div class="form-group">
                                <label>Index Type:</label>
                                <select name="index_type" class="form-control">
                                    <option value="">INDEX (Standard)</option>
                                    <option value="UNIQUE">UNIQUE INDEX</option>
                                    <option value="FULLTEXT">FULLTEXT INDEX</option>
                                </select>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">Add Index</button>
                        </form>
                    </div>
                    
                    <!-- Current Indexes Display -->
                    <div class="card" style="margin-top: 20px;">
                        <h4>Existing Indexes</h4>
                        <?php
                        // Show indexes for all tables
                        $tables_result = $conn->query("SHOW TABLES");
                        while ($table_row = $tables_result->fetch_array()):
                            $table = $table_row[0];
                            $indexes = $conn->query("SHOW INDEX FROM `$table`");
                            if ($indexes->num_rows > 0):
                        ?>
                        <div style="margin-bottom: 20px;">
                            <h5>Table: <?php echo $table; ?></h5>
                            <table>
                                <tr>
                                    <th>Index Name</th>
                                    <th>Column</th>
                                    <th>Type</th>
                                    <th>Unique</th>
                                    <th>Action</th>
                                </tr>
                                <?php while ($index = $indexes->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($index['Key_name']); ?></td>
                                    <td><?php echo htmlspecialchars($index['Column_name']); ?></td>
                                    <td><?php echo htmlspecialchars($index['Index_type']); ?></td>
                                    <td><?php echo $index['Non_unique'] ? 'No' : 'Yes'; ?></td>
                                    <td>
                                        <?php if ($index['Key_name'] != 'PRIMARY'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="drop_index" value="1">
                                            <input type="hidden" name="table_name" value="<?php echo $table; ?>">
                                            <input type="hidden" name="index_name" value="<?php echo htmlspecialchars($index['Key_name']); ?>">
                                            <button type="submit" class="btn btn-danger btn-sm" 
                                                    onclick="return confirm('Drop index <?php echo $index['Key_name']; ?>?')">
                                                Drop
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </table>
                        </div>
                        <?php 
                            endif;
                        endwhile; 
                        ?>
                    </div>
                </div>
            </div>

        <?php elseif ($view == 'logs'): ?>
            <!-- System Logs -->
            <div class="card">
                <h3>System Logs</h3>
                
                <!-- Log Type Selection -->
                <div class="log-type-nav">
                    <a href="?view=logs&type=system" class="btn <?php echo (!isset($_GET['type']) || $_GET['type'] == 'system') ? 'btn-primary' : 'btn-secondary'; ?>">
                        System Logs
                    </a>
                    <a href="?view=logs&type=mysql_local" class="btn <?php echo (isset($_GET['type']) && $_GET['type'] == 'mysql_local') ? 'btn-primary' : 'btn-secondary'; ?>">
                        Local MySQL Logs
                    </a>
                    <a href="?view=logs&type=mysql_docker" class="btn <?php echo (isset($_GET['type']) && $_GET['type'] == 'mysql_docker') ? 'btn-primary' : 'btn-secondary'; ?>">
                        Docker MySQL Logs
                    </a>
                </div>
                
                <div class="logs">
                    <?php
                    $log_type = isset($_GET['type']) ? $_GET['type'] : 'system';
                    
                    if ($log_type == 'system') {
                        $log_file = '../logs/system.log';
                        if (file_exists($log_file)) {
                            $logs = file($log_file);
                            if ($logs && count($logs) > 0) {
                                $logs = array_slice($logs, -50);
                                foreach (array_reverse($logs) as $log) {
                                    echo '<div class="log-line">' . htmlspecialchars($log) . '</div>';
                                }
                            } else {
                                echo "System log file is empty.<br>";
                                echo "No activity recorded yet.";
                            }
                        } else {
                            echo "System log file not found. Creating sample logs...<br><br>";
                            
                            $log_content = "";
                            for ($i = 0; $i < 10; $i++) {
                                $log_content .= date('Y-m-d H:i:s') . " - [INFO] Sample system log entry " . ($i+1) . "\n";
                            }
                            file_put_contents($log_file, $log_content);
                            
                            foreach (explode("\n", $log_content) as $log) {
                                if (!empty(trim($log))) {
                                    echo '<div class="log-line">' . htmlspecialchars($log) . '</div>';
                                }
                            }
                        }
                        
                    } elseif ($log_type == 'mysql_local') {
                        echo "<h4>Local MySQL Query Logs</h4>";
                        echo "<p>All database queries executed by this application are logged here.</p><br>";
                        
                        $log_file = '../logs/mysql_queries.log';
                        if (file_exists($log_file)) {
                            $logs = file($log_file);
                            if ($logs && count($logs) > 0) {
                                $logs = array_slice($logs, -100);
                                $log_count = 0;
                                
                                foreach (array_reverse($logs) as $log) {
                                    $log = trim($log);
                                    if (!empty($log)) {
                                        $log_count++;
                                        // Color code by query type
                                        if (strpos($log, 'SELECT') !== false) {
                                            $log = '<span class="query-select">' . htmlspecialchars($log) . '</span>';
                                        } elseif (strpos($log, 'INSERT') !== false) {
                                            $log = '<span class="query-insert">' . htmlspecialchars($log) . '</span>';
                                        } elseif (strpos($log, 'UPDATE') !== false) {
                                            $log = '<span class="query-update">' . htmlspecialchars($log) . '</span>';
                                        } elseif (strpos($log, 'DELETE') !== false) {
                                            $log = '<span class="query-delete">' . htmlspecialchars($log) . '</span>';
                                        } else {
                                            $log = '<span class="query-other">' . htmlspecialchars($log) . '</span>';
                                        }
                                        echo '<div class="log-line">' . $log . '</div>';
                                    }
                                }
                                
                                if ($log_count == 0) {
                                    echo "No MySQL queries logged yet.<br>";
                                    echo "Perform some database operations to see logs here.";
                                } else {
                                    echo "<br><div style='color: #95a5a6;'>Total queries logged: $log_count</div>";
                                }
                            } else {
                                echo "MySQL query log file is empty.<br>";
                                echo "No database queries have been executed yet.<br><br>";
                                
                                // Create sample queries
                                $log_content = "";
                                $sample_queries = [
                                    "SELECT * FROM users WHERE id = 1",
                                    "INSERT INTO product (name, price, category, stock) VALUES ('Test Product', 19.99, 'Electronics', 10)",
                                    "UPDATE orders SET status = 'Processing' WHERE id = 5",
                                    "SELECT COUNT(*) FROM users",
                                    "DELETE FROM sessions WHERE expired = 1",
                                    "SHOW TABLES",
                                    "DESCRIBE users"
                                ];
                                
                                foreach ($sample_queries as $query) {
                                    $timestamp = date('Y-m-d H:i:s');
                                    $log_content .= "$timestamp | IP: 127.0.0.1 | User: admin | Query: $query\n";
                                }
                                
                                file_put_contents($log_file, $log_content);
                                
                                echo "<strong>Sample query logs created:</strong><br>";
                                foreach (explode("\n", $log_content) as $log) {
                                    if (!empty(trim($log))) {
                                        echo '<div class="log-line">' . htmlspecialchars($log) . '</div>';
                                    }
                                }
                            }
                        } else {
                            echo "MySQL query log file not found. Creating one...<br><br>";
                            file_put_contents($log_file, date('Y-m-d H:i:s') . " | MySQL query logging started\n");
                            echo "✅ MySQL query log file created.<br>";
                            echo "All future database queries will be logged here.";
                        }
                        
                    } elseif ($log_type == 'mysql_docker') {
                        echo "<h4>Docker MySQL Logs</h4>";
                        echo "<p>Logs from MySQL Docker container (mysql-master)</p><br>";
                        
                        // Try to get Docker MySQL logs
                        $container_check = @shell_exec('docker ps --format "{{.Names}}" | grep mysql-master 2>&1');
                        $container_running = (strpos($container_check, 'mysql-master') !== false);
                        
                        if ($container_running) {
                            echo '<div class="status-box status-good">✅ MySQL container is running</div>';
                            
                            // Try to get logs
                            $cmd = "docker exec mysql-master tail -50 /var/log/mysql/general.log 2>&1";
                            $output = shell_exec($cmd);
                            
                            if ($output && !empty(trim($output))) {
                                if (strpos($output, 'No such file') !== false) {
                                    echo '<div class="status-box status-warning">⚠️ MySQL log file not found in container</div>';
                                    echo "<p>The log file might not exist yet. Generate some database activity.</p>";
                                } else {
                                    $lines = explode("\n", $output);
                                    $log_count = 0;
                                    
                                    foreach (array_reverse($lines) as $line) {
                                        $line = trim($line);
                                        if (!empty($line)) {
                                            $log_count++;
                                            // Color code
                                            if (strpos($line, 'Query') !== false) {
                                                if (strpos($line, 'SELECT') !== false) {
                                                    $line = '<span class="query-select">' . htmlspecialchars($line) . '</span>';
                                                } elseif (strpos($line, 'INSERT') !== false) {
                                                    $line = '<span class="query-insert">' . htmlspecialchars($line) . '</span>';
                                                } elseif (strpos($line, 'UPDATE') !== false) {
                                                    $line = '<span class="query-update">' . htmlspecialchars($line) . '</span>';
                                                } elseif (strpos($line, 'DELETE') !== false) {
                                                    $line = '<span class="query-delete">' . htmlspecialchars($line) . '</span>';
                                                } else {
                                                    $line = '<span class="query-other">' . htmlspecialchars($line) . '</span>';
                                                }
                                            }
                                            echo '<div class="log-line">' . $line . '</div>';
                                        }
                                    }
                                    
                                    if ($log_count == 0) {
                                        echo '<div class="status-box status-warning">⚠️ MySQL logs are empty</div>';
                                        echo "<p>No recent activity in MySQL logs. Generate some queries.</p>";
                                    }
                                }
                            } else {
                                echo '<div class="status-box status-warning">⚠️ Could not retrieve MySQL logs</div>';
                                echo "<p>Try running this command manually:</p>";
                                echo "<pre style='background: #34495e; color: white; padding: 10px;'>docker exec mysql-master tail -f /var/log/mysql/general.log</pre>";
                            }
                            
                        } else {
                            echo '<div class="status-box status-bad">❌ MySQL container is not running</div>';
                            echo "<p>Start the container with:</p>";
                            echo "<pre style='background: #34495e; color: white; padding: 10px;'>docker start mysql-master</pre>";
                        }
                    }
                    ?>
                </div>
                
                <?php if ($log_type == 'mysql_local'): ?>
                <div class="legend">
                    <div class="legend-item"><div class="legend-color" style="background: #3498db;"></div> SELECT Queries</div>
                    <div class="legend-item"><div class="legend-color" style="background: #2ecc71;"></div> INSERT Queries</div>
                    <div class="legend-item"><div class="legend-color" style="background: #f39c12;"></div> UPDATE Queries</div>
                    <div class="legend-item"><div class="legend-color" style="background: #e74c3c;"></div> DELETE Queries</div>
                    <div class="legend-item"><div class="legend-color" style="background: #9b59b6;"></div> Other Queries</div>
                </div>
                <?php endif; ?>
                
                <div style="margin-top: 15px; display: flex; gap: 10px; flex-wrap: wrap;">
                    <?php if ($log_type == 'system'): ?>
                        <a href="?view=logs&type=system&clear=true" class="btn btn-danger" onclick="return confirm('Clear system logs?')">
                            🗑️ Clear System Logs
                        </a>
                        <a href="?view=logs&type=system" class="btn btn-primary">🔄 Refresh</a>
                    <?php elseif ($log_type == 'mysql_local'): ?>
                        <a href="?view=logs&type=mysql_local&clear=true" class="btn btn-danger" onclick="return confirm('Clear MySQL query logs?')">
                            🗑️ Clear Query Logs
                        </a>
                        <a href="?view=logs&type=mysql_local" class="btn btn-primary">🔄 Refresh</a>
                    <?php elseif ($log_type == 'mysql_docker'): ?>
                        <a href="?view=logs&type=mysql_docker&clear=true" class="btn btn-danger" onclick="return confirm('Clear Docker MySQL logs?')">
                            🗑️ Clear Docker Logs
                        </a>
                        <a href="?view=logs&type=mysql_docker" class="btn btn-primary">🔄 Refresh</a>
                    <?php endif; ?>
                </div>
                
                <?php if ($log_type == 'mysql_local'): ?>
                <div style="margin-top: 20px; background: #f8f9fa; padding: 15px; border-radius: 5px;">
                    <h5>About Local MySQL Query Logging</h5>
                    <p>This system automatically logs all database queries executed through the PHP application.</p>
                    <p><strong>Location:</strong> <code>../logs/mysql_queries.log</code></p>
                    <p><strong>Logged information:</strong></p>
                    <ul>
                        <li>Timestamp of query</li>
                        <li>User IP address</li>
                        <li>Username (if logged in)</li>
                        <li>SQL query (truncated to 500 characters)</li>
                    </ul>
                    <p><strong>Note:</strong> This logs only queries executed through the PHP mysqli extension.</p>
                </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

<script>
function loadColumns(tableName) {
    if (!tableName) {
        document.getElementById('column_select').innerHTML = '<option value="">-- Select Table First --</option>';
        return;
    }
    
    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'get_columns.php?table=' + tableName, true);
    xhr.onload = function() {
        if (xhr.status === 200) {
            document.getElementById('column_select').innerHTML = xhr.responseText;
        } else {
            document.getElementById('column_select').innerHTML = '<option value="">Error loading columns</option>';
        }
    };
    xhr.send();
}

function clearAllData() {
    if (confirm('⚠️ DANGER: This will delete ALL data from ALL tables. Are you absolutely sure?')) {
        if (confirm('🚨 FINAL WARNING: This action cannot be undone. All user data, products, and orders will be permanently deleted. Continue?')) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', 'clear_data.php', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function() {
                if (xhr.status === 200) {
                    alert('All data cleared successfully. Page will reload.');
                    window.location.reload();
                } else {
                    alert('Error clearing data: ' + xhr.responseText);
                }
            };
            xhr.send('action=clear_all_data');
        }
    }
}

function optimizeTables() {
    if (confirm('Optimize all database tables?')) {
        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'optimize_tables.php', true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onload = function() {
            if (xhr.status === 200) {
                alert('Tables optimized successfully. Page will reload.');
                window.location.reload();
            } else {
                alert('Error optimizing tables: ' + xhr.responseText);
            }
        };
        xhr.send('optimize=1');
    }
}

// Auto-refresh logs every 30 seconds
document.addEventListener('DOMContentLoaded', function() {
    if (window.location.href.includes('view=logs')) {
        setTimeout(function() {
            if (confirm('Auto-refresh logs every 30 seconds?')) {
                setInterval(function() {
                    window.location.reload();
                }, 30000);
            }
        }, 2000);
    }
});
</script>
</body>
</html>
<?php $conn->close(); ?>