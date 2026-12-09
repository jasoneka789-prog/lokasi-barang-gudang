// Script khusus page: Logout
document.addEventListener('DOMContentLoaded', () => {
  // Cegah klik ganda saat form konfirmasi logout dikirim
  const logoutForm = document.getElementById('logout-form');
  const confirmBtn = document.getElementById('btn-confirm-logout');

  if (logoutForm && confirmBtn) {
    logoutForm.addEventListener('submit', () => {
      confirmBtn.disabled = true;
      confirmBtn.textContent = 'Sedang keluar...';
    });
  }

  // Hitung mundur menuju halaman login setelah logout berhasil
  const countdownEl = document.getElementById('logout-countdown');
  const secEl = document.getElementById('countdown-sec');

  if (countdownEl && secEl) {
    const targetUrl = countdownEl.dataset.redirectUrl || 'login.php';
    let remaining = parseInt(secEl.textContent || '3', 10);
    if (Number.isNaN(remaining) || remaining < 1) {
      remaining = 3;
    }

    const timer = window.setInterval(() => {
      remaining -= 1;
      if (remaining <= 0) {
        window.clearInterval(timer);
        window.location.replace(targetUrl);
        return;
      }
      secEl.textContent = String(remaining);
    }, 1000);
  }
});
