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
            result.textContent = 'Đã sao chép bản nháp.';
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

function setupIncidentEditor(form) {
    const modal = form.closest('dialog');
    const place = form.elements.namedItem('location');
    const note = form.elements.namedItem('body');
    const tabs = Array.from(form.querySelectorAll('[role="tab"]'));
    const initialTab = tabs.find(tab => tab.getAttribute('aria-selected') === 'true');
    const panelFor = tab => document.getElementById(tab.getAttribute('aria-controls'));
    const activePanel = () => form.querySelector('[role="tabpanel"]:not([hidden])');
    const checked = () => Array.from(form.querySelectorAll('input[type="checkbox"]:checked'));
    const review = form.querySelector('.selection-review');
    const items = review.querySelector('.selection-items');
    const submit = form.querySelector('[type="submit"]');
    const placeError = one('#location-error');
    const tasksError = one('#tasks-error');

    // Hide inactive groups without disabling their checked inputs on submission.
    function showTab(current) {
        for (const tab of tabs) {
            const active = tab === current;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            panelFor(tab).hidden = !active;
        }
    }
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => showTab(tab));
        tab.addEventListener('keydown', event => {
            const next = {
                ArrowLeft: (index + tabs.length - 1) % tabs.length,
                ArrowRight: (index + 1) % tabs.length,
                Home: 0, End: tabs.length - 1,
            }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            showTab(tabs[next]);
            tabs[next].focus();
        });
    });

    function updateSelection() {
        const selected = checked();
        for (const tab of tabs) {
            const count = panelFor(tab).querySelectorAll('input:checked').length;
            const badge = tab.querySelector('.tab-count');
            badge.hidden = !count;
            badge.textContent = count ? String(count) : '';
        }
        if (selected.length) tasksError.hidden = true;
        review.hidden = !selected.length;
        if (!selected.length) review.querySelector('details').open = false;
        review.querySelector('[data-task-count]').textContent = 'Đã chọn ' + selected.length + ' mục';
        items.replaceChildren();
        selected.forEach((choice, index) => {
            const label = choice.labels[0].textContent.trim();
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.setAttribute('aria-label', 'Bỏ chọn ' + label);
            remove.append(label, modal.querySelector('[data-close] svg').cloneNode(true));
            remove.addEventListener('click', () => {
                choice.checked = false;
                updateSelection();
                (items.children[index] || items.lastElementChild || activePanel().querySelector('input')).focus();
            });
            items.append(remove);
        });
    }
    form.querySelector('fieldset').addEventListener('change', updateSelection);
    form.querySelector('[data-clear-tasks]').addEventListener('click', () => {
        checked().forEach(choice => { choice.checked = false; });
        updateSelection();
        activePanel().querySelector('input').focus();
    });

    function updateNote() {
        form.querySelector('[data-note-count]').textContent = note.value.length + '/' + note.maxLength;
    }
    note.addEventListener('input', updateNote);
    place.addEventListener('input', () => {
        if (place.validity.valid) {
            placeError.hidden = true;
            place.removeAttribute('aria-invalid');
        }
    });

    // Closing with Escape or the cross keeps a draft on this page. Cancel discards it.
    form.querySelector('[data-discard]').addEventListener('click', () => {
        form.reset();
        showTab(initialTab);
        placeError.hidden = tasksError.hidden = true;
        place.removeAttribute('aria-invalid');
        review.querySelector('details').open = false;
        updateSelection();
        updateNote();
        form.querySelector('.editor-fields').scrollTop = 0;
        modal.close();
    });

    form.noValidate = true;
    form.addEventListener('submit', event => {
        if (submit.disabled) return event.preventDefault();
        placeError.hidden = place.validity.valid;
        place.setAttribute('aria-invalid', String(!placeError.hidden));
        tasksError.hidden = checked().length > 0;
        if (!placeError.hidden || !tasksError.hidden) {
            event.preventDefault();
            const target = !placeError.hidden ? place : activePanel().querySelector('input');
            target.focus();
            target.scrollIntoView({block:'center'});
            return;
        }
        place.value = place.value.trim();
        submit.disabled = true;
        submit.textContent = 'Đang gửi…';
    });
    updateSelection();
    updateNote();
}

const incidentForm = one('.incident-form');
if (incidentForm) setupIncidentEditor(incidentForm);

all('[data-switcher]').forEach(section => {
    const controls = section.querySelectorAll('button[aria-controls]');
    controls.forEach(button => button.addEventListener('click', () => {
        for (const item of controls) {
            item.setAttribute('aria-pressed', String(item === button));
            document.getElementById(item.getAttribute('aria-controls')).hidden = item !== button;
        }
    }));
});

if (one('[data-state]')) {
    const search = one('[data-search]');
    const state = one('[data-state]');
    const group = one('[data-group]');
    const agent = one('[data-agent-filter]');
    const normalize = s => s.toLocaleLowerCase('vi').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replaceAll('đ','d');
    function filter() {
        const keyword = normalize(search.value.trim());
        let visible = 0;
        all('[data-row]').forEach(row => {
            const wrongGroup = group?.value && !row.dataset.groups.split(' ').includes(group.value);
            const wrongAgent = agent?.value && row.dataset.agent !== agent.value;
            row.hidden = wrongGroup || wrongAgent || (state.value && row.dataset.row !== state.value) || !normalize(row.textContent).includes(keyword);
            if (!row.hidden) visible++;
        });
        one('[data-empty]').hidden = visible > 0;
    }
    search.addEventListener('input', filter);
    state.addEventListener('change', filter);
    group?.addEventListener('change', filter);
    agent?.addEventListener('change', filter);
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
