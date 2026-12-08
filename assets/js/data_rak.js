// Script khusus page: Data Rak
// Pratinjau kode rak (zona-baris-level) saat mengetik, aturan sama dengan kode_rak() di PHP.
document.addEventListener('DOMContentLoaded', () => {
  const zona = document.getElementById('zona');
  const baris = document.getElementById('baris');
  const level = document.getElementById('level');
  const out = document.getElementById('kode-preview');
  if (!zona || !baris || !level || !out) return;

  const update = () => {
    const z = zona.value.trim().toUpperCase();
    let b = baris.value.trim();
    if (/^\d$/.test(b)) b = '0' + b;
    const l = level.value.trim();
    out.textContent = z && b && l ? `${z}-${b}-${l}` : '-';
  };
  [zona, baris, level].forEach((el) => el.addEventListener('input', update));
  update();
});
