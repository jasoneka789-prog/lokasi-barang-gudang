// Script khusus page: Detail Barang
// Gulir otomatis ke zona tempat barang berada di layar HP.
document.addEventListener('DOMContentLoaded', () => {
  const zona = document.querySelector('.peta-zona.is-ada');
  if (zona && window.matchMedia('(max-width: 600px)').matches && window.location.hash === '#lokasi') {
    zona.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
});
