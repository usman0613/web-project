<?php
$servername = "localhost";
$username = "u846906141_grocery_db";       
$password = "Usman909@";           
$dbname = "u846906141_grocery_db"; 

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>