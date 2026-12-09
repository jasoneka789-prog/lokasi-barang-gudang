// Script khusus page: Barang Masuk
// 1. Scan barcode (scanner USB = ketik + Enter) memilih barang di dropdown.
// 2. Berat total terisi otomatis = jumlah x berat per satuan (masih bisa diubah).
document.addEventListener('DOMContentLoaded', () => {
  const scan = document.getElementById('scan');
  const hint = document.getElementById('scan-hint');
  const barang = document.getElementById('barang_id');
  const jumlah = document.getElementById('jumlah');
  const berat = document.getElementById('berat');
  const satuanLabel = document.getElementById('satuan-label');
  if (!barang || !jumlah || !berat) return;

  let beratDiubahManual = berat.value.trim() !== '';
  berat.addEventListener('input', () => { beratDiubahManual = berat.value.trim() !== ''; });

  const isiBerat = () => {
    const opt = barang.selectedOptions[0];
    if (satuanLabel) satuanLabel.textContent = opt && opt.dataset.satuan ? `(${opt.dataset.satuan})` : '';
    if (beratDiubahManual || !opt) return;
    const perSatuan = parseFloat(opt.dataset.berat || '');
    const n = parseInt(jumlah.value, 10);
    berat.value = perSatuan > 0 && n > 0 ? String(Math.round(perSatuan * n * 100) / 100) : '';
  };

  barang.addEventListener('change', () => { beratDiubahManual = false; isiBerat(); });
  jumlah.addEventListener('input', isiBerat);
  isiBerat();

  if (scan) {
    scan.addEventListener('keydown', (ev) => {
      if (ev.key !== 'Enter') return;
      ev.preventDefault();
      const kode = scan.value.trim();
      if (!kode) return;
      const opt = Array.from(barang.options).find((o) => o.dataset.kode === kode);
      if (opt) {
        barang.value = opt.value;
        beratDiubahManual = false;
        isiBerat();
        if (hint) hint.textContent = `Terpilih: ${opt.textContent.trim()}`;
        scan.value = '';
        jumlah.focus();
      } else if (hint) {
        hint.textContent = `Kode ${kode} tidak terdaftar. Tambahkan dulu di Data Barang.`;
      }
    });
  }
});
