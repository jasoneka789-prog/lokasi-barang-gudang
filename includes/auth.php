<?php
// Cek login. Panggil di awal setiap page (kecuali login).
// Pakai $allowed_roles = ['admin','staf']; sebelum require untuk membatasi role.
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (isset($allowed_roles) && !in_array($_SESSION['role'], $allowed_roles, true)) {
    http_response_code(403);
    die('Akses ditolak.');
}
