<?php
session_start();
include 'includes/db_connect.php';

header('Content-Type: application/json');

// ⭐ INITIAL USER BALANCE SET (only once)
if (!isset($_SESSION['balance'])) {
    $_SESSION['balance'] = 50000; // Hard-coded starting balance
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['product_id'])) {
    
    $product_id = (int)$_POST['product_id'];

    $sql = "SELECT id, name, price, stock FROM product WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    $stmt->close();
    $conn->close();

    if ($product && $product['stock'] > 0) {
        
        // ⭐ CART INITIALIZE
        if (!isset($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }

        // ⭐ ADD TO CART LOGIC
        if (isset($_SESSION['cart'][$product_id])) {
            $_SESSION['cart'][$product_id]['quantity'] += 1;
        } else {
            $_SESSION['cart'][$product_id] = [
                'id' => $product['id'],
                'name' => $product['name'],
                'price' => $product['price'],
                'quantity' => 1,
            ];
        }

        // ⭐ SEND UPDATED CART COUNT + CURRENT BALANCE
        echo json_encode([
            'status' => 'success',
            'message' => $product['name'] . ' has been added to your cart.',
            'cart_count' => count($_SESSION['cart']),
            'balance' => $_SESSION['balance']
        ]);
        exit;

    } else {
        echo json_encode([
            'status' => 'error',
            'message' => '❌ The product is out of stock or unavailable.'
        ]);
        exit;
    }
} else {
    echo json_encode([
        'status' => 'error',
        'message' => '❌ Invalid request.'
    ]);
    exit;
}
?>
