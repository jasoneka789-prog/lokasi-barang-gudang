// Script khusus page: Data Barang
// Scanner USB mengirim Enter setelah kode: pindah ke kolom berikutnya, jangan kirim form.
document.addEventListener('DOMContentLoaded', () => {
  const kode = document.getElementById('kode_barcode');
  const nama = document.getElementById('nama_barang');
  if (!kode || !nama) return;
  kode.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter') {
      ev.preventDefault();
      nama.focus();
    }
  });
  if (window.location.search.includes('edit=')) nama.focus();
});
