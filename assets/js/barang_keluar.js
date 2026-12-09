// Script khusus page: Barang Keluar
// 1. Scan barcode memilih barang.
// 2. Dropdown "rak asal" hanya berisi rak yang menyimpan barang tersebut, lengkap dengan sisa isinya.
// 3. Jumlah dibatasi sesuai isi rak, berat terisi otomatis dari berat per satuan.
document.addEventListener('DOMContentLoaded', () => {
  const dataEl = document.getElementById('lokasi-data');
  const barang = document.getElementById('barang_id');
  const rak = document.getElementById('rak_id');
  const jumlah = document.getElementById('jumlah');
  const berat = document.getElementById('berat');
  const sisaHint = document.getElementById('sisa-hint');
  const satuanLabel = document.getElementById('satuan-label');
  const scan = document.getElementById('scan');
  const scanHint = document.getElementById('scan-hint');
  if (!dataEl || !barang || !rak || !jumlah) return;

  const lokasi = JSON.parse(dataEl.textContent || '{}');
  let beratManual = berat && berat.value.trim() !== '';
  if (berat) berat.addEventListener('input', () => { beratManual = berat.value.trim() !== ''; });

  const satuan = () => (barang.selectedOptions[0] && barang.selectedOptions[0].dataset.satuan) || '';

  const isiRak = (pilih) => {
    const list = lokasi[barang.value] || [];
    rak.innerHTML = '';
    const first = document.createElement('option');
    first.value = '';
    first.textContent = list.length ? 'Pilih rak asal' : 'Pilih barang dulu';
    rak.appendChild(first);
    list.forEach((l) => {
      const opt = document.createElement('option');
      opt.value = String(l.id);
      opt.dataset.jumlah = String(l.jumlah);
      opt.textContent = `${l.kode} (isi ${l.jumlah} ${satuan()})`;
      rak.appendChild(opt);
    });
    if (pilih && list.some((l) => String(l.id) === pilih)) rak.value = pilih;
    else if (list.length === 1) rak.value = String(list[0].id);
    if (satuanLabel) satuanLabel.textContent = satuan() ? `(${satuan()})` : '';
    batasJumlah();
  };

  const batasJumlah = () => {
    const opt = rak.selectedOptions[0];
    const max = opt && opt.dataset.jumlah ? parseInt(opt.dataset.jumlah, 10) : null;
    if (max) {
      jumlah.max = String(max);
      if (sisaHint) sisaHint.textContent = `Maksimal ${max} ${satuan()} dari rak ini.`;
    } else {
      jumlah.removeAttribute('max');
      if (sisaHint) sisaHint.textContent = '';
    }
    const n = parseInt(jumlah.value, 10);
    jumlah.setCustomValidity(max && n > max ? `Isi rak hanya ${max}` : '');
    isiBerat();
  };

  const isiBerat = () => {
    if (!berat || beratManual) return;
    const opt = barang.selectedOptions[0];
    const per = opt ? parseFloat(opt.dataset.berat || '') : NaN;
    const n = parseInt(jumlah.value, 10);
    berat.value = per > 0 && n > 0 ? String(Math.round(per * n * 100) / 100) : '';
  };

  barang.addEventListener('change', () => { beratManual = false; isiRak(''); });
  rak.addEventListener('change', batasJumlah);
  jumlah.addEventListener('input', batasJumlah);
  isiRak(rak.dataset.selected || '');

  if (scan) {
    scan.addEventListener('keydown', (ev) => {
      if (ev.key !== 'Enter') return;
      ev.preventDefault();
      const kode = scan.value.trim();
      if (!kode) return;
      const opt = Array.from(barang.options).find((o) => o.dataset.kode === kode);
      if (opt) {
        barang.value = opt.value;
        beratManual = false;
        isiRak('');
        if (scanHint) scanHint.textContent = `Terpilih: ${opt.textContent.trim()}`;
        scan.value = '';
        (rak.value ? jumlah : rak).focus();
      } else if (scanHint) {
        scanHint.textContent = `Kode ${kode} tidak ada di rak mana pun atau belum terdaftar.`;
      }
    });
  }
});
