/* Read-only session heartbeat. All authorization is still enforced by PHP. */
(function () {
    'use strict';
    if (document.body.dataset.authenticated !== '1') return;
    let pending = false;
    async function checkSession() {
        if (pending || document.visibilityState === 'hidden') return;
        pending = true;
        try {
            const response = await fetch('index.php?p=session_status', {
                method: 'GET', credentials: 'same-origin', cache: 'no-store',
                headers: { 'Accept': 'application/json' }
            });
            if (response.status === 401) {
                window.location.replace('index.php?p=login');
            }
        } catch (_) {
            // A temporarily stopped local server does not grant new permissions.
        } finally {
            pending = false;
        }
    }
    window.setInterval(checkSession, 15000);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') checkSession();
    });
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) checkSession();
    });
}());
