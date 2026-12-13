'use strict';

const one = selector => document.querySelector(selector);
const all = selector => document.querySelectorAll(selector);

// Recheck open tickets for all roles on return to this tab. Never navigate
// away from an open editor. The server still checks every submitted mutation.
const watchedTicket = one('[data-watch-ticket]');
if (watchedTicket) {
    const url = '?page=ticket&id=' + watchedTicket.dataset.watchTicket;
    let checking = false;
    window.addEventListener('focus', async () => {
        if (checking || one('dialog[open]') || document.hidden) return;
        checking = true;
        try {
            const response = await fetch(url, { method:'HEAD', cache:'no-store' });
            const changed = response.ok && response.headers.get('X-Ticket-State') !== watchedTicket.dataset.stateAtOpen;
            if (!one('dialog[open]') && (changed || [401,403].includes(response.status))) {
                window.location.replace(url);
            }
        } catch {
            // Keep the current page usable if the connection is interrupted.
        } finally {
            checking = false;
        }
    });
}

// A refresh after a denied action should load the current ticket or the allowed list.
const blockedWrite = one('[data-return-to]');
if (blockedWrite) history.replaceState(null, '', blockedWrite.dataset.returnTo);

const copyDraft = one('[data-copy-draft]');
if (copyDraft) {
    const text = one('#draft-text');
    const result = one('#draft .copy-result');
    copyDraft.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(text.value);
            result.textContent = 'Đã sao chép tiêu đề và nội dung.';
        } catch {
            text.focus();
            text.select();
            result.textContent = 'Đã chọn bản nháp. Hãy dùng lệnh Sao chép trên thiết bị của bạn.';
        }
    });
    one('#draft').addEventListener('close', () => { result.textContent = ''; });
}

all('[data-open]').forEach(button => {
    button.addEventListener('click', () => document.getElementById(button.dataset.open).showModal());
});
all('[data-close]').forEach(button => {
    button.addEventListener('click', () => button.closest('dialog').close());
});
all('[data-menu]').forEach(button => {
    button.addEventListener('click', () => document.body.classList.toggle('expanded'));
});
document.addEventListener('keydown', event => {
    if (event.key === 'Escape') document.body.classList.remove('expanded');
});

if (one('#login-form')) {
    const password = one('#password');
    const toggle = one('.toggle');
    function reveal(on) {
        password.type = on ? 'text' : 'password';
        toggle.setAttribute('aria-label', on ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
        toggle.setAttribute('aria-pressed', String(on));
    }
    toggle.addEventListener('click', () => reveal(password.type === 'password'));
}

if (one('[data-state]')) {
    const search = one('[data-search]');
    const state = one('[data-state]');
    const normalize = s => s.toLocaleLowerCase('vi').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replaceAll('đ','d');
    function filter() {
        const keyword = normalize(search.value.trim());
        let visible = 0;
        all('[data-row]').forEach(row => {
            row.hidden = (state.value && row.dataset.row !== state.value) || !normalize(row.textContent).includes(keyword);
            if (!row.hidden) visible++;
        });
        one('[data-empty]').hidden = visible > 0;
    }
    search.addEventListener('input', filter);
    state.addEventListener('change', filter);
    filter();
}

all('tr[data-row]').forEach(row => {
    const link = row.querySelector('a');
    if (link) row.addEventListener('click', event => {
        if (!event.target.closest('a') && !window.getSelection().toString()) link.click();
    });
});
window.addEventListener('pageshow', event => {
    if (event.persisted) window.location.reload();
});
