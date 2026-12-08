// Script khusus page: Manajemen Pengguna
// Username otomatis huruf kecil tanpa spasi saat diketik.
document.addEventListener('DOMContentLoaded', () => {
  const username = document.getElementById('username');
  if (!username) return;
  username.addEventListener('input', () => {
    const pos = username.selectionStart;
    username.value = username.value.toLowerCase().replace(/\s+/g, '');
    username.setSelectionRange(pos, pos);
  });
});
