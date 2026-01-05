<?php
// db_connect.php - Database connection details

// SET THE TIMEZONE FOR THE ENTIRE APPLICATION
date_default_timezone_set('Africa/Nairobi');

$host = 'sql204.ezyro.com'; 
$dbname = 'ezyro_39544007_inventory_db';
$username = 'ezyro_39544007';
$password = 'be2d93f3af266';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // SET THE TIMEZONE FOR THE DATABASE SESSION
    $pdo->exec("SET time_zone='+03:00'");

} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>