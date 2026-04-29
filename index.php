<?php 
include 'includes/db_connect.php';
include 'includes/config.php';
include 'includes/header.php';

// Get search, filter, and sort parameters
$search = sanitizeInput($_GET['search'] ?? '');
$category = sanitizeInput($_GET['category'] ?? '');
$sort = sanitizeInput($_GET['sort'] ?? 'name');

// Build dynamic SQL query
$sql = "SELECT id, name, description, price, category, image_url, stock FROM product WHERE stock > 0";
$params = [];
$types = '';

// Add search filter
if (!empty($search)) {
    $sql .= " AND (name LIKE ? OR description LIKE ?)";
    $search_param = "%" . $search . "%";
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "ss";
}

// Add category filter
if (!empty($category)) {
    $sql .= " AND category = ?";
    $params[] = $category;
    $types .= "s";
}

// Add sorting
$allowed_sorts = ['name', 'price', 'price_desc'];
if (in_array($sort, $allowed_sorts)) {
    if ($sort === 'price') {
        $sql .= " ORDER BY price ASC";
    } elseif ($sort === 'price_desc') {
        $sql .= " ORDER BY price DESC";
    } else {
        $sql .= " ORDER BY name ASC";
    }
}

$sql .= " LIMIT 20";

// Prepare and execute query
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();

// Get unique categories for filter
$categories_sql = "SELECT DISTINCT category FROM product WHERE stock > 0 ORDER BY category";
$categories_result = $conn->query($categories_sql);
$categories = [];
if ($categories_result) {
    while ($cat_row = $categories_result->fetch_assoc()) {
        $categories[] = $cat_row['category'];
    }
}
?>

<div class="hero-section">
    <h2>Fresh Groceries, Delivered to Your Doorstep!</h2>
</div>

<section style="padding: 20px 5%;">
    <h2 style="text-align: center; color: #4CAF50; margin-bottom: 25px;">Our Products</h2>
    
    <!-- Search and Filter Section -->
    <div style="background: #f9f9f9; padding: 20px; border-radius: 8px; margin-bottom: 30px;">
        <form method="GET" action="index.php" style="display: flex; gap: 15px; flex-wrap: wrap; align-items: flex-end;">
            <div style="flex: 1; min-width: 200px;">
                <label for="search" style="display: block; margin-bottom: 5px; font-weight: bold;">🔍 Search Products:</label>
                <input type="text" id="search" name="search" placeholder="Search by name or description..." value="<?php echo htmlspecialchars($search); ?>" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px;">
            </div>
            
            <div>
                <label for="category" style="display: block; margin-bottom: 5px; font-weight: bold;">Category:</label>
                <select id="category" name="category" style="padding: 10px; border: 1px solid #ddd; border-radius: 4px;">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $category === $cat ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label for="sort" style="display: block; margin-bottom: 5px; font-weight: bold;">Sort By:</label>
                <select id="sort" name="sort" style="padding: 10px; border: 1px solid #ddd; border-radius: 4px;">
                    <option value="name" <?php echo $sort === 'name' ? 'selected' : ''; ?>>Name (A-Z)</option>
                    <option value="price" <?php echo $sort === 'price' ? 'selected' : ''; ?>>Price (Low to High)</option>
                    <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>Price (High to Low)</option>
                </select>
            </div>
            
            <button type="submit" style="padding: 10px 20px; background: #4CAF50; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">
                Apply Filters
            </button>
            
            <?php if (!empty($search) || !empty($category)): ?>
                <a href="index.php" style="padding: 10px 20px; background: #f44336; color: white; border: none; border-radius: 4px; text-decoration: none; font-weight: bold;">
                    Clear
                </a>
            <?php endif; ?>
        </form>
    </div>

    <div class="product-grid">
        
        <?php
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                // Construct image path from uploads folder
                $image_path = "assets/images/uploads/" . (isset($row['image_url']) && !empty($row['image_url']) ? htmlspecialchars($row['image_url']) : 'placeholder.jpg');
                
                // Check if image exists, use placeholder if not
                if (!file_exists($image_path)) {
                    $image_path = "assets/images/placeholder.jpg";
                }
                
                $description = isset($row['description']) ? substr($row['description'], 0, 80) . '...' : '';
                ?>
                <div class="product-card">
                    <img src="<?php echo htmlspecialchars($image_path); ?>" alt="<?php echo htmlspecialchars($row['name']); ?>" onerror="this.src='assets/images/placeholder.jpg'">
                    <h3><?php echo htmlspecialchars($row['name']); ?></h3>
                    <p style="font-size: 0.9em; color: #666; margin: 5px 0;"><?php echo $description; ?></p>
                    <p style="color: #4CAF50; font-size: 0.85em;">📦 Stock: <?php echo $row['stock']; ?></p>
                    <p style="font-size: 1.2em; color: #333; font-weight: bold; margin: 10px 0;">Rs. <?php echo number_format($row['price'], 2); ?></p>
                    <button onclick="addToCart(<?php echo $row['id']; ?>)" style="width: 100%; padding: 10px; background: #4CAF50; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">
                        🛒 Add to Cart
                    </button>
                </div>
                <?php
            }
        } 
        else {
            echo "<p style='grid-column: 1 / -1; text-align: center; font-size: 1.2em; color: #666;'>No products found matching your criteria.</p>";
        }
        ?>

    </div>
</section>

<?php 
include 'includes/footer.php'; 
$conn->close();
?>