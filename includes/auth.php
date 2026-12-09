<?php
// Cek login. Panggil di awal setiap page (kecuali login).
// Pakai $allowed_roles = ['admin','staf']; sebelum require untuk membatasi role.
require_once __DIR__ . '/functions.php';
start_secure_session();
send_security_headers();
register_error_handler();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Akun yang dinonaktifkan admin langsung keluar; role & nama selalu ikut data terbaru.
$stmt = $pdo->prepare('SELECT nama, role, aktif FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$auth_user = $stmt->fetch();
if (!$auth_user || (int)$auth_user['aktif'] !== 1) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}
$_SESSION['nama'] = $auth_user['nama'];
$_SESSION['role'] = $auth_user['role'];

if (isset($allowed_roles) && !in_array($_SESSION['role'], $allowed_roles, true)) {
    http_response_code(403);
    $page_title = 'Akses ditolak';
    $page_css = '';
    require __DIR__ . '/header.php';
    require __DIR__ . '/sidebar.php';
    echo '<main class="page"><div class="card"><h1>Akses ditolak</h1>'
        . '<p>Halaman ini tidak tersedia untuk role ' . e(role_label($_SESSION['role'])) . '.</p>'
        . '<a class="btn" href="dashboard.php">Kembali ke Dashboard</a></div></main>';
    require __DIR__ . '/footer.php';
    exit;
}
