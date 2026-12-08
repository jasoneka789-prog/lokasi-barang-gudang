// Script khusus page: Dashboard
// Fokus otomatis ke kotak pencarian cepat di layar lebar (di HP tidak, supaya keyboard tidak langsung muncul).
document.addEventListener('DOMContentLoaded', () => {
  const q = document.getElementById('quick-q');
  if (q && window.matchMedia('(min-width: 901px)').matches) q.focus();
});
