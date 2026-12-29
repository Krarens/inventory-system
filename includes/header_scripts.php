<?php
/**
 * Shared header scripts (included from header.php, only for signed-in users):
 *  - auto-logout when the tab / browser window is closed
 *  - dark-mode toggle (dropdown switch + mobile menu item)
 *  - Change Password modal (AJAX submit, no page reload)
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

<script>
(function () {
    var sw  = document.getElementById('darkModeSwitch');
    var mob = document.getElementById('darkModeSwitchMobile');

    function isDark() {
        return document.documentElement.getAttribute('data-bs-theme') === 'dark';
    }

    function setTheme(dark) {
        if (dark) {
            document.documentElement.setAttribute('data-bs-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-bs-theme');
        }
        try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) {}
        if (sw) sw.checked = dark;
        if (mob) mob.lastChild.textContent = dark ? 'Light Mode' : 'Dark Mode';
    }

    if (sw) {
        sw.checked = isDark();
        sw.addEventListener('change', function () { setTheme(sw.checked); });
    }
    if (mob) {
        mob.lastChild.textContent = isDark() ? 'Light Mode' : 'Dark Mode';
        mob.addEventListener('click', function (e) {
            e.preventDefault();
            setTheme(!isDark());
        });
    }
})();
</script>
<script>
(function () {
    // ---- Change Password modal (AJAX submit, no page reload) ----
    var modalEl = document.getElementById('changePasswordModal');
    if (!modalEl) return;

    var form    = document.getElementById('cpForm');
    var alertEl = document.getElementById('cpAlert');
    var submit  = document.getElementById('cpSubmit');

    function showAlert(type, msg) {
        alertEl.className = 'alert alert-' + type;
        alertEl.textContent = msg;
        alertEl.classList.remove('d-none');
    }
    function hideAlert() {
        alertEl.classList.add('d-none');
    }

    // Eye toggles (modal only)
    modalEl.querySelectorAll('.pw-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.dataset.target);
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '&#128584;' : '&#128065;';
            input.focus();
        });
    });

    // Live hints
    var newPass     = document.getElementById('cp_new');
    var confirmPass = document.getElementById('cp_confirm');
    var newHint     = document.getElementById('cp_newHint');
    var confirmHint = document.getElementById('cp_confirmHint');

    function updateHints() {
        if (newPass.value.length >= 8) {
            newHint.textContent = '\u2713 At least 8 characters';
            newHint.className = 'form-text text-success';
        } else {
            newHint.textContent = 'At least 8 characters.';
            newHint.className = 'form-text';
        }
        if (confirmPass.value === '') {
            confirmHint.textContent = '';
            confirmHint.className = 'form-text';
        } else if (confirmPass.value === newPass.value) {
            confirmHint.textContent = '\u2713 Passwords match';
            confirmHint.className = 'form-text text-success';
        } else {
            confirmHint.textContent = '\u2717 Passwords do not match';
            confirmHint.className = 'form-text text-danger';
        }
    }
    newPass.addEventListener('input', updateHints);
    confirmPass.addEventListener('input', updateHints);

    // Reset the modal when it closes
    modalEl.addEventListener('hidden.bs.modal', function () {
        form.reset();
        hideAlert();
        updateHints();
        modalEl.querySelectorAll('.pw-toggle').forEach(function (btn) {
            var input = document.getElementById(btn.dataset.target);
            if (input) input.type = 'password';
            btn.innerHTML = '&#128065;';
        });
    });

    // AJAX submit
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        hideAlert();
        submit.disabled = true;

        var data = new FormData(form);
        data.append('ajax', '1');

        fetch(<?= json_encode(url('change-password')) ?>, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (res.ok) {
                showAlert('success', res.message || 'Your password has been changed successfully!');
                form.reset();
                updateHints();
                setTimeout(function () {
                    var m = bootstrap.Modal.getInstance(modalEl);
                    if (m) m.hide();
                }, 1400);
            } else {
                showAlert('danger', res.error || 'Something went wrong. Please try again.');
            }
        })
        .catch(function () {
            showAlert('danger', 'Request failed. Please try again.');
        })
        .then(function () { submit.disabled = false; });
    });
})();
</script>