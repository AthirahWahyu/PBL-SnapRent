<?php
// Backend (Rafi' / Isya): Koneksi PDO PostgreSQL
$host = '';
$port = '';
$dbname = '';
$user = '';
$password = '';
try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$dbname", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi gagal: " . $e->getMessage());
}
?>