<?php
session_start();
include 'includes/db_connect.php';
include 'includes/config.php';
include 'includes/header.php';

// Require user to be logged in for checkout
// Allow view without login for now, but require login at checkout
 

// -----------------------------
// HARD-CODED CARD BALANCE (40,000)
// -----------------------------
if (!isset($_SESSION['card_balance'])) {
    $_SESSION['card_balance'] = 40000; 
}

$cart_items = isset($_SESSION['cart']) ? $_SESSION['cart'] : [];
$total_amount = 0;
$checkout_message = '';

if (isset($_POST['update_cart'])) {
    // CSRF Token Validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $checkout_message = "❌ Security token validation failed. Please try again.";
    } else {
        foreach ($_POST['qty'] as $id => $qty) {
            $id = (int)$id;
            $qty = (int)$qty;
            if ($qty <= 0) {
                unset($_SESSION['cart'][$id]);
            } elseif (isset($_SESSION['cart'][$id])) {
                $_SESSION['cart'][$id]['quantity'] = $qty;
            }
        }
        header("Location: cart.php");
        exit();
    }
}

if (isset($_POST['place_order'])) {
    // CSRF Token Validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $checkout_message = "❌ Security token validation failed. Please try again.";
    } elseif (!isset($_SESSION['user_id'])) {
        $checkout_message = "❌ Login is required to complete the checkout.";
    } elseif (empty($cart_items)) {
        $checkout_message = "❌ Your cart is empty.";
    } else {
        // Validate card number and total with filter_input()
        $card_number = sanitizeInput($_POST['card_number'] ?? '');
        $final_total = filter_input(INPUT_POST, 'final_total', FILTER_VALIDATE_FLOAT);
        
        if (empty($card_number) || !preg_match('/^\d{9}$/', $card_number)) {
            $checkout_message = "❌ Card number must contain exactly 9 digits.";
        } elseif ($final_total === false || $final_total < 0) {
            $checkout_message = "❌ Invalid total amount.";
        } else {
            // Validate total matches cart calculation
            $calculated_total = 0;
            foreach ($cart_items as $item) {
                $calculated_total += $item['price'] * $item['quantity'];
            }
            
            if (abs($final_total - $calculated_total) > 0.01) {
                $checkout_message = "❌ Total amount mismatch. Please recalculate your cart.";
            } else {

                $user_id = $_SESSION['user_id'];

        // Check balance first
        if ($_SESSION['card_balance'] < $final_total) {
            $checkout_message = "❌ Insufficient balance. Your card has Rs. ".$_SESSION['card_balance'];
        } else {

            // START MYSQL TRANSACTION
            $conn->begin_transaction();

            try {

                // Insert order
                $order_sql = "INSERT INTO orders (user_id, total_amount, card_number, status) 
                              VALUES (?, ?, ?, 'Pending')";
                $stmt_order = $conn->prepare($order_sql);
                $stmt_order->bind_param("ids", $user_id, $final_total, $card_number);

                if (!$stmt_order->execute()) {
                    throw new Exception("Order insert failed.");
                }
                $order_id = $conn->insert_id;
                $stmt_order->close();

                // Insert order details
                $detail_sql = "INSERT INTO order_details (order_id, product_name, quantity, price) 
                               VALUES (?, ?, ?, ?)";
                $stmt_detail = $conn->prepare($detail_sql);

                foreach ($cart_items as $item) {
                    $stmt_detail->bind_param(
                        "isid",
                        $order_id,
                        $item['name'],
                        $item['quantity'],
                        $item['price']
                    );
                    if (!$stmt_detail->execute()) {
                        throw new Exception("Order detail insert failed.");
                    }
                }
                $stmt_detail->close();

                // If no error → COMMIT
                $conn->commit();

                // Deduct balance AFTER successful commit
                $_SESSION['card_balance'] -= $final_total;

                // Clear cart
                unset($_SESSION['cart']);

                $checkout_message = "✅ Order #{$order_id} placed successfully! Remaining Balance: Rs. ".$_SESSION['card_balance'];

            } catch (Exception $e) {
                // ROLLBACK ON ANY ERROR
                $conn->rollback();
                $checkout_message = "❌ Transaction failed: " . $e->getMessage();
            }
            }
        }
        }
    }
}

// Total amount calculation
foreach ($cart_items as $item) {
    $total_amount += $item['price'] * $item['quantity'];
}
?>

<div class="cart-container">
    <h2>Shopping Cart</h2>

    <p style="font-weight:bold; color:blue;">
        💳 Your Card Balance: Rs. <?php echo number_format($_SESSION['card_balance']); ?>
    </p>

    <?php if ($checkout_message): ?>
        <p class="message <?php echo strpos($checkout_message, '✅') !== false ? 'success' : 'error'; ?>">
            <?php echo $checkout_message; ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($cart_items)): ?>
        <form method="POST" action="cart.php">
            <!-- CSRF Token for security -->
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <table class="product-list-table" style="width: 100%;">
                <thead>
                    <tr><th>Product</th><th>Price</th><th>Quantity</th><th>Subtotal</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($cart_items as $id => $item): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['name']); ?></td>
                            <td>Rs. <?php echo number_format($item['price'], 2); ?></td>
                            <td>
                                <input type="number" name="qty[<?php echo $id; ?>]" 
                                       value="<?php echo $item['quantity']; ?>" 
                                       min="1" style="width: 60px;">
                            </td>
                            <td>Rs. <?php echo number_format($item['price'] * $item['quantity'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div style="margin-top: 20px; text-align: right;">
                <p style="font-size: 1.2em; font-weight: bold;">
                    Grand Total: Rs. <?php echo number_format($total_amount, 2); ?>
                </p>
                <button type="submit" name="update_cart" class="edit-link"
                        style="background-color: #007bff; color: white; border: none; padding: 10px;">
                    Update Cart
                </button>
            </div>
        </form>

        <hr style="margin: 30px 0;">

        <div class="form-container" style="max-width: 100%;">
            <h3>Complete Your Order</h3>
            <?php if (!isset($_SESSION['user_id'])): ?>
                <p class="message error">
                    Please <a href="login.php">Login</a> first to place an order.
                </p>
            <?php else: ?>
                <form method="POST" action="cart.php">
                    <!-- CSRF Token for security -->
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    <input type="hidden" name="final_total" value="<?php echo $total_amount; ?>">
                    
                    <label for="card_number">Enter 9 Digit Card Number:</label>
                    <input type="text" id="card_number" name="card_number" 
                           pattern="\d{9}" maxlength="9" required>
                           
                    <button type="submit" name="place_order">
                        Place Order (Rs. <?php echo number_format($total_amount, 2); ?>)
                    </button>
                </form>
            <?php endif; ?>
        </div>

    <?php else: ?>
        <p>Your cart is empty. <a href="index.php">View Products.</a></p>
    <?php endif; ?>
</div>

<?php 
include 'includes/footer.php';
$conn->close();
?>
