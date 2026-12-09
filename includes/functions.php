<?php
// Helper umum (dipegang Lead)

/** Escape teks sebelum ditampilkan di HTML (cegah XSS). */
function e($str)
{
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

/** Pindah ke halaman lain lalu hentikan script. */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Simpan pesan sekali tampil (muncul di halaman berikutnya). $type: success | error */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Tampilkan lalu hapus semua pesan flash. Panggil di dalam <main>. */
function render_flash(): void
{
    if (empty($_SESSION['flash'])) {
        return;
    }
    foreach ($_SESSION['flash'] as $f) {
        $cls = $f['type'] === 'success' ? 'alert-success' : 'alert-error';
        echo '<div class="alert ' . $cls . '" role="alert">' . e($f['message']) . '</div>';
    }
    unset($_SESSION['flash']);
}

/** Token CSRF untuk setiap form POST. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Input tersembunyi berisi token CSRF, taruh di dalam setiap <form method="post">. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Tolak request POST yang tokennya tidak cocok. */
function csrf_check(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        die('Permintaan tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

/** Role user yang sedang login: admin | staf | atasan */
function current_role(): string
{
    return (string)($_SESSION['role'] ?? '');
}

function has_role(string ...$roles): bool
{
    return in_array(current_role(), $roles, true);
}

function role_label(string $role): string
{
    $labels = ['admin' => 'Admin', 'staf' => 'Staf Gudang', 'atasan' => 'Atasan'];
    return $labels[$role] ?? $role;
}

/** Waktu sekarang format database (Y-m-d H:i:s), zona Asia/Jakarta. */
function now_db(): string
{
    return (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
}

/** Tanggal hari ini (Y-m-d), zona Asia/Jakarta. */
function today_db(): string
{
    return (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
}

/** "2026-12-08 14:30:00" -> "8 Des 2026 14:30" */
function format_waktu(?string $dt, bool $withTime = true): string
{
    if ($dt === null || $dt === '') {
        return '-';
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return $dt;
    }
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $out = date('j', $ts) . ' ' . $bulan[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
    return $withTime ? $out . ' ' . date('H:i', $ts) : $out;
}

/** Angka dengan pemisah ribuan titik: 1250 -> "1.250" */
function angka($n, int $desimal = 0): string
{
    return number_format((float)$n, $desimal, ',', '.');
}

/** Kode rak dari zona, baris, level: ("a", "2", "3") -> "A-02-3" */
function kode_rak(string $zona, string $baris, string $level): string
{
    $zona  = strtoupper(trim($zona));
    $baris = trim($baris);
    if (ctype_digit($baris)) {
        $baris = str_pad($baris, 2, '0', STR_PAD_LEFT);
    }
    return $zona . '-' . strtoupper($baris) . '-' . strtoupper(trim($level));
}

/** Ambil bilangan bulat positif dari input, atau null. */
function int_input($value): ?int
{
    if (is_int($value)) {
        return $value;
    }
    if (!is_string($value) || !preg_match('/^\d+$/', trim($value))) {
        return null;
    }
    return (int)trim($value);
}

/** Ambil angka desimal (boleh pakai koma) dari input, atau null jika kosong/tidak valid. */
function decimal_input($value): ?float
{
    if (!is_string($value)) {
        return null;
    }
    $value = str_replace(',', '.', trim($value));
    if ($value === '' || !is_numeric($value) || (float)$value < 0) {
        return null;
    }
    return round((float)$value, 2);
}

/** Ubah input datetime-local ("2026-12-08T14:30") ke format database, atau null. */
function datetime_input($value): ?string
{
    if (!is_string($value) || trim($value) === '') {
        return null;
    }
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', trim($value), new DateTimeZone('Asia/Jakarta'));
    return $dt ? $dt->format('Y-m-d H:i:s') : null;
}

/** Validasi tanggal Y-m-d dari filter, atau null. */
function date_input($value): ?string
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $value);
    return $dt && $dt->format('Y-m-d') === $value ? $value : null;
}

/**
 * Pagination sederhana. Mengembalikan [halaman, offset, total_halaman].
 */
function paginate(int $total, int $perPage = 10): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = int_input($_GET['hal'] ?? '1') ?? 1;
    $page  = min(max(1, $page), $pages);
    return [$page, ($page - 1) * $perPage, $pages];
}

/** Link halaman 1..n dengan mempertahankan query string lain. */
function render_pagination(int $page, int $pages): void
{
    if ($pages <= 1) {
        return;
    }
    echo '<nav class="pagination" aria-label="Halaman">';
    for ($i = 1; $i <= $pages; $i++) {
        $query = array_merge($_GET, ['hal' => $i]);
        $url = '?' . http_build_query($query);
        $cls = $i === $page ? ' class="is-active" aria-current="page"' : '';
        echo '<a href="' . e($url) . '"' . $cls . '>' . $i . '</a>';
    }
    echo '</nav>';
}

/**
 * Kotak "Cara pakai" di atas halaman, untuk karyawan baru.
 * $langkah: daftar langkah singkat. Bisa disembunyikan; pilihan diingat di browser.
 */
function render_cara_pakai(string $id, array $langkah, string $judul = 'Cara pakai halaman ini'): void
{
    echo '<details class="cara-pakai" data-cara-pakai="' . e($id) . '">';
    echo '<summary>' . e($judul) . '</summary><ol>';
    foreach ($langkah as $l) {
        echo '<li>' . e($l) . '</li>';
    }
    echo '</ol><p class="cara-pakai-foot"><a href="panduan.php">Lihat panduan lengkap</a>'
        . ' · <button type="button" class="link-btn" data-cara-pakai-tutup>Sudah paham, sembunyikan</button></p>';
    echo '</details>';
}

/** Arti kode rak untuk orang awam: "A-02-3" -> "Zona A, baris 02, level 3 (rak ke-3 dari bawah)" */
function jelaskan_rak(string $zona, string $baris, string $level): string
{
    $lv = (int)$level;
    $posisi = $lv === 1 ? 'paling bawah' : 'susun ke-' . $lv . ' dari bawah';
    return 'Zona ' . $zona . ', baris ' . $baris . ', level ' . $level . ' (' . $posisi . ')';
}

/**
 * Mulai session dengan pengaturan cookie yang aman (HttpOnly, SameSite, strict mode).
 */
function start_secure_session(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $params  = session_get_cookie_params();
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Header keamanan dasar untuk setiap halaman: cegah clickjacking, MIME sniffing,
 * dan halaman berisi data tersimpan di cache browser setelah logout.
 */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

/**
 * Error tak terduga (misalnya tabel belum di-import) tidak boleh menampilkan
 * detail query, nama tabel, atau lokasi file ke pengguna. Detailnya tetap
 * tercatat di log server (terminal Laragon / error.log) untuk developer.
 */
function register_error_handler(): void
{
    set_exception_handler(static function (Throwable $ex): void {
        error_log('[gudang-locator] ' . get_class($ex) . ': ' . $ex->getMessage() . ' di ' . $ex->getFile() . ':' . $ex->getLine());
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Terjadi kesalahan</title><link rel="stylesheet" href="../assets/css/main.css"></head>'
            . '<body class="app"><main class="page" style="margin:0 auto;max-width:560px"><div class="card">'
            . '<h1>Terjadi kesalahan</h1><p>Maaf, permintaan tidak bisa diproses. Coba muat ulang halaman.</p>'
            . '<p class="small muted">Kalau terus terjadi, laporkan ke admin. Pastikan database sudah di-import dari <code>database/schema.sql</code>.</p>'
            . '<a class="btn" href="dashboard.php">Kembali ke Dashboard</a></div></main></body></html>';
    });
}

/**
 * Pembatas percobaan login per alamat IP, disimpan di file sementara server.
 * Tidak bisa diakali dengan menghapus cookie seperti pembatas berbasis session.
 */
function login_throttle_file(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gudang_login_' . hash('sha256', $ip) . '.json';
}

/** Sisa detik terkunci untuk IP ini (0 = tidak terkunci). */
function login_throttle_remaining(): int
{
    $file = login_throttle_file();
    if (!is_file($file)) {
        return 0;
    }
    $data = json_decode((string)@file_get_contents($file), true);
    $until = (int)($data['until'] ?? 0);
    return max(0, $until - time());
}

/** Catat login gagal. Mengembalikan lama kunci (detik) jika batas tercapai, selain itu 0. */
function login_throttle_fail(int $maxAttempts = 5, int $lockSeconds = 60): int
{
    $file = login_throttle_file();
    $data = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
    $attempts = (int)($data['attempts'] ?? 0) + 1;
    $lock = 0;
    if ($attempts >= $maxAttempts) {
        $lock = $lockSeconds;
        $data = ['attempts' => 0, 'until' => time() + $lockSeconds];
    } else {
        $data = ['attempts' => $attempts, 'until' => 0];
    }
    @file_put_contents($file, json_encode($data), LOCK_EX);
    return $lock;
}

/** Hapus catatan login gagal setelah login berhasil. */
function login_throttle_reset(): void
{
    $file = login_throttle_file();
    if (is_file($file)) {
        @unlink($file);
    }
}

/** Batas wajar jumlah per transaksi, supaya angka berlebihan tidak membuat error database. */
const MAX_JUMLAH = 1000000;
const MAX_BERAT  = 9999999;
