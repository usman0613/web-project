<?php
session_start();
session_unset(); // remove session variables
session_destroy(); // Session destroy
header("Location: index.php"); // redirect to login page
exit();
?>