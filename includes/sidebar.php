<?php
// Menu navigasi sesuai role (dipegang Lead)
// Setiap menu: [file, label, role yang boleh melihat, ikon svg path]
$menu = [
    ['dashboard.php',     'Dashboard',          ['admin', 'staf', 'atasan'], '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>'],
    ['cari_barang.php',   'Cari Barang',        ['admin', 'staf', 'atasan'], '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>'],
    ['scan_barcode.php',  'Scan Barcode',       ['admin', 'staf', 'atasan'], '<path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 8v8"/><path d="M11 8v8"/><path d="M15 8v8"/><path d="M17 8v8"/>'],
    ['barang_masuk.php',  'Barang Masuk',       ['admin', 'staf'],           '<path d="M12 3v12"/><path d="m8 11 4 4 4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>'],
    ['barang_keluar.php', 'Barang Keluar',      ['admin', 'staf'],           '<path d="M12 15V3"/><path d="m8 7 4-4 4 4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>'],
    ['penempatan.php',    'Penempatan Barang',  ['admin', 'staf'],           '<path d="M16 3h5v5"/><path d="M8 3H3v5"/><path d="M12 22v-8.3a4 4 0 0 0-1.17-2.83L3 3"/><path d="m15 9 6-6"/>'],
    ['data_barang.php',   'Data Barang',        ['admin'],                   '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>'],
    ['data_rak.php',      'Data Rak',           ['admin'],                   '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/><path d="M9 3v18"/>'],
    ['laporan.php',       'Laporan',            ['admin', 'atasan'],         '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/>'],
    ['pengguna.php',      'Manajemen Pengguna', ['admin'],                   '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
    ['panduan.php',       'Panduan Pemakaian',  ['admin', 'staf', 'atasan'], '<circle cx="12" cy="12" r="9"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>'],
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
    <?php foreach ($menu as [$file, $label, $menu_roles, $icon]): ?>
      <?php if (in_array(current_role(), $menu_roles, true)): ?>
        <li>
          <a href="<?= e($file) ?>"<?= $file === $current_page ? ' class="is-active" aria-current="page"' : '' ?>>
            <svg class="menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icon ?></svg>
            <span><?= e($label) ?></span>
          </a>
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
<?php
// Hapus variabel bantu menu supaya tidak menimpa variabel di halaman (misal $label, $file, $icon).
unset($menu, $file, $label, $menu_roles, $icon, $current_page);
