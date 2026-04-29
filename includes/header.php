<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grocery Shop</title>
    <link rel="stylesheet" href="assets/css/style.css">
    </head>
<body>
    <header class="main-header">
        <div class="logo">
            <h1><a href="index.php">🛒 Grocery Shop</a></h1> 
        </div>
        <nav class="nav-menu">
            <a href="index.php">Home</a>
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="profile.php">👤 <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></a>
                <a href="orders.php">📦 Orders</a>
            <?php endif; ?>
            <a href="admin/index.php">Admin</a>
            <?php if (!isset($_SESSION['user_id'])): ?>
                <a href="register.php">Register</a>
            <?php endif; ?>
            <a href="cart.php">Cart (0)</a>
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="logout.php" style="background-color: #dc3545;">Logout</a>
            <?php endif; ?>
        </nav>
    </header>
    <main>