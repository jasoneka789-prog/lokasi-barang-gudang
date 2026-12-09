// Script khusus page: Scan Barcode
// Scanner USB: mengetik kode lalu Enter, form terkirim sendiri.
// Kamera HP: memakai library html5-qrcode (butuh internet dan izin kamera; jalan di localhost atau https).
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('scan-form');
  const input = document.getElementById('kode');
  const btnKamera = document.getElementById('btn-kamera');
  const btnTutup = document.getElementById('btn-tutup-kamera');
  const wrap = document.getElementById('kamera-wrap');
  const status = document.getElementById('kamera-status');
  let scanner = null;

  if (input) input.select();

  const tutup = async () => {
    if (scanner) {
      try { await scanner.stop(); } catch (e) { /* kamera sudah berhenti */ }
      scanner = null;
    }
    if (wrap) wrap.hidden = true;
  };

  if (btnKamera) {
    btnKamera.addEventListener('click', async () => {
      if (typeof Html5Qrcode === 'undefined') {
        alert('Library kamera belum termuat. Pastikan ada koneksi internet, lalu muat ulang halaman.');
        return;
      }
      wrap.hidden = false;
      status.textContent = 'Menyiapkan kamera...';
      scanner = new Html5Qrcode('kamera');
      try {
        await scanner.start(
          { facingMode: 'environment' },
          { fps: 10, qrbox: { width: 260, height: 140 } },
          async (text) => {
            await tutup();
            input.value = text.trim();
            form.submit();
          },
          () => {}
        );
        status.textContent = 'Arahkan kamera ke barcode.';
      } catch (err) {
        status.textContent = 'Kamera tidak bisa dibuka. Izinkan akses kamera, atau pakai scanner/ketik kode.';
        scanner = null;
      }
    });
  }
  if (btnTutup) btnTutup.addEventListener('click', tutup);
});
