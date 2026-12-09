// Script khusus page: Manajemen Pengguna
// Menangani pencarian & filter live, serta modal tambah/edit/status/hapus via fetch AJAX.
document.addEventListener('DOMContentLoaded', () => {
  const pageEl = document.querySelector('.pengguna-page');
  const filterForm = document.getElementById('filter-form');
  const searchInput = document.getElementById('filter-q');
  const roleSelect = document.getElementById('filter-role');
  const statusSelect = document.getElementById('filter-status');
  const resetFilterBtn = document.getElementById('btn-reset-filter');
  const countEl = document.getElementById('pengguna-count');
  const tbody = document.getElementById('pengguna-tbody');
  const pageAlert = document.getElementById('pengguna-alert');

  const addBtn = document.getElementById('btn-tambah-pengguna');
  const modal = document.getElementById('pengguna-modal');
  const modalTitle = document.getElementById('modal-title');
  const modalError = document.getElementById('modal-error');
  const userForm = document.getElementById('pengguna-form');
  const userIdInput = document.getElementById('user-id');
  const userNamaInput = document.getElementById('user-nama');
  const userUsernameInput = document.getElementById('user-username');
  const userPasswordInput = document.getElementById('user-password');
  const passwordHint = document.getElementById('password-hint');
  const togglePassBtn = document.getElementById('toggle-modal-password');
  const userRoleSelect = document.getElementById('user-role');
  const userAktifSelect = document.getElementById('user-aktif');
  const selfEditHint = document.getElementById('self-edit-hint');
  const submitBtn = document.getElementById('btn-submit-user');

  if (!pageEl || !tbody || !userForm || !modal) {
    return;
  }

  const csrfToken = pageEl.dataset.csrfToken || '';
  let debounceTimer = null;
  let activeController = null;

  function showPageAlert(message, type) {
    if (!pageAlert) return;
    pageAlert.textContent = message;
    pageAlert.className = `alert ${type === 'success' ? 'alert-success' : 'alert-error'}`;
    pageAlert.hidden = false;
  }

  function hidePageAlert() {
    if (!pageAlert) return;
    pageAlert.hidden = true;
    pageAlert.textContent = '';
  }

  function showModalError(message) {
    if (!modalError) return;
    modalError.textContent = message;
    modalError.hidden = false;
  }

  function hideModalError() {
    if (!modalError) return;
    modalError.hidden = true;
    modalError.textContent = '';
  }

  function updateResetButtonVisibility() {
    if (!resetFilterBtn) return;
    const hasFilter = Boolean(
      (searchInput && searchInput.value.trim() !== '') ||
      (roleSelect && roleSelect.value !== '') ||
      (statusSelect && statusSelect.value !== '')
    );
    resetFilterBtn.hidden = !hasFilter;
  }

  function roleBadgeClass(role) {
    if (role === 'admin') return 'badge-blue';
    if (role === 'atasan') return 'badge-amber';
    return 'badge-gray';
  }

  function createButton(text, className, onClick) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = className;
    btn.textContent = text;
    btn.addEventListener('click', onClick);
    return btn;
  }

  function renderRows(users) {
    tbody.innerHTML = '';

    if (!Array.isArray(users) || users.length === 0) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 6;
      td.className = 'table-empty';
      td.textContent = 'Pengguna tidak ditemukan';
      tr.appendChild(td);
      tbody.appendChild(tr);

      if (countEl) countEl.textContent = 'Menampilkan 0 pengguna';
      return;
    }

    const fragment = document.createDocumentFragment();

    users.forEach((user) => {
      const tr = document.createElement('tr');
      if (Number(user.aktif) !== 1) {
        tr.className = 'is-inactive';
      }

      // Nama Lengkap
      const tdNama = document.createElement('td');
      const strong = document.createElement('strong');
      strong.textContent = user.nama || '';
      tdNama.appendChild(strong);
      if (user.is_self) {
        tdNama.appendChild(document.createTextNode(' '));
        const selfBadge = document.createElement('span');
        selfBadge.className = 'badge badge-blue';
        selfBadge.textContent = 'Anda';
        tdNama.appendChild(selfBadge);
      }

      // Username
      const tdUsername = document.createElement('td');
      const code = document.createElement('code');
      code.textContent = `@${user.username || ''}`;
      tdUsername.appendChild(code);

      // Role
      const tdRole = document.createElement('td');
      const roleBadge = document.createElement('span');
      roleBadge.className = `badge ${roleBadgeClass(user.role)}`;
      roleBadge.textContent = user.role_label || user.role || '';
      tdRole.appendChild(roleBadge);

      // Status
      const tdStatus = document.createElement('td');
      const isAktif = Number(user.aktif) === 1;
      const statusBadge = document.createElement('span');
      statusBadge.className = `badge ${isAktif ? 'badge-green' : 'badge-gray'}`;
      statusBadge.textContent = isAktif ? 'Aktif' : 'Nonaktif';
      tdStatus.appendChild(statusBadge);

      // Terakhir Login
      const tdLogin = document.createElement('td');
      tdLogin.className = 'muted';
      tdLogin.textContent = user.terakhir_login_formatted || '-';

      // Aksi
      const tdActions = document.createElement('td');
      tdActions.className = 'actions';
      const actionWrap = document.createElement('div');
      actionWrap.className = 'action-buttons';

      actionWrap.appendChild(
        createButton('Edit', 'btn btn-light btn-sm', () => openEditModal(user))
      );

      if (!user.is_self) {
        actionWrap.appendChild(
          createButton(
            isAktif ? 'Nonaktifkan' : 'Aktifkan',
            'btn btn-light btn-sm',
            () => handleToggleStatus(user)
          )
        );
        actionWrap.appendChild(
          createButton('Hapus', 'btn btn-danger btn-sm', () => handleDeleteUser(user))
        );
      }

      tdActions.appendChild(actionWrap);

      tr.appendChild(tdNama);
      tr.appendChild(tdUsername);
      tr.appendChild(tdRole);
      tr.appendChild(tdStatus);
      tr.appendChild(tdLogin);
      tr.appendChild(tdActions);
      fragment.appendChild(tr);
    });

    tbody.appendChild(fragment);
    if (countEl) countEl.textContent = `Menampilkan ${users.length} pengguna`;
  }

  async function fetchUsers() {
    if (activeController) {
      activeController.abort();
    }
    activeController = new AbortController();

    const params = new URLSearchParams();
    params.set('ajax', 'list');
    if (searchInput && searchInput.value.trim() !== '') {
      params.set('q', searchInput.value.trim());
    }
    if (roleSelect && roleSelect.value !== '') {
      params.set('role', roleSelect.value);
    }
    if (statusSelect && statusSelect.value !== '') {
      params.set('status', statusSelect.value);
    }

    if (countEl) countEl.textContent = 'Memuat data...';

    try {
      const response = await fetch(`pengguna.php?${params.toString()}`, {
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
        throw new Error(data.message || 'Gagal memuat daftar pengguna.');
      }

      renderRows(data.users);
    } catch (err) {
      if (err.name === 'AbortError') return;
      showPageAlert(err.message || 'Gagal memuat data pengguna.', 'error');
      if (countEl) countEl.textContent = 'Gagal memuat data';
    }
  }

  function scheduleFetch(immediate) {
    clearTimeout(debounceTimer);
    updateResetButtonVisibility();
    if (immediate) {
      fetchUsers();
      return;
    }
    debounceTimer = setTimeout(fetchUsers, 200);
  }

  function resetPasswordFieldState() {
    if (!userPasswordInput || !togglePassBtn) return;
    userPasswordInput.type = 'password';
    userPasswordInput.value = '';
    togglePassBtn.textContent = 'Lihat';
    togglePassBtn.setAttribute('aria-pressed', 'false');
  }

  function setSelfLock(isSelf) {
    if (!userRoleSelect || !userAktifSelect || !selfEditHint) return;
    userRoleSelect.disabled = isSelf;
    userAktifSelect.disabled = isSelf;
    selfEditHint.hidden = !isSelf;
  }

  function openAddModal() {
    hideModalError();
    userForm.reset();
    userIdInput.value = '';
    userRoleSelect.value = 'staf';
    userAktifSelect.value = '1';
    setSelfLock(false);
    resetPasswordFieldState();
    userPasswordInput.required = true;
    userPasswordInput.placeholder = 'Minimal 6 karakter';
    if (passwordHint) passwordHint.textContent = 'Minimal 6 karakter.';
    if (modalTitle) modalTitle.textContent = 'Tambah Pengguna';
    if (submitBtn) submitBtn.textContent = 'Tambah Pengguna';

    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    if (userNamaInput) userNamaInput.focus();
  }

  function openEditModal(user) {
    hideModalError();
    userForm.reset();
    userIdInput.value = String(user.id || '');
    userNamaInput.value = user.nama || '';
    userUsernameInput.value = user.username || '';
    userRoleSelect.value = user.role || 'staf';
    userAktifSelect.value = String(user.aktif ?? '1');
    setSelfLock(Boolean(user.is_self));
    resetPasswordFieldState();
    userPasswordInput.required = false;
    userPasswordInput.placeholder = 'Kosongkan jika tidak diubah';
    if (passwordHint) passwordHint.textContent = 'Kosongkan jika tidak ingin mengubah password (minimal 6 karakter jika diisi).';
    if (modalTitle) modalTitle.textContent = 'Edit Pengguna';
    if (submitBtn) submitBtn.textContent = 'Simpan Perubahan';

    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    if (userNamaInput) userNamaInput.focus();
  }

  function closeModal() {
    modal.hidden = true;
    document.body.style.overflow = '';
    hideModalError();
  }

  async function postAction(formData) {
    const response = await fetch('pengguna.php', {
      method: 'POST',
      headers: { Accept: 'application/json' },
      body: formData,
    });

    const contentType = response.headers.get('content-type') || '';
    if (!contentType.includes('application/json')) {
      window.location.reload();
      return null;
    }

    const data = await response.json();
    if (!response.ok || !data.ok) {
      throw new Error(data.message || 'Permintaan gagal diproses.');
    }
    return data;
  }

  async function handleToggleStatus(user) {
    const isAktif = Number(user.aktif) === 1;
    const labelAksi = isAktif ? 'Nonaktifkan' : 'Aktifkan';
    if (!window.confirm(`${labelAksi} akun "${user.nama}"?`)) {
      return;
    }

    hidePageAlert();
    const formData = new FormData();
    formData.set('csrf_token', csrfToken);
    formData.set('ajax', '1');
    formData.set('aksi', 'status');
    formData.set('id', String(user.id));

    try {
      const data = await postAction(formData);
      if (!data) return;
      showPageAlert(data.message, 'success');
      await fetchUsers();
    } catch (err) {
      showPageAlert(err.message || 'Gagal mengubah status pengguna.', 'error');
    }
  }

  async function handleDeleteUser(user) {
    if (!window.confirm(`Hapus akun "${user.nama}"? Tindakan ini tidak dapat dibatalkan.`)) {
      return;
    }

    hidePageAlert();
    const formData = new FormData();
    formData.set('csrf_token', csrfToken);
    formData.set('ajax', '1');
    formData.set('aksi', 'hapus');
    formData.set('id', String(user.id));

    try {
      const data = await postAction(formData);
      if (!data) return;
      showPageAlert(data.message, 'success');
      await fetchUsers();
    } catch (err) {
      showPageAlert(err.message || 'Gagal menghapus pengguna.', 'error');
    }
  }

  // Event listeners filter & live search
  if (filterForm) {
    filterForm.addEventListener('submit', (ev) => {
      ev.preventDefault();
      scheduleFetch(true);
    });
  }

  if (searchInput) {
    searchInput.addEventListener('input', () => scheduleFetch(false));
  }

  if (roleSelect) {
    roleSelect.addEventListener('change', () => scheduleFetch(true));
  }

  if (statusSelect) {
    statusSelect.addEventListener('change', () => scheduleFetch(true));
  }

  if (resetFilterBtn) {
    resetFilterBtn.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      if (roleSelect) roleSelect.value = '';
      if (statusSelect) statusSelect.value = '';
      scheduleFetch(true);
      if (searchInput) searchInput.focus();
    });
  }

  // Bind tombol edit/status/hapus yang di-render awal oleh PHP
  function bindInitialTableButtons() {
    tbody.querySelectorAll('.js-edit-user').forEach((btn) => {
      btn.addEventListener('click', () => {
        openEditModal({
          id: Number(btn.dataset.id),
          nama: btn.dataset.nama || '',
          username: btn.dataset.username || '',
          role: btn.dataset.role || 'staf',
          aktif: Number(btn.dataset.aktif ?? 1),
          is_self: btn.dataset.self === '1',
        });
      });
    });

    tbody.querySelectorAll('.js-toggle-status').forEach((btn) => {
      btn.addEventListener('click', () => {
        handleToggleStatus({
          id: Number(btn.dataset.id),
          nama: btn.dataset.nama || '',
          aktif: Number(btn.dataset.aktif ?? 1),
        });
      });
    });

    tbody.querySelectorAll('.js-delete-user').forEach((btn) => {
      btn.addEventListener('click', () => {
        handleDeleteUser({
          id: Number(btn.dataset.id),
          nama: btn.dataset.nama || '',
        });
      });
    });
  }

  // Event listeners modal & form
  if (addBtn) {
    addBtn.addEventListener('click', openAddModal);
  }

  modal.querySelectorAll('[data-close-modal]').forEach((el) => {
    el.addEventListener('click', closeModal);
  });

  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape' && !modal.hidden) {
      closeModal();
    }
  });

  if (togglePassBtn && userPasswordInput) {
    togglePassBtn.addEventListener('click', () => {
      const show = userPasswordInput.type === 'password';
      userPasswordInput.type = show ? 'text' : 'password';
      togglePassBtn.textContent = show ? 'Sembunyikan' : 'Lihat';
      togglePassBtn.setAttribute('aria-pressed', String(show));
    });
  }

  // Username otomatis huruf kecil tanpa spasi saat diketik
  if (userUsernameInput) {
    userUsernameInput.addEventListener('input', () => {
      const pos = userUsernameInput.selectionStart;
      const cleaned = userUsernameInput.value.toLowerCase().replace(/\s+/g, '');
      if (cleaned !== userUsernameInput.value) {
        userUsernameInput.value = cleaned;
        if (pos !== null) {
          userUsernameInput.setSelectionRange(Math.max(0, pos - 1), Math.max(0, pos - 1));
        }
      }
    });
  }

  userForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    hideModalError();
    hidePageAlert();

    const isEdit = userIdInput.value.trim() !== '';
    const nama = userNamaInput.value.trim();
    const username = userUsernameInput.value.trim().toLowerCase();
    const password = userPasswordInput.value;

    if (!nama) {
      showModalError('Nama lengkap wajib diisi.');
      userNamaInput.focus();
      return;
    }
    if (!/^[a-z0-9_.]{3,50}$/.test(username)) {
      showModalError('Username harus 3-50 karakter (huruf kecil, angka, titik, atau garis bawah).');
      userUsernameInput.focus();
      return;
    }
    if (!isEdit && password.length < 6) {
      showModalError('Password wajib diisi minimal 6 karakter.');
      userPasswordInput.focus();
      return;
    }
    if (isEdit && password.length > 0 && password.length < 6) {
      showModalError('Password baru minimal 6 karakter.');
      userPasswordInput.focus();
      return;
    }

    const formData = new FormData(userForm);
    // Pastikan nilai role & aktif tetap terkirim jika select sedang disabled (akun sendiri)
    formData.set('role', userRoleSelect.value);
    formData.set('aktif', userAktifSelect.value);
    formData.set('username', username);

    const originalLabel = submitBtn ? submitBtn.textContent : '';
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Menyimpan...';
    }

    try {
      const data = await postAction(formData);
      if (!data) return;
      closeModal();
      showPageAlert(data.message, 'success');
      await fetchUsers();
    } catch (err) {
      showModalError(err.message || 'Gagal menyimpan data pengguna.');
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.textContent = originalLabel;
      }
    }
  });

  bindInitialTableButtons();
  updateResetButtonVisibility();
});
