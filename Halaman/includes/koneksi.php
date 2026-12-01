<?php
// Membaca konfigurasi PostgreSQL dari environment; nilai di kanan digunakan sebagai fallback lokal.
$host = getenv('DB_HOST') ?: 'localhost';
$port = getenv('DB_PORT') ?: '5432';
$db   = getenv('DB_NAME') ?: 'servitory';
$user = getenv('DB_USER') ?: 'postgres';
$pass = getenv('DB_PASS') ?: 'postgres';
$sslmode = getenv('DB_SSLMODE') ?: 'require';

try {
    // Membuat koneksi PDO PostgreSQL yang digunakan seluruh halaman aplikasi.
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$db", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    $message = "Koneksi database gagal: " . $e->getMessage();
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
    die($message);
}
