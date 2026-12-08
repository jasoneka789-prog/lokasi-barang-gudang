// Script khusus page: Dashboard
// Fokus otomatis ke kotak pencarian cepat di layar lebar (di HP tidak, supaya keyboard tidak langsung muncul).
document.addEventListener('DOMContentLoaded', () => {
  // Pengingat panduan: hilang setelah panduan dibuka atau ditutup
  const welcome = document.getElementById('welcome');
  const tutup = document.getElementById('welcome-tutup');
  try {
    if (welcome && localStorage.getItem('panduan-dibaca') === '1') welcome.hidden = true;
  } catch (e) { /* storage tidak tersedia */ }
  if (tutup && welcome) {
    tutup.addEventListener('click', () => {
      welcome.hidden = true;
      try { localStorage.setItem('panduan-dibaca', '1'); } catch (e) { /* abaikan */ }
    });
  }

  const q = document.getElementById('quick-q');
  if (q && window.matchMedia('(min-width: 901px)').matches) q.focus();
});
