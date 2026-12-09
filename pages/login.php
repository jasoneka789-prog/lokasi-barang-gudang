<?php
// Page: Login
// Penanggung jawab: Lead
// Fungsi: lihat PAGES.md

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    $isHttps      = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $cookieParams = session_get_cookie_params();
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $cookieParams['path'],
        'domain'   => $cookieParams['domain'],
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../includes/functions.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');

if (isset($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

require_once __DIR__ . '/../config/database.php';

$page_title = 'Login - Gudang Locator';
$app_name   = 'Gudang Locator';
$app_desc   = 'Pencarian Lokasi Barang di Rak Gudang';
$username   = '';
$error      = '';

$maxAttempts = 5;
$lockSeconds = 30;
$now         = time();
$lockUntil   = (int)($_SESSION['login_lock_until'] ?? 0);
if ($lockUntil > 0 && $lockUntil <= $now) {
    unset($_SESSION['login_lock_until']);
    $lockUntil = 0;
}
// Kunci juga per alamat IP (tidak bisa diakali dengan menghapus cookie)
$ipLock = login_throttle_remaining();
if ($ipLock > 0) {
    $lockUntil = max($lockUntil, $now + $ipLock);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $usernameLen = function_exists('mb_strlen') ? mb_strlen($username, 'UTF-8') : strlen($username);

    if ($lockUntil > $now) {
        $sisaDetik = $lockUntil - $now;
        $error = "Terlalu banyak percobaan login gagal. Coba lagi dalam {$sisaDetik} detik.";
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi';
    } elseif ($usernameLen > 50 || strlen($password) > 255) {
        $error = 'Username atau password salah';
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, nama, username, password_hash, role
             FROM users
             WHERE username = :username AND aktif = 1
             LIMIT 1'
        );
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            login_throttle_reset();
            unset($_SESSION['login_attempts'], $_SESSION['login_lock_until'], $_SESSION['csrf_token']);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['nama']    = $user['nama'];
            $_SESSION['role']    = $user['role'];
            redirect('dashboard.php');
        }

        $ipLockBaru = login_throttle_fail($maxAttempts, $lockSeconds);
        $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
        if ($attempts >= $maxAttempts || $ipLockBaru > 0) {
            $_SESSION['login_attempts']   = 0;
            $_SESSION['login_lock_until'] = $now + $lockSeconds;
            $error = "Terlalu banyak percobaan login gagal. Coba lagi dalam {$lockSeconds} detik.";
        } else {
            $_SESSION['login_attempts'] = $attempts;
            $error = 'Username atau password salah';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($page_title) ?></title>
  <link rel="stylesheet" href="../assets/css/main.css">
  <link rel="stylesheet" href="../assets/css/login.css">
</head>
<body class="login-standalone">
  <main class="login-page">
    <section class="login-card" aria-labelledby="login-title">
      <header class="login-header">
        <div class="login-logo" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path>
            <path d="m3.3 7 8.7 5 8.7-5"></path>
            <path d="M12 22V12"></path>
          </svg>
        </div>
        <h1 id="login-title" class="login-title"><?= e($app_name) ?></h1>
        <p class="login-subtitle"><?= e($app_desc) ?></p>
      </header>

      <?php render_flash(); ?>

      <?php if ($error !== ''): ?>
        <div id="login-error" class="alert alert-error login-alert" role="alert">
          <svg class="login-alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="12" y1="8" x2="12" y2="12"></line>
            <line x1="12" y1="16" x2="12.01" y2="16"></line>
          </svg>
          <span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="login.php" class="login-form">
        <?= csrf_field() ?>

        <div class="form-group">
          <label for="username"><?= e('Username') ?></label>
          <input
            type="text"
            id="username"
            name="username"
            value="<?= e($username) ?>"
            placeholder="Masukkan username"
            autocomplete="username"
            autocapitalize="none"
            spellcheck="false"
            maxlength="50"
            <?= $error !== '' ? 'aria-invalid="true" aria-describedby="login-error"' : '' ?>
            required
            <?= $username === '' ? 'autofocus' : '' ?>
          >
        </div>

        <div class="form-group">
          <label for="password"><?= e('Password') ?></label>
          <div class="password-wrapper">
            <input
              type="password"
              id="password"
              name="password"
              placeholder="Masukkan password"
              autocomplete="current-password"
              maxlength="255"
              <?= $error !== '' ? 'aria-invalid="true" aria-describedby="login-error"' : '' ?>
              required
              <?= $username !== '' ? 'autofocus' : '' ?>
            >
            <button
              type="button"
              id="togglePassword"
              class="toggle-password"
              aria-label="Tampilkan password"
              aria-pressed="false"
            >
              <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
              <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden>
                <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"></path>
                <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"></path>
                <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"></path>
                <line x1="2" x2="22" y1="2" y2="22"></line>
              </svg>
            </button>
          </div>
        </div>

        <button type="submit" class="btn-login"><?= e('Masuk') ?></button>
      </form>
    </section>
  </main>

  <script src="../assets/js/login.js"></script>
</body>
</html>
