// Script khusus page: Scan Barcode
// Mendukung scanner USB (input + Enter), kamera HP (html5-qrcode), fetch JSON tanpa reload, dan riwayat 5 scan terakhir.
document.addEventListener('DOMContentLoaded', () => {
  const page = document.querySelector('.scan-page');
  const form = document.getElementById('scan-form');
  const input = document.getElementById('kode');
  const btnCari = document.getElementById('btn-cari');
  const btnMulai = document.getElementById('btn-mulai-scan');
  const btnStop = document.getElementById('btn-stop-scan');
  const wrap = document.getElementById('kamera-wrap');
  const statusEl = document.getElementById('kamera-status');
  const resultEl = document.getElementById('scan-result');
  const riwayatList = document.getElementById('riwayat-list');
  const btnHapusRiwayat = document.getElementById('btn-hapus-riwayat');

  if (!form || !input || !resultEl) return;

  const canTransact = page?.dataset.canTransact === '1';
  const isAdmin = page?.dataset.isAdmin === '1';
  const HISTORY_KEY = 'gudang_scan_history_v1';
  const MAX_HISTORY = 5;

  let scanner = null;
  let isScanning = false;
  let isStopping = false;
  let activeController = null;
  let scanHistory = loadHistory();

  const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  const formatNumber = (num) => new Intl.NumberFormat('id-ID').format(Number(num) || 0);

  function loadHistory() {
    try {
      const raw = localStorage.getItem(HISTORY_KEY);
      if (!raw) return [];
      const parsed = JSON.parse(raw);
      return Array.isArray(parsed) ? parsed.slice(0, MAX_HISTORY) : [];
    } catch (e) {
      return [];
    }
  }

  function saveHistory() {
    try {
      localStorage.setItem(HISTORY_KEY, JSON.stringify(scanHistory));
    } catch (e) {
      // Abaikan jika localStorage tidak tersedia
    }
  }

  function formatJam(ts) {
    try {
      return new Date(ts).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    } catch (e) {
      return '';
    }
  }

  function addHistory(entry) {
    const filtered = scanHistory.filter((item) => item.barcode !== entry.barcode);
    scanHistory = [entry, ...filtered].slice(0, MAX_HISTORY);
    saveHistory();
    renderHistory();
  }

  function renderHistory() {
    if (!riwayatList) return;
    if (btnHapusRiwayat) {
      btnHapusRiwayat.hidden = scanHistory.length === 0;
    }

    if (scanHistory.length === 0) {
      riwayatList.innerHTML = '<li class="riwayat-empty muted small">Belum ada riwayat scan pada sesi ini.</li>';
      return;
    }

    riwayatList.innerHTML = scanHistory.map((item) => {
      const title = item.found ? item.nama : 'Barang tidak ditemukan';
      const badgeClass = item.found ? 'badge-green' : 'badge-red';
      const badgeText = item.found ? `${formatNumber(item.stok)} ${item.satuan}` : 'Tidak ditemukan';
      const kategoriHtml = item.found && item.kategori
        ? `<span class="badge badge-blue">${escapeHtml(item.kategori)}</span>`
        : '';

      return `
        <li class="riwayat-item">
          <button type="button" class="riwayat-btn" data-barcode="${escapeHtml(item.barcode)}">
            <div class="riwayat-main">
              <span class="riwayat-nama">${escapeHtml(title)}</span>
              <span class="riwayat-meta">
                <code>${escapeHtml(item.barcode)}</code>
                ${kategoriHtml}
              </span>
            </div>
            <div class="riwayat-side">
              <span class="badge ${badgeClass}">${escapeHtml(badgeText)}</span>
              <span class="small muted">${escapeHtml(formatJam(item.waktu))}</span>
            </div>
          </button>
        </li>
      `;
    }).join('');
  }

  function renderLoading(barcode) {
    resultEl.innerHTML = `
      <div class="card scan-loading">
        <span>Mencari barcode <code>${escapeHtml(barcode)}</code>...</span>
      </div>
    `;
  }

  function renderError(message) {
    resultEl.innerHTML = `
      <div class="alert alert-error" role="alert">${escapeHtml(message)}</div>
    `;
  }

  function renderNotFound(barcode) {
    const adminHint = isAdmin
      ? '<a href="data_barang.php">Tambahkan di Data Barang</a>.'
      : 'Hubungi admin untuk mendaftarkan barang ini.';

    resultEl.innerHTML = `
      <div class="alert alert-error" role="alert">
        <strong>Barang tidak ditemukan.</strong>
        Barcode <code>${escapeHtml(barcode)}</code> tidak terdaftar.
        ${adminHint}
      </div>
    `;
  }

  function renderBarang(data) {
    const b = data.barang;
    const lokasi = Array.isArray(data.lokasi) ? data.lokasi : [];
    const allowTx = typeof data.can_transact === 'boolean' ? data.can_transact : canTransact;
    const stokMenipis = Number(b.stok) <= Number(b.stok_minimum);

    const kategoriBadge = b.kategori
      ? `<span class="badge badge-blue">${escapeHtml(b.kategori)}</span>`
      : '';
    const warningBadge = stokMenipis
      ? '<span class="badge badge-amber">Stok menipis</span>'
      : '';

    let lokasiHtml = '<p class="alert alert-info">Barang ini belum ditempatkan di rak mana pun.</p>';
    if (lokasi.length > 0) {
      const itemsHtml = lokasi.map((l) => {
        const ambilBtn = allowTx
          ? `<a class="btn btn-sm" href="barang_keluar.php?barang_id=${encodeURIComponent(b.id)}&amp;rak_id=${encodeURIComponent(l.id)}">Ambil</a>`
          : '';
        const ketHtml = l.keterangan ? ` &middot; ${escapeHtml(l.keterangan)}` : '';
        const penjelasan = l.penjelasan
          ? escapeHtml(l.penjelasan)
          : `Zona ${escapeHtml(l.zona)}, baris ${escapeHtml(l.baris)}, level ${escapeHtml(l.level)}`;

        return `
          <li class="lokasi-item">
            <span class="rak-kode">${escapeHtml(l.kode_rak)}</span>
            <div class="lokasi-detail">
              <div class="lokasi-koordinat">
                <span>Zona <strong>${escapeHtml(l.zona)}</strong></span>
                <span>Baris <strong>${escapeHtml(l.baris)}</strong></span>
                <span>Level <strong>${escapeHtml(l.level)}</strong></span>
              </div>
              <div class="small muted">
                ${penjelasan} &middot; Isi <strong>${escapeHtml(formatNumber(l.jumlah))} ${escapeHtml(b.satuan)}</strong>${ketHtml}
              </div>
            </div>
            ${ambilBtn}
          </li>
        `;
      }).join('');

      lokasiHtml = `
        <h3 class="lokasi-title">Lokasi Rak (Zona, Baris, Level)</h3>
        <ul class="lokasi-list">${itemsHtml}</ul>
      `;
    }

    const txButtons = allowTx
      ? `
        <a class="btn btn-light" href="barang_masuk.php?barang_id=${encodeURIComponent(b.id)}">Catat barang masuk</a>
        <a class="btn btn-light" href="barang_keluar.php?barang_id=${encodeURIComponent(b.id)}">Barang keluar</a>
      `
      : '';

    resultEl.innerHTML = `
      <section class="card hasil">
        <div class="hasil-head">
          <div class="hasil-info">
            <h2>${escapeHtml(b.nama_barang)}</h2>
            <div class="hasil-meta">
              <code>${escapeHtml(b.kode_barcode)}</code>
              ${kategoriBadge}
              ${warningBadge}
            </div>
          </div>
          <div class="hasil-stok">
            <div class="stat-value">${escapeHtml(formatNumber(b.stok))}</div>
            <div class="stat-label">${escapeHtml(b.satuan)} total</div>
          </div>
        </div>

        ${lokasiHtml}

        <div class="btn-group">
          <a class="btn btn-light" href="barang_detail.php?id=${encodeURIComponent(b.id)}">Detail &amp; peta lokasi</a>
          <a class="btn btn-light" href="cari_barang.php?q=${encodeURIComponent(b.kode_barcode)}">Lihat di Cari Barang</a>
          ${txButtons}
        </div>
      </section>
    `;
  }

  async function cariBarcode(rawCode, options = {}) {
    const barcode = String(rawCode ?? '').trim();
    if (barcode === '') {
      renderError('Masukkan atau scan kode barcode terlebih dahulu.');
      input.focus();
      return;
    }

    input.value = barcode;
    if (activeController) {
      activeController.abort();
    }
    activeController = new AbortController();

    renderLoading(barcode);
    if (btnCari) btnCari.disabled = true;

    try {
      const url = `scan_barcode.php?barcode=${encodeURIComponent(barcode)}`;
      const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        signal: activeController.signal,
      });

      const contentType = response.headers.get('content-type') || '';
      if (response.redirected || !contentType.includes('application/json')) {
        window.location.href = `scan_barcode.php?kode=${encodeURIComponent(barcode)}`;
        return;
      }

      const data = await response.json();
      if (!response.ok || !data.ok) {
        renderError(data.message || 'Gagal mencari data barang.');
        return;
      }

      if (!data.found) {
        renderNotFound(barcode);
        addHistory({
          barcode,
          nama: 'Barang tidak ditemukan',
          kategori: '',
          stok: 0,
          satuan: '',
          found: false,
          waktu: Date.now(),
        });
      } else {
        renderBarang(data);
        addHistory({
          barcode: data.barang.kode_barcode,
          nama: data.barang.nama_barang,
          kategori: data.barang.kategori || '',
          stok: Number(data.barang.stok) || 0,
          satuan: data.barang.satuan || '',
          found: true,
          waktu: Date.now(),
        });
      }

      if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', `scan_barcode.php?kode=${encodeURIComponent(barcode)}`);
      }
    } catch (err) {
      if (err.name === 'AbortError') return;
      renderError('Terjadi gangguan koneksi saat mencari barcode. Coba lagi.');
    } finally {
      if (btnCari) btnCari.disabled = false;
      if (options.refocus !== false) {
        input.focus();
        input.select();
      }
    }
  }

  function setCameraButtons(scanning) {
    isScanning = scanning;
    if (btnMulai) btnMulai.disabled = scanning;
    if (btnStop) btnStop.disabled = !scanning;
  }

  async function stopCamera() {
    if (isStopping) return;
    isStopping = true;

    if (scanner) {
      try {
        await scanner.stop();
      } catch (e) {
        // Kamera sudah berhenti
      }
      try {
        scanner.clear();
      } catch (e) {
        // Abaikan jika elemen sudah bersih
      }
      scanner = null;
    }

    setCameraButtons(false);
    if (wrap) wrap.hidden = true;
    isStopping = false;
  }

  async function startCamera() {
    if (isScanning || isStopping) return;

    if (typeof Html5Qrcode === 'undefined') {
      renderError('Library kamera belum termuat. Pastikan ada koneksi internet, lalu muat ulang halaman.');
      return;
    }

    if (wrap) wrap.hidden = false;
    if (statusEl) statusEl.textContent = 'Menyiapkan kamera...';
    setCameraButtons(true);

    const scannerConfig = {
      experimentalFeatures: { useBarCodeDetectorIfSupported: true },
      verbose: false,
    };
    if (typeof Html5QrcodeSupportedFormats !== 'undefined') {
      scannerConfig.formatsToSupport = [
        Html5QrcodeSupportedFormats.EAN_13,
        Html5QrcodeSupportedFormats.EAN_8,
        Html5QrcodeSupportedFormats.UPC_A,
        Html5QrcodeSupportedFormats.CODE_128,
        Html5QrcodeSupportedFormats.CODE_39,
        Html5QrcodeSupportedFormats.QR_CODE,
      ];
    }

    scanner = new Html5Qrcode('kamera', scannerConfig);
    try {
      await scanner.start(
        { facingMode: 'environment' },
        {
          fps: 15,
          qrbox: (viewfinderWidth) => ({
            width: Math.min(420, Math.floor(viewfinderWidth * 0.85)),
            height: 150,
          }),
        },
        async (decodedText) => {
          if (isStopping) return;
          const scanned = String(decodedText || '').trim();
          if (!scanned) return;
          if (statusEl) statusEl.textContent = `Terbaca: ${scanned}`;
          await stopCamera();
          await cariBarcode(scanned, { refocus: false });
        },
        () => {}
      );
      if (statusEl) statusEl.textContent = 'Arahkan kamera ke barcode barang.';
    } catch (err) {
      if (statusEl) {
        statusEl.textContent = 'Kamera tidak bisa dibuka. Pastikan izin kamera aktif (HTTPS/localhost), atau pakai input manual.';
      }
      scanner = null;
      setCameraButtons(false);
    }
  }

  form.addEventListener('submit', (ev) => {
    ev.preventDefault();
    cariBarcode(input.value, { refocus: true });
  });

  if (btnMulai) {
    btnMulai.addEventListener('click', startCamera);
  }

  if (btnStop) {
    btnStop.addEventListener('click', stopCamera);
  }

  if (riwayatList) {
    riwayatList.addEventListener('click', (ev) => {
      const btn = ev.target.closest('.riwayat-btn[data-barcode]');
      if (!btn) return;
      const barcode = btn.dataset.barcode || '';
      if (barcode) {
        cariBarcode(barcode, { refocus: false });
      }
    });
  }

  if (btnHapusRiwayat) {
    btnHapusRiwayat.addEventListener('click', () => {
      scanHistory = [];
      saveHistory();
      renderHistory();
    });
  }

  window.addEventListener('beforeunload', () => {
    if (scanner && isScanning) {
      scanner.stop().catch(() => {});
    }
  });

  renderHistory();
  input.select();
});
