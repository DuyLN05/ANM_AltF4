/* Presentation only: native POST, no credential reads, storage, requests or authorization. */
(() => {
  'use strict';
  const body = document.body;
  body.classList.add('sa6');
  const svg = '<svg viewBox="0 0 48 32" aria-hidden="true" fill="none"><path class="sa6-eye-outline" d="M3 16Q24 -5 45 16Q24 37 3 16Z"/><g class="sa6-pupil"><circle cx="24" cy="16" r="8"/><circle cx="26" cy="13" r="2.6" class="sa6-glint"/></g><path class="sa6-slash" d="M8 4L40 28"/></svg>';
  document.querySelectorAll('input[type="password"]').forEach((field, i) => {
    const wrap = document.createElement('span');
    wrap.className = 'sa6-password';
    field.before(wrap); wrap.append(field);
    const button = document.createElement('button');
    button.type = 'button'; button.className = 'sa6-eye';
    field.id ||= 'sa6-password-' + i;
    button.setAttribute('aria-controls', field.id);
    button.innerHTML = svg;
    wrap.append(button);
    const setVisible = visible => {
      field.type = visible ? 'text' : 'password';
      button.setAttribute('aria-pressed', String(visible));
      button.setAttribute('aria-label', visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
      button.title = visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu';
      wrap.classList.toggle('revealed', visible);
    };
    setVisible(false);
    button.addEventListener('click', () => setVisible(field.type === 'password'));
    field.form?.addEventListener('submit', () => setVisible(false));
    window.addEventListener('pagehide', () => setVisible(false));
    window.addEventListener('pageshow', () => setVisible(false));
    document.addEventListener('visibilitychange', () => { if(document.hidden) setVisible(false); });
  });
  const auth = document.querySelector('.auth-inner');
  if (auth) {
    const orbit = document.createElement('div');
    orbit.className = 'sa6-orbits'; orbit.setAttribute('aria-hidden','true');
    orbit.innerHTML = '<i></i><i></i><i></i>';
    auth.parentNode.prepend(orbit);
    const panel = document.createElement('div');
    panel.className = 'sa6-console';
    panel.innerHTML = '<div class="sa6-console-head"><span class="sa6-lamps" aria-hidden="true">● ● ●</span> SECURITY CONSOLE</div><div class="sa6-log" role="status" aria-live="polite">[SYSTEM] Giao diện xác thực sẵn sàng.<br>[STATUS] Đang chờ yêu cầu.</div>';
    auth.append(panel);
    const form = auth.querySelector('form');
    form?.addEventListener('submit', () => {
      auth.classList.add('sa6-submitting');
      panel.querySelector('.sa6-log').textContent = '[REQUEST] Đang gửi yêu cầu đến máy chủ…';
      const submit = form.querySelector('button[type="submit"]');
      if (submit) submit.textContent = 'ĐANG XỬ LÝ…';
      // Do not intercept submission. PHP determines the result and redirects.
    });
    window.addEventListener('pageshow', e => {
      if(e.persisted && auth.classList.contains('sa6-submitting')) location.reload();
    });
  }
  const hero = document.querySelector('.v5-hero-card');
  if (hero && body.dataset.authenticated === '1') {
    const state = document.createElement('div');
    state.className = 'sa6-session';
    state.textContent = '● PHIÊN ĐÃ XÁC THỰC · Quyền được kiểm tra tại máy chủ';
    hero.before(state);
  }
  const error = document.querySelector('.sa-error');
  if (error) error.classList.add('sa6-denied');
  if (document.querySelector('.v5-fireflies, .sa6-orbits, .v5-hero-card')) {
    const pause = document.createElement('button');
    pause.type = 'button'; pause.className = 'sa6-motion';
    pause.textContent = 'Ⅱ'; pause.setAttribute('aria-label','Tạm dừng hiệu ứng');
    pause.setAttribute('aria-pressed','false');
    pause.addEventListener('click', () => {
      const off = body.classList.toggle('sa6-paused');
      pause.textContent = off ? '▶' : 'Ⅱ';
      pause.setAttribute('aria-pressed', String(off));
      pause.setAttribute('aria-label', off ? 'Tiếp tục hiệu ứng' : 'Tạm dừng hiệu ứng');
    });
    body.append(pause);
  }
})();
