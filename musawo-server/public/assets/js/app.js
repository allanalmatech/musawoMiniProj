/* Musawo dashboard - shared behaviour (no framework). */
(function () {
    'use strict';
    var base = document.body.dataset.base || '';
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');

    /** POST form data with the CSRF token and return the parsed JSON response. */
    window.musawoPost = function (path, data) {
        var body = new URLSearchParams(data || {});
        return fetch(base + path, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': csrfMeta ? csrfMeta.content : '', 'Accept': 'application/json' },
            body: body
        }).then(function (response) {
            return response.json().catch(function () { return { success: false, error: { message: 'Unexpected response from the server.' } }; });
        });
    };
    window.musawoGet = function (path) {
        return fetch(base + path, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); });
    };
    window.musawoUrl = function (path) { return base + path; };
    window.musawoEscape = function (value) {
        var div = document.createElement('div');
        div.textContent = value === null || value === undefined ? '' : String(value);
        return div.innerHTML;
    };

    // Ask before destructive actions: <form data-confirm="..."> or <button data-confirm="...">
    document.addEventListener('submit', function (event) {
        var message = event.target.dataset.confirm || (event.submitter && event.submitter.dataset.confirm);
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });

    // Auto-submit filters: <select data-autosubmit>
    document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });

    // Show or hide a block with a checkbox: <input type=checkbox data-toggle-target="#id" data-toggle-invert>
    document.querySelectorAll('[data-toggle-target]').forEach(function (box) {
        var target = document.querySelector(box.dataset.toggleTarget);
        var apply = function () {
            if (target) { target.classList.toggle('d-none', box.hasAttribute('data-toggle-invert') ? box.checked : !box.checked); }
        };
        box.addEventListener('change', apply);
        apply();
    });

    if (document.body.dataset.signedIn !== '1' || document.body.classList.contains('bare')) {
        return;
    }

    // Unread notifications badge, refreshed every minute
    var unread = document.getElementById('nav-unread');
    function refreshUnread() {
        window.musawoGet('/dashboard/notifications.php?count=1').then(function (res) {
            if (!unread || !res || !res.success) { return; }
            unread.textContent = res.data.unread > 99 ? '99+' : res.data.unread;
            unread.classList.toggle('d-none', res.data.unread === 0);
        }).catch(function () {});
    }
    refreshUnread();
    setInterval(refreshUnread, 60000);

    // Clinicians: heartbeat every 10 minutes while a dashboard page is open
    if (document.body.dataset.doctor === '1') {
        var beat = function () { window.musawoPost('/dashboard/availability.php', { action: 'heartbeat' }).catch(function () {}); };
        beat();
        setInterval(beat, 600000);
    }
})();
