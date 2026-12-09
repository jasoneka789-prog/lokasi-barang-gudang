// Script global (dipegang Lead): menu di HP dan konfirmasi hapus.
document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('sidebar');
  const toggle = document.getElementById('sidebar-toggle');
  const backdrop = document.getElementById('sidebar-backdrop');

  const setOpen = (open) => {
    if (!sidebar || !toggle || !backdrop) return;
    sidebar.classList.toggle('is-open', open);
    backdrop.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
  };

  if (toggle) toggle.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));
  if (backdrop) backdrop.addEventListener('click', () => setOpen(false));
  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') setOpen(false);
  });

  // Kotak "Cara pakai": default tertutup agar halaman ringkas; ingat pilihan buka/tutup
  document.querySelectorAll('details[data-cara-pakai]').forEach((box) => {
    const key = 'cara-pakai-' + box.dataset.caraPakai;
    try {
      const saved = localStorage.getItem(key);
      if (saved === 'buka') box.open = true;
      else if (saved === 'tutup') box.open = false;
    } catch (e) { /* storage tidak tersedia */ }
    box.addEventListener('toggle', () => {
      try { localStorage.setItem(key, box.open ? 'buka' : 'tutup'); } catch (e) { /* abaikan */ }
    });
    const tutup = box.querySelector('[data-cara-pakai-tutup]');
    if (tutup) tutup.addEventListener('click', () => { box.open = false; });
  });

  // <form data-confirm="Yakin hapus?"> : minta konfirmasi sebelum dikirim
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (ev) => {
      if (!window.confirm(form.dataset.confirm)) ev.preventDefault();
    });
  });
});
