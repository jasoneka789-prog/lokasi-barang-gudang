<?php
// Page: Logout
// Menghapus session secara aman setelah konfirmasi POST berproteksi CSRF,
// lalu menampilkan pesan berhasil logout sebelum kembali ke halaman login.
require_once __DIR__ . '/../includes/functions.php';
start_secure_session();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

/**
 * Hapus seluruh data session beserta cookie session di browser.
 */
function destroy_user_session(): void
{
    $_SESSION = [];
    session_unset();

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] !== '' ? $params['samesite'] : 'Lax',
        ]);
    }

    session_destroy();
}

// Pengguna belum login: tampilkan status berhasil logout jika baru keluar,
// selain itu arahkan langsung ke halaman login.
if (!isset($_SESSION['user_id'])) {
    if (($_GET['status'] ?? '') !== 'berhasil') {
        redirect('login.php');
    }
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e('Logout Berhasil - Gudang Locator') ?></title>
  <link rel="stylesheet" href="../assets/css/main.css">
  <link rel="stylesheet" href="../assets/css/logout.css">
</head>
<body class="logout-standalone">
  <main class="logout-page">
    <section class="logout-card" aria-labelledby="logout-done-title">
      <div class="logout-status-icon logout-status-icon--success" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
          <polyline points="22 4 12 14.01 9 11.01"></polyline>
        </svg>
      </div>
      <h1 id="logout-done-title" class="logout-title"><?= e('Sampai Jumpa') ?></h1>
      <p class="logout-subtitle"><?= e('Gudang Locator') ?></p>

      <div class="alert alert-success logout-alert" role="status">
        <?= e('Anda berhasil logout') ?>
      </div>

      <p class="logout-redirect-note" id="logout-countdown" data-redirect-url="login.php">
        Mengalihkan ke halaman login dalam <strong id="countdown-sec">3</strong> detik...
      </p>

      <a href="login.php" class="btn logout-btn-primary"><?= e('Masuk Kembali') ?></a>
    </section>
  </main>
  <script src="../assets/js/logout.js"></script>
</body>
</html>
    <?php
    exit;
}

// Verifikasi status akun di database agar konsisten dengan includes/auth.php
require_once __DIR__ . '/../config/database.php';

$stmt = $pdo->prepare('SELECT nama, role, aktif FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$auth_user = $stmt->fetch();
if (!$auth_user || (int)$auth_user['aktif'] !== 1) {
    destroy_user_session();
    redirect('login.php');
}
$_SESSION['nama'] = $auth_user['nama'];
$_SESSION['role'] = $auth_user['role'];

// Proses logout hanya melalui POST dengan token CSRF valid
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    destroy_user_session();
    redirect('logout.php?status=berhasil');
}

$page_title = 'Keluar';
$page_css   = 'logout';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <div class="logout-confirm-wrap">
    <section class="card logout-confirm-card" aria-labelledby="logout-confirm-title">
      <div class="logout-status-icon logout-status-icon--warn" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
          <polyline points="16 17 21 12 16 7"></polyline>
          <line x1="21" y1="12" x2="9" y2="12"></line>
        </svg>
      </div>

      <h1 id="logout-confirm-title" class="logout-confirm-title"><?= e('Keluar dari Akun?') ?></h1>
      <p class="logout-confirm-desc"><?= e('Sesi login Anda akan diakhiri dan Anda harus masuk kembali untuk mengakses aplikasi.') ?></p>

      <div class="logout-user-box">
        <span class="logout-user-label"><?= e('Akun aktif') ?></span>
        <strong class="logout-user-name"><?= e($_SESSION['nama'] ?? '') ?></strong>
        <span class="badge badge-blue"><?= e(role_label(current_role())) ?></span>
      </div>

      <form method="post" action="logout.php" class="logout-actions" id="logout-form">
        <?= csrf_field() ?>
        <a href="dashboard.php" class="btn btn-light" id="btn-cancel-logout"><?= e('Batal') ?></a>
        <button type="submit" class="btn logout-btn-danger" id="btn-confirm-logout"><?= e('Ya, Keluar') ?></button>
      </form>
    </section>
  </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
