<?php
// Salin file ini menjadi config/database.php lalu isi kredensial lokal Anda.
// config/database.php sudah di-ignore git.
$db_host = 'localhost';
$db_name = 'gudang_locator';
$db_user = 'root';
$db_pass = '';

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $ex) {
    die('Koneksi database gagal.');
}
