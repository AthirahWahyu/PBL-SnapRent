<?php
date_default_timezone_set('Asia/Jakarta');
// Backend (Rafi' / Isya): Koneksi PDO PostgreSQL

// Pastikan .env dimuat meskipun koneksi.php dipanggil sebelum helpers.php
(function () {
    $envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (!file_exists($envFile)) return;
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        if (!str_contains($line, '=')) continue;
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (!array_key_exists($key, $_ENV) && getenv($key) === false) {
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
})();

$host     = (getenv('DB_HOST') ?: null) ?? (!empty($_ENV['DB_HOST']) ? $_ENV['DB_HOST'] : null) ?? 'localhost';
$port     = (getenv('DB_PORT') ?: null) ?? (!empty($_ENV['DB_PORT']) ? $_ENV['DB_PORT'] : null) ?? '5432';
$dbname   = (getenv('DB_NAME') ?: null) ?? (!empty($_ENV['DB_NAME']) ? $_ENV['DB_NAME'] : null) ?? 'snaprent';
$user     = (getenv('DB_USER') ?: null) ?? (!empty($_ENV['DB_USER']) ? $_ENV['DB_USER'] : null) ?? 'postgres';
$password = (getenv('DB_PASS') !== false && getenv('DB_PASS') !== '')
    ? getenv('DB_PASS')
    : ($_ENV['DB_PASS'] ?? '');

try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$dbname", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi gagal: " . $e->getMessage());
}
?>
