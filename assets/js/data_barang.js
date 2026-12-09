// Script khusus page: Data Barang
document.addEventListener('DOMContentLoaded', () => {
  const kode = document.getElementById('kode_barcode');
  const nama = document.getElementById('nama_barang');

  // Scanner USB mengirim Enter setelah kode: pindah ke kolom berikutnya, jangan kirim form.
  if (kode && nama) {
    kode.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter') {
        ev.preventDefault();
        nama.focus();
      }
    });
    if (window.location.search.includes('edit=')) nama.focus();
  }

  // Tombol "Buat otomatis": minta kode unik ke server
  const btnKode = document.getElementById('btn-kode-otomatis');
  const hint = document.getElementById('kode-hint');
  if (btnKode && kode) {
    btnKode.addEventListener('click', async () => {
      btnKode.disabled = true;
      try {
        const res = await fetch('data_barang.php?ajax=kode_baru', { headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (data.kode) {
          kode.value = data.kode;
          if (hint) hint.textContent = 'Kode dibuat. Setelah disimpan, cetak labelnya lewat halaman Detail.';
        }
      } catch (e) {
        if (hint) hint.textContent = 'Gagal membuat kode. Coba lagi.';
      } finally {
        btnKode.disabled = false;
      }
    });
  }

  // Pratinjau foto sebelum diupload
  const foto = document.getElementById('foto');
  const preview = document.getElementById('foto-preview');
  if (foto && preview) {
    foto.addEventListener('change', () => {
      const file = foto.files && foto.files[0];
      if (!file) return;
      if (file.size > 2 * 1024 * 1024) {
        alert('Ukuran foto maksimal 2 MB.');
        foto.value = '';
        return;
      }
      preview.src = URL.createObjectURL(file);
      preview.hidden = false;
    });
  }

  // Pilih barang untuk dicetak labelnya
  const boxes = Array.from(document.querySelectorAll('.pilih-barang'));
  const semua = document.getElementById('pilih-semua');
  const btnCetak = document.getElementById('btn-cetak-terpilih');
  const jml = document.getElementById('jml-terpilih');
  const update = () => {
    const n = boxes.filter((b) => b.checked).length;
    if (jml) jml.textContent = String(n);
    if (btnCetak) btnCetak.disabled = n === 0;
    if (semua) semua.checked = n > 0 && n === boxes.length;
  };
  boxes.forEach((b) => b.addEventListener('change', update));
  if (semua) semua.addEventListener('change', () => { boxes.forEach((b) => { b.checked = semua.checked; }); update(); });
  update();
});
