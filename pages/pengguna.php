<?php
// Page: Manajemen Pengguna
// Fungsi: daftar pengguna, pencarian & filter live, serta CRUD pengguna via AJAX/PDO.
$allowed_roles = ['admin'];
require_once __DIR__ . '/../includes/auth.php';

$roles = [
    'admin'  => 'Admin',
    'staf'   => 'Staf Gudang',
    'atasan' => 'Atasan',
];
$myId = (int)$_SESSION['user_id'];

/**
 * Cek apakah kolom terakhir_login / last_login tersedia pada tabel users.
 */
function users_last_login_column(PDO $pdo): ?string
{
    $stmt = $pdo->prepare(
        "SELECT COLUMN_NAME
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'users'
           AND COLUMN_NAME IN ('terakhir_login', 'last_login')
         LIMIT 1"
    );
    $stmt->execute();
    $col = $stmt->fetchColumn();
    if (is_string($col) && in_array($col, ['terakhir_login', 'last_login'], true)) {
        return $col;
    }
    return null;
}

/**
 * Ambil daftar pengguna berdasarkan kata kunci, role, dan status menggunakan PDO prepared statement.
 *
 * @return array<int, array<string, mixed>>
 */
function fetch_users(PDO $pdo, string $q, string $role, string $status, ?string $loginCol, array $roles, int $myId): array
{
    $loginExpr = $loginCol !== null ? 'u.' . $loginCol . ' AS terakhir_login' : 'NULL AS terakhir_login';
    $sql = "
        SELECT
            u.id,
            u.nama,
            u.username,
            u.role,
            u.aktif,
            u.created_at,
            {$loginExpr},
            (SELECT COUNT(*) FROM transaksi t WHERE t.user_id = u.id) AS jml_transaksi
        FROM users u
    ";

    $conditions = [];
    $params = [];

    if ($q !== '') {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
        $like = '%' . $escaped . '%';
        $conditions[] = "(u.nama LIKE :q_nama ESCAPE '!' OR u.username LIKE :q_username ESCAPE '!')";
        $params[':q_nama'] = $like;
        $params[':q_username'] = $like;
    }

    if ($role !== '' && isset($roles[$role])) {
        $conditions[] = 'u.role = :role';
        $params[':role'] = $role;
    }

    if ($status === '1' || $status === '0') {
        $conditions[] = 'u.aktif = :aktif';
        $params[':aktif'] = (int)$status;
    }

    if ($conditions) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= ' ORDER BY u.aktif DESC, u.nama ASC, u.id ASC';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $result = [];
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $aktif = (int)$row['aktif'];
        $terakhirLogin = $row['terakhir_login'] !== null ? (string)$row['terakhir_login'] : null;
        $result[] = [
            'id'                       => $id,
            'nama'                     => (string)$row['nama'],
            'username'                 => (string)$row['username'],
            'role'                     => (string)$row['role'],
            'role_label'               => $roles[$row['role']] ?? (string)$row['role'],
            'aktif'                    => $aktif,
            'terakhir_login'           => $terakhirLogin,
            'terakhir_login_formatted' => format_waktu($terakhirLogin),
            'jml_transaksi'            => (int)$row['jml_transaksi'],
            'is_self'                  => $id === $myId,
        ];
    }

    return $result;
}

/**
 * Kirim respons JSON dan hentikan eksekusi.
 */
function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Hitung jumlah admin lain yang masih aktif.
 */
function count_other_active_admins(PDO $pdo, int $excludeId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND aktif = 1 AND id <> ?");
    $stmt->execute([$excludeId]);
    return (int)$stmt->fetchColumn();
}

$loginCol = users_last_login_column($pdo);

// Endpoint AJAX GET: pencarian & filter live tanpa reload halaman
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['ajax'] ?? '') === 'list') {
    if (!has_role('admin')) {
        json_response(['ok' => false, 'message' => 'Akses ditolak.'], 403);
    }

    $q = trim((string)($_GET['q'] ?? ''));
    $role = trim((string)($_GET['role'] ?? ''));
    $status = trim((string)($_GET['status'] ?? ''));

    try {
        $users = fetch_users($pdo, $q, $role, $status, $loginCol, $roles, $myId);
        json_response([
            'ok'    => true,
            'users' => $users,
            'total' => count($users),
        ]);
    } catch (PDOException $ex) {
        json_response(['ok' => false, 'message' => 'Gagal memuat data pengguna.'], 500);
    }
}

// Endpoint POST (AJAX fetch / fallback form): tambah, edit, ubah status, dan hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = (($_POST['ajax'] ?? '') === '1')
        || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

    if (!has_role('admin')) {
        if ($isAjax) {
            json_response(['ok' => false, 'message' => 'Hanya admin yang dapat mengelola pengguna.'], 403);
        }
        http_response_code(403);
        die('Akses ditolak.');
    }

    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        if ($isAjax) {
            json_response(['ok' => false, 'message' => 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.'], 400);
        }
        csrf_check();
    }

    $aksi = trim((string)($_POST['aksi'] ?? ''));
    $id = int_input($_POST['id'] ?? '');

    try {
        if ($aksi === 'simpan') {
            $nama = trim((string)($_POST['nama'] ?? ''));
            $username = strtolower(trim((string)($_POST['username'] ?? '')));
            $role = trim((string)($_POST['role'] ?? ''));
            $aktifRaw = (string)($_POST['aktif'] ?? '1');
            $aktif = $aktifRaw === '0' ? 0 : 1;
            $password = (string)($_POST['password'] ?? '');

            $errors = [];
            if ($nama === '' || mb_strlen($nama) > 100) {
                $errors[] = 'Nama lengkap wajib diisi (maksimal 100 karakter).';
            }
            if (!preg_match('/^[a-z0-9_.]{3,50}$/', $username)) {
                $errors[] = 'Username harus 3-50 karakter (huruf kecil, angka, titik, atau garis bawah).';
            }
            if (!isset($roles[$role])) {
                $errors[] = 'Pilih role yang valid.';
            }
            if ($id === null) {
                if (strlen($password) < 6) {
                    $errors[] = 'Password wajib diisi minimal 6 karakter.';
                }
            } elseif ($password !== '' && strlen($password) < 6) {
                $errors[] = 'Password baru minimal 6 karakter.';
            }

            if ($id === $myId) {
                if ($role !== 'admin') {
                    $errors[] = 'Anda tidak dapat mengubah role akun sendiri.';
                }
                if ($aktif !== 1) {
                    $errors[] = 'Anda tidak dapat menonaktifkan akun sendiri.';
                }
            }

            if (!$errors && $id !== null) {
                $stmt = $pdo->prepare('SELECT id, role, aktif FROM users WHERE id = ?');
                $stmt->execute([$id]);
                $existing = $stmt->fetch();
                if (!$existing) {
                    if ($isAjax) {
                        json_response(['ok' => false, 'message' => 'Pengguna tidak ditemukan.'], 404);
                    }
                    flash('error', 'Pengguna tidak ditemukan.');
                    redirect('pengguna.php');
                }
                if ($existing['role'] === 'admin' && ($role !== 'admin' || $aktif === 0)) {
                    if (count_other_active_admins($pdo, $id) === 0) {
                        $errors[] = 'Minimal harus ada satu akun admin yang aktif.';
                    }
                }
            }

            if (!$errors) {
                $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
                $stmt->execute([$username, $id ?? 0]);
                if ($stmt->fetch()) {
                    $errors[] = 'Username "' . $username . '" sudah digunakan.';
                }
            }

            if ($errors) {
                $msg = implode(' ', $errors);
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg, 'errors' => $errors], 422);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            if ($id !== null) {
                if ($password !== '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare(
                        'UPDATE users
                         SET nama = :nama, username = :username, role = :role, aktif = :aktif, password_hash = :password_hash
                         WHERE id = :id'
                    );
                    $stmt->execute([
                        ':nama'          => $nama,
                        ':username'      => $username,
                        ':role'          => $role,
                        ':aktif'         => $aktif,
                        ':password_hash' => $hash,
                        ':id'            => $id,
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE users
                         SET nama = :nama, username = :username, role = :role, aktif = :aktif
                         WHERE id = :id'
                    );
                    $stmt->execute([
                        ':nama'     => $nama,
                        ':username' => $username,
                        ':role'     => $role,
                        ':aktif'    => $aktif,
                        ':id'       => $id,
                    ]);
                }

                if ($id === $myId) {
                    $_SESSION['nama'] = $nama;
                }
                $msg = 'Data pengguna "' . $nama . '" berhasil diperbarui.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'INSERT INTO users (nama, username, password_hash, role, aktif)
                     VALUES (:nama, :username, :password_hash, :role, :aktif)'
                );
                $stmt->execute([
                    ':nama'          => $nama,
                    ':username'      => $username,
                    ':password_hash' => $hash,
                    ':role'          => $role,
                    ':aktif'         => $aktif,
                ]);
                $msg = 'Pengguna "' . $nama . '" berhasil ditambahkan.';
            }

            if ($isAjax) {
                json_response(['ok' => true, 'message' => $msg]);
            }
            flash('success', $msg);
            redirect('pengguna.php');
        }

        if ($aksi === 'status') {
            if ($id === null) {
                $msg = 'ID pengguna tidak valid.';
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg], 400);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            $stmt = $pdo->prepare('SELECT id, nama, role, aktif FROM users WHERE id = ?');
            $stmt->execute([$id]);
            $u = $stmt->fetch();

            if (!$u) {
                $msg = 'Pengguna tidak ditemukan.';
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg], 404);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            if ($id === $myId) {
                $msg = 'Anda tidak dapat menonaktifkan akun sendiri.';
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg], 422);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            $baru = (int)$u['aktif'] === 1 ? 0 : 1;
            if ($baru === 0 && $u['role'] === 'admin' && count_other_active_admins($pdo, $id) === 0) {
                $msg = 'Minimal harus ada satu akun admin yang aktif.';
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg], 422);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            $stmt = $pdo->prepare('UPDATE users SET aktif = ? WHERE id = ?');
            $stmt->execute([$baru, $id]);

            $msg = 'Akun "' . $u['nama'] . '"' . ($baru === 1 ? ' diaktifkan.' : ' dinonaktifkan.');
            if ($isAjax) {
                json_response(['ok' => true, 'message' => $msg]);
            }
            flash('success', $msg);
            redirect('pengguna.php');
        }

        if ($aksi === 'hapus') {
            if ($id === null) {
                $msg = 'ID pengguna tidak valid.';
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg], 400);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            $stmt = $pdo->prepare('SELECT id, nama, role, aktif FROM users WHERE id = ?');
            $stmt->execute([$id]);
            $u = $stmt->fetch();

            if (!$u) {
                $msg = 'Pengguna tidak ditemukan.';
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg], 404);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            if ($id === $myId) {
                $msg = 'Anda tidak dapat menghapus akun sendiri.';
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg], 422);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            $stmt = $pdo->prepare('SELECT COUNT(*) FROM transaksi WHERE user_id = ?');
            $stmt->execute([$id]);
            $jmlTransaksi = (int)$stmt->fetchColumn();
            if ($jmlTransaksi > 0) {
                $msg = 'Pengguna "' . $u['nama'] . '" memiliki riwayat transaksi sehingga tidak bisa dihapus. Gunakan tombol Nonaktifkan.';
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg], 409);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            if ($u['role'] === 'admin' && (int)$u['aktif'] === 1 && count_other_active_admins($pdo, $id) === 0) {
                $msg = 'Tidak dapat menghapus satu-satunya akun admin yang aktif.';
                if ($isAjax) {
                    json_response(['ok' => false, 'message' => $msg], 422);
                }
                flash('error', $msg);
                redirect('pengguna.php');
            }

            $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $stmt->execute([$id]);

            $msg = 'Pengguna "' . $u['nama'] . '" berhasil dihapus.';
            if ($isAjax) {
                json_response(['ok' => true, 'message' => $msg]);
            }
            flash('success', $msg);
            redirect('pengguna.php');
        }

        if ($isAjax) {
            json_response(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
        }
        flash('error', 'Aksi tidak dikenal.');
        redirect('pengguna.php');
    } catch (PDOException $ex) {
        if ($isAjax) {
            json_response(['ok' => false, 'message' => 'Terjadi kesalahan pada database.'], 500);
        }
        flash('error', 'Terjadi kesalahan pada database.');
        redirect('pengguna.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$filterRole = trim((string)($_GET['role'] ?? ''));
$filterStatus = trim((string)($_GET['status'] ?? ''));

$daftar = [];
$loadError = '';
try {
    $daftar = fetch_users($pdo, $q, $filterRole, $filterStatus, $loginCol, $roles, $myId);
} catch (PDOException $ex) {
    $loadError = 'Gagal memuat daftar pengguna.';
}

$hasActiveFilter = $q !== '' || $filterRole !== '' || $filterStatus !== '';
$page_title = 'Pengguna';
$page_css = 'pengguna';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page pengguna-page" data-csrf-token="<?= e(csrf_token()) ?>">
  <header class="page-header pengguna-header">
    <div>
      <h1>Pengguna</h1>
      <p>Kelola akun pengguna, role akses, dan status aktif tanpa mengganggu riwayat transaksi.</p>
    </div>
    <div class="pengguna-header-actions">
      <button type="button" class="btn" id="btn-tambah-pengguna">+ Tambah Pengguna</button>
    </div>
  </header>

  <?php render_flash(); ?>

  <?php if ($loadError !== ''): ?>
    <div class="alert alert-error" role="alert"><?= e($loadError) ?></div>
  <?php endif; ?>

  <div id="pengguna-alert" class="alert" role="alert" hidden></div>

  <section class="card pengguna-card" aria-label="Daftar pengguna">
    <form id="filter-form" class="toolbar pengguna-toolbar" method="get" action="pengguna.php" autocomplete="off" role="search">
      <div class="field pengguna-search-field">
        <label for="filter-q">Cari pengguna</label>
        <input
          class="input"
          type="search"
          id="filter-q"
          name="q"
          value="<?= e($q) ?>"
          placeholder="Cari nama lengkap atau username..."
        >
      </div>

      <div class="field pengguna-filter-field">
        <label for="filter-role">Role</label>
        <select class="select" id="filter-role" name="role">
          <option value="">Semua Role</option>
          <?php foreach ($roles as $val => $label): ?>
            <option value="<?= e($val) ?>"<?= $filterRole === $val ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field pengguna-filter-field">
        <label for="filter-status">Status</label>
        <select class="select" id="filter-status" name="status">
          <option value="">Semua Status</option>
          <option value="1"<?= $filterStatus === '1' ? ' selected' : '' ?>>Aktif</option>
          <option value="0"<?= $filterStatus === '0' ? ' selected' : '' ?>>Nonaktif</option>
        </select>
      </div>

      <button type="button" class="btn btn-light" id="btn-reset-filter"<?= $hasActiveFilter ? '' : ' hidden' ?>>Reset</button>
    </form>

    <div class="pengguna-meta">
      <span id="pengguna-count" class="small muted" aria-live="polite">Menampilkan <?= count($daftar) ?> pengguna</span>
    </div>

    <div class="table-wrap pengguna-table-wrap">
      <table class="table pengguna-table">
        <thead>
          <tr>
            <th>Nama Lengkap</th>
            <th>Username</th>
            <th>Role</th>
            <th>Status</th>
            <th>Terakhir Login</th>
            <th class="actions">Aksi</th>
          </tr>
        </thead>
        <tbody id="pengguna-tbody">
          <?php if (!$daftar): ?>
            <tr>
              <td colspan="6" class="table-empty">Pengguna tidak ditemukan</td>
            </tr>
          <?php else: ?>
            <?php foreach ($daftar as $u): ?>
              <?php
                $roleBadgeClass = $u['role'] === 'admin'
                    ? 'badge-blue'
                    : ($u['role'] === 'atasan' ? 'badge-amber' : 'badge-gray');
                $isActive = $u['aktif'] === 1;
              ?>
              <tr class="<?= $isActive ? '' : 'is-inactive' ?>">
                <td>
                  <strong><?= e($u['nama']) ?></strong>
                  <?php if ($u['is_self']): ?>
                    <span class="badge badge-blue">Anda</span>
                  <?php endif; ?>
                </td>
                <td><code>@<?= e($u['username']) ?></code></td>
                <td>
                  <span class="badge <?= $roleBadgeClass ?>"><?= e($u['role_label']) ?></span>
                </td>
                <td>
                  <span class="badge <?= $isActive ? 'badge-green' : 'badge-gray' ?>">
                    <?= $isActive ? 'Aktif' : 'Nonaktif' ?>
                  </span>
                </td>
                <td class="muted"><?= e($u['terakhir_login_formatted']) ?></td>
                <td class="actions">
                  <div class="action-buttons">
                    <button
                      type="button"
                      class="btn btn-light btn-sm js-edit-user"
                      data-id="<?= (int)$u['id'] ?>"
                      data-nama="<?= e($u['nama']) ?>"
                      data-username="<?= e($u['username']) ?>"
                      data-role="<?= e($u['role']) ?>"
                      data-aktif="<?= (int)$u['aktif'] ?>"
                      data-self="<?= $u['is_self'] ? '1' : '0' ?>"
                    >Edit</button>
                    <?php if (!$u['is_self']): ?>
                      <button
                        type="button"
                        class="btn btn-sm <?= $isActive ? 'btn-light' : 'btn-light' ?> js-toggle-status"
                        data-id="<?= (int)$u['id'] ?>"
                        data-nama="<?= e($u['nama']) ?>"
                        data-aktif="<?= (int)$u['aktif'] ?>"
                      ><?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                      <button
                        type="button"
                        class="btn btn-danger btn-sm js-delete-user"
                        data-id="<?= (int)$u['id'] ?>"
                        data-nama="<?= e($u['nama']) ?>"
                      >Hapus</button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>

<div id="pengguna-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-title" hidden>
  <div class="modal-backdrop" data-close-modal></div>
  <div class="modal-dialog">
    <div class="modal-header">
      <h2 id="modal-title">Tambah Pengguna</h2>
      <button type="button" class="modal-close" data-close-modal aria-label="Tutup modal">&times;</button>
    </div>

    <div id="modal-error" class="alert alert-error" role="alert" hidden></div>

    <form id="pengguna-form" class="form" novalidate>
      <input type="hidden" name="csrf_token" id="form-csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="ajax" value="1">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" id="user-id" value="">

      <div class="field">
        <label for="user-nama">Nama Lengkap</label>
        <input class="input" type="text" id="user-nama" name="nama" maxlength="100" required placeholder="Contoh: Budi Santoso">
      </div>

      <div class="field">
        <label for="user-username">Username</label>
        <input class="input" type="text" id="user-username" name="username" maxlength="50" required autocomplete="off" autocapitalize="none" placeholder="Contoh: budi.santoso">
        <span class="hint">3-50 karakter: huruf kecil, angka, titik, atau garis bawah.</span>
      </div>

      <div class="field">
        <label for="user-password">Password</label>
        <div class="password-input-wrap">
          <input class="input" type="password" id="user-password" name="password" minlength="6" autocomplete="new-password" placeholder="Minimal 6 karakter">
          <button type="button" class="btn btn-light btn-sm password-toggle-btn" id="toggle-modal-password" aria-pressed="false">Lihat</button>
        </div>
        <span class="hint" id="password-hint">Minimal 6 karakter.</span>
      </div>

      <div class="form-row">
        <div class="field">
          <label for="user-role">Role</label>
          <select class="select" id="user-role" name="role" required>
            <?php foreach ($roles as $val => $label): ?>
              <option value="<?= e($val) ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field">
          <label for="user-aktif">Status</label>
          <select class="select" id="user-aktif" name="aktif" required>
            <option value="1">Aktif</option>
            <option value="0">Nonaktif</option>
          </select>
        </div>
      </div>

      <p class="small muted modal-self-note" id="self-edit-hint" hidden>
        Role dan status akun yang sedang Anda gunakan tidak dapat diubah sendiri.
      </p>

      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-close-modal>Batal</button>
        <button type="submit" class="btn" id="btn-submit-user">Simpan Pengguna</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
