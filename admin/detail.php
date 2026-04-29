<?php
session_start();
include '../includes/db_connect.php'; 

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== TRUE) {
    header("Location: index.php"); 
    exit();
}

$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
$order_data = null;
$order_products = [];

if ($order_id > 0) {
    $sql_order = "SELECT o.*, u.name AS user_name, u.email 
                  FROM orders o JOIN users u ON o.user_id = u.id 
                  WHERE o.id = ?";
    $stmt_order = $conn->prepare($sql_order);
    $stmt_order->bind_param("i", $order_id);
    $stmt_order->execute();
    $result_order = $stmt_order->get_result();
    $order_data = $result_order->fetch_assoc();
    $stmt_order->close();

    if ($order_data) {
        $sql_details = "SELECT product_name, quantity, price FROM order_details WHERE order_id = ?";
        $stmt_details = $conn->prepare($sql_details);
        $stmt_details->bind_param("i", $order_id);
        $stmt_details->execute();
        $result_details = $stmt_details->get_result();
        while($row = $result_details->fetch_assoc()) {
            $order_products[] = $row;
        }
        $stmt_details->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Order Details - <?php echo $order_id; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css"> 
</head>
<body>

<header class="main-header">
    <div class="logo">
        <h1>Admin Panel</h1>
    </div>
    <nav class="nav-menu">
        <a href="dashboard.php?view=orders">← Back to Orders</a>
    </nav>
</header>

<main style="padding: 20px 5%;">
    <h2>Order Details #<?php echo $order_id; ?></h2>

    <?php if ($order_data): ?>
        <div class="order-detail-card" style="background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            
            <h4 style="border-bottom: 1px solid #ddd; padding-bottom: 10px;">General Information</h4>
            <p><strong>Customer Name:</strong> <?php echo htmlspecialchars($order_data['user_name']); ?></p>
            <p><strong>Customer Email:</strong> <?php echo htmlspecialchars($order_data['email']); ?></p>
            <p><strong>Order Status:</strong> <span style="font-weight: bold; color: <?php echo ($order_data['status'] == 'Delivered' ? 'green' : ($order_data['status'] == 'Pending' ? 'orange' : 'blue')); ?>;"><?php echo htmlspecialchars($order_data['status']); ?></span></p>
            <p><strong>Total Amount:</strong> Rs. <?php echo number_format($order_data['total_amount'], 2); ?></p>
            <p><strong>Card (Last 4):</strong> <?php echo substr($order_data['card_number'], -4); ?></p>

            <h4 style="border-bottom: 1px solid #ddd; padding: 20px 0 10px;">Products Ordered</h4>
            <table class="product-list-table" style="width: 100%;">
                <thead>
                    <tr>
                        <th>Product Name</th>
                        <th>Quantity</th>
                        <th>Unit Price (At Order)</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($order_products as $item): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                        <td><?php echo $item['quantity']; ?></td>
                        <td>Rs. <?php echo number_format($item['price'], 2); ?></td>
                        <td>Rs. <?php echo number_format($item['price'] * $item['quantity'], 2); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="message error">❌ Invalid Order ID or the order does not exist.</p>
    <?php endif; ?>

</main>

<?php include '../includes/footer.php'; ?>
<?php $conn->close(); ?>