// Script khusus page: Cetak Label
document.addEventListener('DOMContentLoaded', () => {
  const btn = document.getElementById('btn-cetak');
  if (btn) btn.addEventListener('click', () => window.print());
});
