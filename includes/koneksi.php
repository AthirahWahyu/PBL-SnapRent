<?php
// Backend (Rafi' / Isya): Koneksi PDO PostgreSQL
$host     = (getenv('DB_HOST') ?: null) ?? ($_ENV['DB_HOST'] ?: null) ?? 'localhost';
$port     = (getenv('DB_PORT') ?: null) ?? ($_ENV['DB_PORT'] ?: null) ?? '5432';
$dbname   = (getenv('DB_NAME') ?: null) ?? ($_ENV['DB_NAME'] ?: null) ?? 'raden';
$user     = (getenv('DB_USER') ?: null) ?? ($_ENV['DB_USER'] ?: null) ?? 'postgres';
$password = (getenv('DB_PASS') !== false && getenv('DB_PASS') !== '')
    ? getenv('DB_PASS')
    : ((!empty($_ENV['DB_PASS'])) ? $_ENV['DB_PASS'] : '1234');
try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$dbname", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi gagal: " . $e->getMessage());
}
?>