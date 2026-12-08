<?php
// Menu navigasi sesuai role (dipegang Lead)
// Setiap menu: [file, label, role yang boleh melihat]
$menu = [
    ['dashboard.php',     'Dashboard',          ['admin', 'staf', 'atasan']],
    ['panduan.php',       'Panduan Pemakaian',  ['admin', 'staf', 'atasan']],
    ['cari_barang.php',   'Cari Barang',        ['admin', 'staf', 'atasan']],
    ['scan_barcode.php',  'Scan Barcode',       ['admin', 'staf', 'atasan']],
    ['barang_masuk.php',  'Barang Masuk',       ['admin', 'staf']],
    ['barang_keluar.php', 'Barang Keluar',      ['admin', 'staf']],
    ['penempatan.php',    'Penempatan Barang',  ['admin', 'staf']],
    ['data_barang.php',   'Data Barang',        ['admin']],
    ['data_rak.php',      'Data Rak',           ['admin']],
    ['laporan.php',       'Laporan',            ['admin', 'atasan']],
    ['pengguna.php',      'Manajemen Pengguna', ['admin']],
];
$current_page = basename($_SERVER['SCRIPT_NAME']);
?>
<header class="topbar">
  <button type="button" class="topbar-toggle" id="sidebar-toggle" aria-controls="sidebar" aria-expanded="false" aria-label="Buka menu">
    <span></span><span></span><span></span>
  </button>
  <span class="topbar-title">Gudang Locator</span>
</header>

<nav class="sidebar" id="sidebar" aria-label="Menu utama">
  <div class="sidebar-brand">
    <span class="sidebar-logo" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
    </span>
    <span>Gudang Locator</span>
  </div>

  <ul class="sidebar-menu">
    <?php foreach ($menu as [$file, $label, $menu_roles]): ?>
      <?php if (in_array(current_role(), $menu_roles, true)): ?>
        <li>
          <a href="<?= e($file) ?>"<?= $file === $current_page ? ' class="is-active" aria-current="page"' : '' ?>><?= e($label) ?></a>
        </li>
      <?php endif; ?>
    <?php endforeach; ?>
  </ul>

  <div class="sidebar-user">
    <div class="sidebar-user-name"><?= e($_SESSION['nama'] ?? '') ?></div>
    <div class="sidebar-user-role"><?= e(role_label(current_role())) ?></div>
    <a href="logout.php" class="sidebar-logout">Keluar</a>
  </div>
</nav>
<div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>
