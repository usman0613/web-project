<?php
// Session already started in main pages, no need to start here
?>

    </main>
    <footer>
        <p>&copy; <?php echo date("Y"); ?> Grocery Shop. All rights reserved.</p>
    </footer>
    
    <script>
        function updateCartCount(count) {
            const cartLink = document.querySelector('.nav-menu a[href="cart.php"]');
            if (cartLink) {
                cartLink.textContent = `Cart (${count})`;
            }
        }
        
        function addToCart(productId) {
            fetch('add_to_cart.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `product_id=${productId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    alert(data.message);
                    updateCartCount(data.cart_count); 
                } else {
                    alert(data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error adding product to cart');
            });
        }
        
        // Update cart count on page load
        document.addEventListener('DOMContentLoaded', function() {
            var cartCount = <?php echo isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0; ?>;
            updateCartCount(cartCount);
        });
    </script>
</body>
</html>