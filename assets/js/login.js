// Script khusus page: Login
document.addEventListener('DOMContentLoaded', () => {
  const passwordInput = document.getElementById('password');
  const toggleBtn = document.getElementById('togglePassword');

  if (!passwordInput || !toggleBtn) {
    return;
  }

  const eyeIcon = toggleBtn.querySelector('.icon-eye');
  const eyeOffIcon = toggleBtn.querySelector('.icon-eye-off');

  toggleBtn.addEventListener('click', () => {
    const isHidden = passwordInput.type === 'password';
    passwordInput.type = isHidden ? 'text' : 'password';

    if (eyeIcon && eyeOffIcon) {
      eyeIcon.hidden = isHidden;
      eyeOffIcon.hidden = !isHidden;
    }

    toggleBtn.setAttribute('aria-pressed', String(isHidden));
    toggleBtn.setAttribute(
      'aria-label',
      isHidden ? 'Sembunyikan password' : 'Tampilkan password'
    );
  });
});
