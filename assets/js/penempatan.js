// Script khusus page: Penempatan Barang
// Dropdown "Dari" hanya menampilkan rak yang berisi barang terpilih (atau stok yang belum ditempatkan),
// dan rak asal tidak bisa dipilih lagi sebagai tujuan.
document.addEventListener('DOMContentLoaded', () => {
  const dataEl = document.getElementById('asal-data');
  const barang = document.getElementById('barang_id');
  const dari = document.getElementById('dari_rak');
  const ke = document.getElementById('ke_rak');
  const jumlah = document.getElementById('jumlah');
  const hint = document.getElementById('sisa-hint');
  const satuanLabel = document.getElementById('satuan-label');
  if (!dataEl || !barang || !dari || !ke || !jumlah) return;

  const asal = JSON.parse(dataEl.textContent || '{}');
  const satuan = () => (barang.selectedOptions[0] && barang.selectedOptions[0].dataset.satuan) || '';

  const isiDari = (pilih) => {
    const list = asal[barang.value] || [];
    dari.innerHTML = '';
    const first = document.createElement('option');
    first.value = '';
    first.textContent = list.length ? 'Pilih asal' : 'Pilih barang dulu';
    dari.appendChild(first);
    list.forEach((l) => {
      const opt = document.createElement('option');
      opt.value = String(l.id);
      opt.dataset.jumlah = String(l.jumlah);
      opt.textContent = `${l.kode} (isi ${l.jumlah} ${satuan()})`;
      dari.appendChild(opt);
    });
    if (pilih !== '' && list.some((l) => String(l.id) === pilih)) dari.value = pilih;
    else if (list.length === 1) dari.value = String(list[0].id);
    if (satuanLabel) satuanLabel.textContent = satuan() ? `(${satuan()})` : '';
    sesuaikan();
  };

  const sesuaikan = () => {
    Array.from(ke.options).forEach((o) => { o.disabled = o.value !== '' && o.value === dari.value; });
    if (ke.value !== '' && ke.value === dari.value) ke.value = '';
    const opt = dari.selectedOptions[0];
    const max = opt && opt.dataset.jumlah ? parseInt(opt.dataset.jumlah, 10) : null;
    if (max) {
      jumlah.max = String(max);
      if (hint) hint.textContent = `Tersedia ${max} ${satuan()}.`;
    } else {
      jumlah.removeAttribute('max');
      if (hint) hint.textContent = '';
    }
  };

  barang.addEventListener('change', () => isiDari(''));
  dari.addEventListener('change', sesuaikan);
  isiDari(dari.dataset.selected || '');
});
