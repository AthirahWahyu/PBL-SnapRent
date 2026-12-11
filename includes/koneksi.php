<?php
// Backend (Rafi' / Isya): Koneksi PDO PostgreSQL
$host = 'localhost';
$port = '5432';
$dbname = 'snaprent';
$user = 'postgres';
$password = 'postgres';
try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$dbname", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi gagal: " . $e->getMessage());
}
?>