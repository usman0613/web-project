<?php
/**
 * User Orders Page
 * 
 * Displays all orders placed by the logged-in user.
 * Shows order details including products, quantities, prices, dates, and status.
 * 
 * Security Features:
 * - Session-based authentication (requireLogin)
 * - Prepared statements for all database queries
 * - Output escaping with htmlspecialchars
 * - User can only view their own orders
 */

session_start();
require_once 'includes/db_connect.php';
require_once 'includes/config.php';
include 'includes/header.php';

// Require user to be logged in
requireLogin();

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];

// Fetch all orders for the logged-in user with prepared statement
$orders_sql = "SELECT id, total_amount, status, created_at 
              FROM orders 
              WHERE user_id = ? 
              ORDER BY created_at DESC";

$stmt_orders = $conn->prepare($orders_sql);
if ($stmt_orders === false) {
    $error_message = "❌ Database error: " . $conn->error;
} else {
    $stmt_orders->bind_param("i", $user_id);
    $stmt_orders->execute();
    $orders_result = $stmt_orders->get_result();
    $orders_count = $orders_result->num_rows;
}

?>

<div class="form-container" style="max-width: 1000px; margin-top: 20px;">
    <h2>📦 Your Orders</h2>
    
    <?php if (isset($error_message)): ?>
        <p class="message error"><?php echo $error_message; ?></p>
    <?php elseif ($orders_count === 0): ?>
        <p class="message" style="background-color: #e7f3ff; color: #004085; padding: 12px; border-radius: 4px;">
            You haven't placed any orders yet. <a href="index.php">Start shopping</a>
        </p>
    <?php else: ?>
        <p style="margin-bottom: 20px; color: #666;">
            You have <strong><?php echo $orders_count; ?></strong> order(s)
        </p>
        
        <?php while ($order = $orders_result->fetch_assoc()): ?>
            <div style="border: 1px solid #ddd; border-radius: 8px; padding: 15px; margin-bottom: 20px; background-color: #f9f9f9;">
                
                <!-- Order Header -->
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid #eee; padding-bottom: 10px;">
                    <div>
                        <h3 style="margin: 0 0 5px 0;">Order #<?php echo htmlspecialchars($order['id']); ?></h3>
                        <p style="margin: 0; color: #666; font-size: 0.9em;">
                            📅 <?php echo date('M d, Y \a\t h:i A', strtotime($order['created_at'])); ?>
                        </p>
                    </div>
                    <div style="text-align: right;">
                        <p style="margin: 0; font-size: 1.2em; font-weight: bold; color: #28a745;">
                            Rs. <?php echo number_format($order['total_amount'], 2); ?>
                        </p>
                        <span style="display: inline-block; padding: 5px 12px; border-radius: 4px; font-size: 0.85em; font-weight: bold;
                            <?php 
                                if ($order['status'] == 'Delivered') {
                                    echo 'background-color: #d4edda; color: #155724;';
                                } elseif ($order['status'] == 'Shipped') {
                                    echo 'background-color: #cfe2ff; color: #084298;';
                                } elseif ($order['status'] == 'Processing') {
                                    echo 'background-color: #fff3cd; color: #664d03;';
                                } elseif ($order['status'] == 'Cancelled') {
                                    echo 'background-color: #f8d7da; color: #842029;';
                                } else {
                                    echo 'background-color: #e2e3e5; color: #383d41;';
                                }
                            ?>">
                            <?php echo htmlspecialchars($order['status']); ?>
                        </span>
                    </div>
                </div>
                
                <!-- Order Items -->
                <div>
                    <h4 style="margin-top: 0; color: #333;">Items:</h4>
                    
                    <?php
                    // Fetch order details (products) for this specific order
                    $details_sql = "SELECT product_name, quantity, price 
                                   FROM order_details 
                                   WHERE order_id = ? 
                                   ORDER BY id ASC";
                    
                    $stmt_details = $conn->prepare($details_sql);
                    if ($stmt_details === false) {
                        echo "<p class='message error'>Error loading order items: " . $conn->error . "</p>";
                    } else {
                        $stmt_details->bind_param("i", $order['id']);
                        $stmt_details->execute();
                        $details_result = $stmt_details->get_result();
                        
                        if ($details_result->num_rows === 0) {
                            echo "<p style='color: #999; font-style: italic;'>No items found for this order.</p>";
                        } else {
                            echo "<table style='width: 100%; border-collapse: collapse;'>";
                            echo "<thead style='background-color: #f0f0f0;'>";
                            echo "<tr style='border-bottom: 1px solid #ddd;'>";
                            echo "<th style='text-align: left; padding: 8px; border-right: 1px solid #ddd;'>Product</th>";
                            echo "<th style='text-align: center; padding: 8px; border-right: 1px solid #ddd;'>Quantity</th>";
                            echo "<th style='text-align: right; padding: 8px; border-right: 1px solid #ddd;'>Price</th>";
                            echo "<th style='text-align: right; padding: 8px;'>Subtotal</th>";
                            echo "</tr>";
                            echo "</thead>";
                            echo "<tbody>";
                            
                            while ($item = $details_result->fetch_assoc()) {
                                $subtotal = $item['price'] * $item['quantity'];
                                echo "<tr style='border-bottom: 1px solid #eee;'>";
                                echo "<td style='padding: 10px; border-right: 1px solid #eee;'>" . htmlspecialchars($item['product_name']) . "</td>";
                                echo "<td style='text-align: center; padding: 10px; border-right: 1px solid #eee;'>" . htmlspecialchars($item['quantity']) . "</td>";
                                echo "<td style='text-align: right; padding: 10px; border-right: 1px solid #eee;'>Rs. " . number_format($item['price'], 2) . "</td>";
                                echo "<td style='text-align: right; padding: 10px;'>Rs. " . number_format($subtotal, 2) . "</td>";
                                echo "</tr>";
                            }
                            
                            echo "</tbody>";
                            echo "</table>";
                        }
                        
                        $stmt_details->close();
                    }
                    ?>
                </div>
            </div>
        <?php endwhile; ?>
    <?php endif; ?>
    
    <div style="margin-top: 20px; text-align: center;">
        <a href="index.php" class="btn btn-primary" style="display: inline-block; padding: 10px 20px; background-color: #007bff; color: white; text-decoration: none; border-radius: 4px;">
            ← Continue Shopping
        </a>
    </div>
</div>

<?php 
$stmt_orders->close();
include 'includes/footer.php';
$conn->close();
?>
