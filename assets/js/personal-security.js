(() => {
  'use strict';
  const input = document.getElementById('personal-password');
  if (!input) return;
  const status = document.getElementById('personal-strength');
  const segments = document.querySelectorAll('.personal-meter span');
  const items = document.querySelectorAll('.personal-checks li');
  function update() {
    const p = input.value;
    const bytes = new TextEncoder().encode(p).length;
    const checks = [Array.from(p).length >= 12 && bytes <= 72, /[A-Z]/.test(p), /[a-z]/.test(p), /[0-9]/.test(p), /[^A-Za-z0-9\s]/.test(p)];
    const n = checks.filter(Boolean).length;
    const level = !p ? '' : !checks[0] || n < 3 ? 'weak' : n < 5 ? 'medium' : 'strong';
    status.textContent = !p ? 'Chưa nhập mật khẩu.' : level === 'weak' ? 'Cần cải thiện' : level === 'medium' ? 'Đạt một số tiêu chí' : 'Đạt đủ tiêu chí cơ bản';
    status.className = level;
    segments.forEach((s,i) => { s.className = i < n ? level : ''; });
    items.forEach((el,i) => { el.classList.toggle('met', checks[i]); });
  }
  input.addEventListener('input', update);
  window.addEventListener('pagehide', () => { input.value = ''; update(); });
})();
