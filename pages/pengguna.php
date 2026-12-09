<?php
// Page: Manajemen Pengguna
// Fungsi: tambah/edit akun, reset password, aktif/nonaktif (lihat PAGES.md no. 11)
$allowed_roles = ['admin'];
require_once __DIR__ . '/../includes/auth.php';

$roles = ['admin' => 'Admin', 'staf' => 'Staf Gudang', 'atasan' => 'Atasan'];
$myId = (int)$_SESSION['user_id'];
$errors = [];
$form = ['id' => '', 'nama' => '', 'username' => '', 'role' => 'staf'];
$resetFor = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    $id = int_input($_POST['id'] ?? '');

    if ($aksi === 'status') {
        $stmt = $pdo->prepare('SELECT nama, aktif FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $u = $stmt->fetch();
        if (!$u) {
            flash('error', 'Pengguna tidak ditemukan.');
        } elseif ($id === $myId) {
            flash('error', 'Anda tidak bisa menonaktifkan akun sendiri.');
        } else {
            $baru = (int)$u['aktif'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE users SET aktif = ? WHERE id = ?')->execute([$baru, $id]);
            flash('success', 'Akun ' . $u['nama'] . ($baru ? ' diaktifkan.' : ' dinonaktifkan. Riwayat transaksinya tetap tersimpan.'));
        }
        redirect('pengguna.php');
    }

    if ($aksi === 'reset') {
        $pass = (string)($_POST['password'] ?? '');
        $stmt = $pdo->prepare('SELECT nama FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $nama = $stmt->fetchColumn();
        if ($nama === false) {
            flash('error', 'Pengguna tidak ditemukan.');
            redirect('pengguna.php');
        }
        if (strlen($pass) < 6) {
            $errors[] = 'Password baru minimal 6 karakter.';
            $resetFor = $id;
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
            flash('success', 'Password ' . $nama . ' sudah diganti. Beritahukan password baru kepada yang bersangkutan.');
            redirect('pengguna.php');
        }
    }

    if ($aksi === 'simpan') {
        $form = [
            'id'       => $id ? (string)$id : '',
            'nama'     => trim((string)($_POST['nama'] ?? '')),
            'username' => strtolower(trim((string)($_POST['username'] ?? ''))),
            'role'     => (string)($_POST['role'] ?? ''),
        ];
        $pass = (string)($_POST['password'] ?? '');

        if ($form['nama'] === '' || mb_strlen($form['nama']) > 100) $errors[] = 'Nama wajib diisi (maksimal 100 karakter).';
        if (!preg_match('/^[a-z0-9_.]{3,50}$/', $form['username'])) $errors[] = 'Username 3-50 karakter: huruf kecil, angka, titik, atau garis bawah.';
        if (!isset($roles[$form['role']])) $errors[] = 'Pilih role.';
        if (!$id && strlen($pass) < 6) $errors[] = 'Password minimal 6 karakter.';
        if ($id === $myId && $form['role'] !== 'admin') $errors[] = 'Anda tidak bisa mengubah role akun sendiri.';

        if (!$errors) {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
            $stmt->execute([$form['username'], $id ?? 0]);
            if ($stmt->fetch()) $errors[] = 'Username ' . $form['username'] . ' sudah dipakai.';
        }

        if (!$errors) {
            if ($id) {
                $pdo->prepare('UPDATE users SET nama = ?, username = ?, role = ? WHERE id = ?')
                    ->execute([$form['nama'], $form['username'], $form['role'], $id]);
                if ($id === $myId) {
                    $_SESSION['nama'] = $form['nama'];
                }
                flash('success', 'Akun ' . $form['nama'] . ' diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO users (nama, username, password_hash, role, aktif) VALUES (?, ?, ?, ?, 1)')
                    ->execute([$form['nama'], $form['username'], password_hash($pass, PASSWORD_DEFAULT), $form['role']]);
                flash('success', 'Akun ' . $form['nama'] . ' dibuat. Login dengan username ' . $form['username'] . '.');
            }
            redirect('pengguna.php');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($editId = int_input($_GET['edit'] ?? '')) {
        $stmt = $pdo->prepare('SELECT id, nama, username, role FROM users WHERE id = ?');
        $stmt->execute([$editId]);
        if ($u = $stmt->fetch()) {
            $form = ['id' => (string)$u['id'], 'nama' => $u['nama'], 'username' => $u['username'], 'role' => $u['role']];
        }
    }
    $resetFor = int_input($_GET['reset'] ?? '');
}

$resetUser = null;
if ($resetFor) {
    $stmt = $pdo->prepare('SELECT id, nama, username FROM users WHERE id = ?');
    $stmt->execute([$resetFor]);
    $resetUser = $stmt->fetch() ?: null;
}

$daftar = $pdo->query(
    'SELECT u.id, u.nama, u.username, u.role, u.aktif,
            (SELECT COUNT(*) FROM transaksi t WHERE t.user_id = u.id) AS jml_transaksi
     FROM users u
     ORDER BY u.aktif DESC, u.nama'
)->fetchAll();

$isEdit = $form['id'] !== '';
$page_title = 'Manajemen Pengguna';
$page_css   = 'pengguna';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <header class="page-header">
    <div>
      <h1>Manajemen Pengguna</h1>
      <p>Akun tidak dihapus, cukup dinonaktifkan, supaya riwayat transaksi tetap utuh.</p>
    </div>
  </header>

  <?php render_flash(); ?>

  <div class="grid-form">
    <div>
      <?php if ($resetUser): ?>
        <section class="card" id="form-reset">
          <h2>Reset password <?= e($resetUser['nama']) ?></h2>
          <?php if ($errors && $resetFor): ?>
            <div class="alert alert-error" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
          <?php endif; ?>
          <form method="post" class="form" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="reset">
            <input type="hidden" name="id" value="<?= (int)$resetUser['id'] ?>">
            <div class="field">
              <label for="reset-password">Password baru</label>
              <input class="input" type="text" id="reset-password" name="password" minlength="6" required autocomplete="new-password">
              <span class="hint">Minimal 6 karakter. Username: <?= e($resetUser['username']) ?></span>
            </div>
            <div class="btn-group">
              <button type="submit" class="btn">Simpan password</button>
              <a href="pengguna.php" class="btn btn-light">Batal</a>
            </div>
          </form>
        </section>
      <?php endif; ?>

      <section class="card" id="form-pengguna">
        <h2><?= $isEdit ? 'Edit akun' : 'Tambah akun' ?></h2>
        <?php if ($errors && !$resetFor): ?>
          <div class="alert alert-error" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
        <?php endif; ?>
        <form method="post" class="form" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="simpan">
          <input type="hidden" name="id" value="<?= e($form['id']) ?>">
          <div class="field">
            <label for="nama">Nama lengkap</label>
            <input class="input" id="nama" name="nama" value="<?= e($form['nama']) ?>" maxlength="100" required>
          </div>
          <div class="field">
            <label for="username">Username</label>
            <input class="input" id="username" name="username" value="<?= e($form['username']) ?>" maxlength="50" required autocomplete="off" autocapitalize="none">
          </div>
          <?php if (!$isEdit): ?>
            <div class="field">
              <label for="password">Password</label>
              <input class="input" type="password" id="password" name="password" minlength="6" required autocomplete="new-password">
              <span class="hint">Minimal 6 karakter.</span>
            </div>
          <?php endif; ?>
          <div class="field">
            <label for="role">Role</label>
            <select class="select" id="role" name="role" required<?= $isEdit && (int)$form['id'] === $myId ? ' disabled' : '' ?>>
              <?php foreach ($roles as $val => $label): ?>
                <option value="<?= e($val) ?>"<?= $val === $form['role'] ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if ($isEdit && (int)$form['id'] === $myId): ?>
              <input type="hidden" name="role" value="admin">
              <span class="hint">Role akun sendiri tidak bisa diubah.</span>
            <?php endif; ?>
            <span class="hint">Admin: semua menu · Staf: cari, scan, masuk, keluar, penempatan · Atasan: dashboard, cari, laporan</span>
          </div>
          <div class="btn-group">
            <button type="submit" class="btn"><?= $isEdit ? 'Simpan perubahan' : 'Tambah akun' ?></button>
            <?php if ($isEdit): ?><a href="pengguna.php" class="btn btn-light">Batal</a><?php endif; ?>
          </div>
        </form>
      </section>
    </div>

    <section class="card">
      <div class="table-wrap">
        <table class="table stack">
          <thead><tr><th>Nama</th><th>Role</th><th>Status</th><th class="num">Transaksi</th><th class="actions">Aksi</th></tr></thead>
          <tbody>
            <?php foreach ($daftar as $u): ?>
              <tr<?= (int)$u['aktif'] === 0 ? ' class="is-inactive"' : '' ?>>
                <td data-label="Nama"><strong><?= e($u['nama']) ?></strong><?= (int)$u['id'] === $myId ? ' <span class="badge badge-blue">Anda</span>' : '' ?><br><span class="small muted">@<?= e($u['username']) ?></span></td>
                <td data-label="Role"><?= e($roles[$u['role']] ?? $u['role']) ?></td>
                <td data-label="Status"><span class="badge <?= (int)$u['aktif'] === 1 ? 'badge-green' : 'badge-gray' ?>"><?= (int)$u['aktif'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
                <td data-label="Transaksi" class="num"><?= angka($u['jml_transaksi']) ?></td>
                <td class="actions">
                  <a href="?edit=<?= (int)$u['id'] ?>#form-pengguna" class="btn btn-light btn-sm">Edit</a>
                  <a href="?reset=<?= (int)$u['id'] ?>#form-reset" class="btn btn-light btn-sm">Reset password</a>
                  <?php if ((int)$u['id'] !== $myId): ?>
                    <form method="post" data-confirm="<?= (int)$u['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?> akun <?= e($u['nama']) ?>?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="status">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" class="btn btn-sm <?= (int)$u['aktif'] === 1 ? 'btn-danger' : 'btn-light' ?>"><?= (int)$u['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
