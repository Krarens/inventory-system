<?php
/**
 * Shared header scripts (included from header.php, only for signed-in users):
 *  - auto-logout when the tab / browser window is closed
 *  - dark-mode toggle (dropdown switch + mobile menu item)
 */
?>
<script>
(function () {
    // ---- Auto-logout when the browser / tab is closed ----
    // navigator.sendBeacon fires even during page unload, so the account is
    // marked offline right away instead of waiting for the inactivity timeout.
    var logoutUrl = <?= json_encode(url('auth/browser_close.php')) ?>;
    var loggingOut = false;

    // Clicking the normal Logout link already ends the session -> skip the beacon
    document.querySelectorAll('a[href$="/logout"]').forEach(function (a) {
        a.addEventListener('click', function () { loggingOut = true; });
    });

    function notifyClose() {
        if (loggingOut) return;
        loggingOut = true;
        try {
            if (navigator.sendBeacon) {
                navigator.sendBeacon(logoutUrl, new Blob(['1'], { type: 'text/plain' }));
            } else {
                fetch(logoutUrl, { method: 'POST', keepalive: true, credentials: 'same-origin' });
            }
        } catch (e) {}
    }

    // Fires when the tab / window is closed
    window.addEventListener('pagehide', function (e) {
        if (!e.persisted) notifyClose();   // ignore bfcache restores
    });
})();
</script>
