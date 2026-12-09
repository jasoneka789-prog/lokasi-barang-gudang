// Script khusus page: Laporan
document.addEventListener('DOMContentLoaded', () => {
  const cetak = document.getElementById('btn-cetak');
  if (cetak) cetak.addEventListener('click', () => window.print());
});
