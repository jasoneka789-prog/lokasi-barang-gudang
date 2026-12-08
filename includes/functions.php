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
    echo '<details class="cara-pakai" open data-cara-pakai="' . e($id) . '">';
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
