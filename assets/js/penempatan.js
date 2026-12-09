// Script khusus page: Penempatan Barang
// 1. Scan barcode memilih barang otomatis.
// 2. Dropdown "Dari" hanya menampilkan asal yang tersedia (rak berisi atau stok belum ditempatkan),
//    dan rak asal tidak bisa dipilih lagi sebagai tujuan.
// 3. Filter zona menyaring pilihan rak pada toolbar, dan tombol "Pindah" di tabel mengisi form langsung.
document.addEventListener('DOMContentLoaded', () => {
  const dataEl = document.getElementById('asal-data');
  const barang = document.getElementById('barang_id');
  const dari = document.getElementById('dari_rak');
  const ke = document.getElementById('ke_rak');
  const jumlah = document.getElementById('jumlah');
  const hint = document.getElementById('sisa-hint');
  const satuanLabel = document.getElementById('satuan-label');
  const scan = document.getElementById('scan');
  const scanHint = document.getElementById('scan-hint');
  const formCard = document.getElementById('form-penempatan');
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

  const validasiJumlah = (max) => {
    const n = parseInt(jumlah.value, 10);
    jumlah.setCustomValidity(max && n > max ? `Tersedia hanya ${max} ${satuan()}` : '');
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
    validasiJumlah(max);
  };

  barang.addEventListener('change', () => isiDari(''));
  dari.addEventListener('change', sesuaikan);
  jumlah.addEventListener('input', () => {
    const opt = dari.selectedOptions[0];
    const max = opt && opt.dataset.jumlah ? parseInt(opt.dataset.jumlah, 10) : null;
    validasiJumlah(max);
  });
  isiDari(dari.dataset.selected || '');

  if (scan) {
    scan.addEventListener('keydown', (ev) => {
      if (ev.key !== 'Enter') return;
      ev.preventDefault();
      const kode = scan.value.trim();
      if (!kode) return;
      const opt = Array.from(barang.options).find((o) => o.dataset.kode === kode);
      if (opt) {
        barang.value = opt.value;
        isiDari('');
        if (scanHint) scanHint.textContent = `Terpilih: ${opt.textContent.trim()}`;
        scan.value = '';
        (dari.value !== '' ? ke : dari).focus();
      } else if (scanHint) {
        scanHint.textContent = `Kode ${kode} tidak memiliki stok yang bisa dipindahkan atau belum terdaftar.`;
      }
    });
  }

  // Sinkronkan filter Zona -> dropdown Rak pada toolbar
  const fZona = document.getElementById('f-zona');
  const fRak = document.getElementById('f-rak');
  if (fZona && fRak) {
    const filterRakByZona = () => {
      const z = fZona.value;
      Array.from(fRak.options).forEach((opt) => {
        if (!opt.value) return;
        const match = !z || opt.dataset.zona === z;
        opt.hidden = !match;
        opt.disabled = !match;
      });
      const sel = fRak.selectedOptions[0];
      if (sel && sel.disabled) fRak.value = '';
    };
    fZona.addEventListener('change', filterRakByZona);
    filterRakByZona();
  }

  // Tombol "Pindah" di baris tabel langsung mengisi Barang & Dari pada form
  document.querySelectorAll('.btn-pindah').forEach((btn) => {
    btn.addEventListener('click', (ev) => {
      const bid = btn.dataset.barang || '';
      const rid = btn.dataset.rak || '';
      if (!bid || !Array.from(barang.options).some((o) => o.value === bid)) return;
      ev.preventDefault();
      barang.value = bid;
      isiDari(rid);
      ke.value = '';
      jumlah.value = '';
      validasiJumlah(null);
      if (formCard) formCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
      ke.focus();
    });
  });
});
