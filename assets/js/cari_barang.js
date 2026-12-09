// Script khusus page: Cari Barang

(function () {
  const searchForm = document.getElementById('search-form');
  const searchInput = document.getElementById('search-input');
  const clearBtn = document.getElementById('clear-search');
  const resultsBody = document.getElementById('results-body');
  const statusEl = document.getElementById('search-status');

  if (!searchForm || !searchInput || !resultsBody || !statusEl) {
    return;
  }

  let debounceTimer = null;
  let activeController = null;

  function toggleClearButton() {
    if (!clearBtn) return;
    clearBtn.classList.toggle('is-hidden', searchInput.value.trim() === '');
  }

  function setStatus(text, isError) {
    statusEl.textContent = text;
    statusEl.classList.toggle('is-error', Boolean(isError));
  }

  function renderEmptyRow(message) {
    resultsBody.innerHTML = '';
    const tr = document.createElement('tr');
    tr.className = 'cari-empty-row';

    const td = document.createElement('td');
    td.colSpan = 4;
    td.className = 'cari-empty';
    td.textContent = message;

    tr.appendChild(td);
    resultsBody.appendChild(tr);
  }

  function buildRackCell(item) {
    const td = document.createElement('td');
    td.dataset.label = 'Lokasi Rak';
    td.className = 'cell-lokasi';

    if (item.zona !== null && item.baris !== null && item.level !== null) {
      const badge = document.createElement('span');
      badge.className = 'rak-badge';
      badge.textContent = `${item.zona}-${item.baris}-${item.level}`;

      const detail = document.createElement('span');
      detail.className = 'rak-detail';
      detail.textContent = `Zona ${item.zona}, Baris ${item.baris}, Level ${item.level}`;

      td.appendChild(badge);
      td.appendChild(detail);
    } else {
      const empty = document.createElement('span');
      empty.className = 'rak-empty';
      empty.textContent = 'Belum ditempatkan';
      td.appendChild(empty);
    }

    return td;
  }

  function renderItems(items) {
    if (!Array.isArray(items) || items.length === 0) {
      renderEmptyRow('Barang tidak ditemukan');
      setStatus('0 data ditemukan', false);
      highlightMap([], searchInput.value.trim());
      return;
    }

    const fragment = document.createDocumentFragment();

    items.forEach((item) => {
      const tr = document.createElement('tr');

      const tdNama = document.createElement('td');
      tdNama.dataset.label = 'Nama Barang';
      tdNama.className = 'cell-nama';
      const link = document.createElement('a');
      link.href = `barang_detail.php?id=${encodeURIComponent(item.id ?? '')}`;
      link.textContent = item.nama_barang ?? '';
      link.title = 'Lihat detail, foto, dan peta lokasi';
      tdNama.appendChild(link);

      const tdBarcode = document.createElement('td');
      tdBarcode.dataset.label = 'Kode Barcode';
      tdBarcode.className = 'cell-barcode';
      const code = document.createElement('code');
      code.textContent = item.kode_barcode ?? '';
      tdBarcode.appendChild(code);

      const tdLokasi = buildRackCell(item);

      const tdStok = document.createElement('td');
      tdStok.dataset.label = 'Jumlah Stok';
      tdStok.className = 'cell-stok';
      const stokValue = Number(item.stok ?? 0);
      const stokBadge = document.createElement('span');
      stokBadge.className = stokValue <= 0 ? 'stok-badge is-empty' : 'stok-badge';
      stokBadge.textContent = item.satuan ? `${stokValue} ${item.satuan}` : String(stokValue);
      tdStok.appendChild(stokBadge);

      tr.appendChild(tdNama);
      tr.appendChild(tdBarcode);
      tr.appendChild(tdLokasi);
      tr.appendChild(tdStok);
      fragment.appendChild(tr);
    });

    resultsBody.innerHTML = '';
    resultsBody.appendChild(fragment);
    setStatus(`Menampilkan ${items.length} data`, false);
    highlightMap(items, searchInput.value.trim());
  }

  function highlightMap(items, keyword) {
    const boxes = document.querySelectorAll('.rak-box[data-rak]');
    if (!boxes.length) return;

    if (!keyword) {
      boxes.forEach((box) => {
        box.classList.remove('is-match', 'is-dim');
      });
      return;
    }

    const matched = new Set();
    if (Array.isArray(items)) {
      items.forEach((it) => {
        if (it.zona && it.baris && it.level) {
          matched.add(`${it.zona}-${it.baris}-${it.level}`);
        }
      });
    }

    boxes.forEach((box) => {
      const isMatch = matched.has(box.dataset.rak);
      box.classList.toggle('is-match', isMatch);
      box.classList.toggle('is-dim', !isMatch);
    });
  }

  document.querySelectorAll('.rak-item-pill[data-item]').forEach((btn) => {
    btn.addEventListener('click', () => {
      searchInput.value = btn.dataset.item || '';
      toggleClearButton();
      fetchResults(searchInput.value.trim());
    });
  });

  async function fetchResults(keyword) {
    if (activeController) {
      activeController.abort();
    }
    activeController = new AbortController();

    setStatus('Mencari...', false);

    try {
      const url = `cari_barang.php?ajax=1&q=${encodeURIComponent(keyword)}`;
      const response = await fetch(url, {
        method: 'GET',
        headers: { Accept: 'application/json' },
        signal: activeController.signal,
      });

      const contentType = response.headers.get('content-type') || '';
      if (!contentType.includes('application/json')) {
        window.location.reload();
        return;
      }

      const data = await response.json();
      if (!response.ok || !data.ok) {
        throw new Error(data.error || 'Gagal mengambil data barang.');
      }

      renderItems(data.items);
    } catch (err) {
      if (err.name === 'AbortError') {
        return;
      }
      setStatus(err.message || 'Terjadi kesalahan saat mencari barang.', true);
    }
  }

  function scheduleSearch(immediate) {
    clearTimeout(debounceTimer);
    const keyword = searchInput.value.trim();
    toggleClearButton();

    if (immediate) {
      fetchResults(keyword);
      return;
    }

    debounceTimer = setTimeout(() => {
      fetchResults(keyword);
    }, 200);
  }

  searchInput.addEventListener('input', () => {
    scheduleSearch(false);
  });

  searchForm.addEventListener('submit', (event) => {
    event.preventDefault();
    scheduleSearch(true);
  });

  if (clearBtn) {
    clearBtn.addEventListener('click', () => {
      searchInput.value = '';
      searchInput.focus();
      scheduleSearch(true);
    });
  }

  toggleClearButton();
})();
