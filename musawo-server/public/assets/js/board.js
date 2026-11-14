/* Musawo live case board: SSE with automatic fallback to polling every 5 seconds. */
(function () {
    'use strict';
    var cfg = window.MUSAWO || {};
    var esc = window.musawoEscape;
    var known = null;            // ids of pending cases already seen
    var version = '';
    var pollTimer = null;
    var source = null;
    var failures = 0;
    var audioCtx = null;
    var dot = document.getElementById('live-dot');
    var label = document.getElementById('live-label');

    function setLive(mode) {
        dot.className = 'live-dot' + (mode === 'sse' ? ' on' : mode === 'poll' ? ' poll' : '');
        label.textContent = mode === 'sse' ? 'Live' : mode === 'poll' ? 'Live (polling every 5 s)' : 'Reconnecting...';
    }

    // Alert sound with the Web Audio API (no file to download). Browsers allow it after one click.
    function beep() {
        try {
            audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
            [0, 0.35, 0.7].forEach(function (offset) {
                var osc = audioCtx.createOscillator(), gain = audioCtx.createGain();
                osc.type = 'square'; osc.frequency.value = 880;
                gain.gain.setValueAtTime(0.15, audioCtx.currentTime + offset);
                gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + offset + 0.25);
                osc.connect(gain); gain.connect(audioCtx.destination);
                osc.start(audioCtx.currentTime + offset); osc.stop(audioCtx.currentTime + offset + 0.26);
            });
        } catch (e) { /* sound not available */ }
    }
    document.getElementById('enable-alerts').addEventListener('click', function () {
        beep();
        if ('Notification' in window && Notification.permission === 'default') { Notification.requestPermission(); }
        this.textContent = 'Alerts enabled';
        this.disabled = true;
    });

    function countdown(deadline) {
        if (!deadline) { return ''; }
        var s = Math.round((new Date(deadline).getTime() - Date.now()) / 1000);
        return s > 0 ? 'escalates in ' + s + ' s' : 'escalating...';
    }

    function card(c, isNew) {
        var cls = 'case-card sev-' + c.severity + (c.status === 'unassigned_alert' ? ' alert-case' : '') + (isNew ? ' is-new' : '');
        var html = '<div class="' + cls + '" data-id="' + c.id + '">'
            + '<div class="d-flex justify-content-between"><a class="ref" href="' + esc(c.url) + '">' + esc(c.ref) + '</a>'
            + '<span class="badge ' + ({ critical: 'text-bg-danger', urgent: 'text-bg-warning', moderate: 'text-bg-info', low: 'text-bg-secondary' }[c.severity] || '') + '">' + esc(c.severity) + '</span></div>'
            + '<div>' + esc(c.category) + (c.patient_type === 'other' ? ' <span class="small text-muted">(someone else)</span>' : '') + '</div>'
            + '<div class="meta">' + (c.status === 'unassigned_alert' ? '<strong class="text-danger">NO CLINICIAN - act now</strong>' : esc(c.facility || '-'))
            + (c.doctor ? ' &middot; ' + esc(c.doctor) : '') + '</div>'
            + '<div class="meta">' + esc(new Date(c.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }))
            + (c.status === 'pending' ? ' &middot; round ' + c.round + ' &middot; <span data-deadline="' + esc(c.deadline || '') + '">' + countdown(c.deadline) + '</span>' : ' &middot; ' + esc(c.status.replace(/_/g, ' '))) + '</div>';
        if (cfg.canAct && c.awaiting_me) {
            html += '<div class="d-flex gap-2 mt-2"><button class="btn btn-success btn-sm flex-grow-1" data-act="accept" data-id="' + c.id + '">Accept</button>'
                + '<button class="btn btn-outline-danger btn-sm" data-act="decline" data-id="' + c.id + '">Decline</button></div>';
        }
        return html + '</div>';
    }

    function render(data) {
        var pendingIds = data.columns.pending.map(function (c) { return c.id; });
        var fresh = known === null ? [] : pendingIds.filter(function (id) { return known.indexOf(id) === -1; });
        Object.keys(data.columns).forEach(function (col) {
            var list = data.columns[col];
            document.querySelector('[data-col="' + col + '"]').innerHTML = list.length
                ? list.map(function (c) { return card(c, fresh.indexOf(c.id) !== -1); }).join('')
                : '<div class="text-muted small text-center py-3">Nothing here</div>';
            document.querySelector('[data-count="' + col + '"]').textContent = list.length;
        });
        if (fresh.length) {
            beep();
            var first = data.columns.pending.filter(function (c) { return c.id === fresh[0]; })[0];
            if (first && 'Notification' in window && Notification.permission === 'granted') {
                var n = new Notification('New ' + first.severity + ' emergency: ' + first.category, { body: first.ref + (first.facility ? ' - ' + first.facility : ''), tag: 'case-' + first.id, requireInteraction: first.severity === 'critical' });
                n.onclick = function () { window.focus(); window.location.href = first.url; };
            }
            document.title = '(' + fresh.length + ') New case - Musawo';
            setTimeout(function () { document.title = 'Live case board - Musawo'; }, 15000);
        }
        known = pendingIds;
        version = data.version;
        document.getElementById('updated-at').textContent = new Date().toLocaleTimeString();
    }

    function load() {
        return window.musawoGet(cfg.feed.replace(document.body.dataset.base, '')).then(function (res) {
            if (res && res.success) { render(res.data); }
        }).catch(function () {});
    }

    function startPolling() {
        if (pollTimer) { return; }
        setLive('poll');
        pollTimer = setInterval(load, 5000);
    }

    function startSse() {
        if (!window.EventSource) { startPolling(); return; }
        source = new EventSource(cfg.sse);
        source.addEventListener('version', function (e) {
            failures = 0;
            setLive('sse');
            var d = JSON.parse(e.data);
            if (d.version !== version) { load(); }
        });
        source.onopen = function () { setLive('sse'); };
        source.onerror = function () {
            failures++;
            // The server closes the stream every ~25 s on purpose; only give up after repeated errors.
            if (failures >= 3) { source.close(); startPolling(); } else { setLive('reconnecting'); }
        };
    }

    document.getElementById('board').addEventListener('click', function (e) {
        var btn = e.target.closest('[data-act]');
        if (!btn) { return; }
        var data = { action: btn.dataset.act, case_id: btn.dataset.id };
        if (btn.dataset.act === 'decline') {
            var reason = window.prompt('Reason for declining (optional):', '');
            if (reason === null) { return; }
            data.reason = reason;
        }
        btn.disabled = true;
        window.musawoPost('/dashboard/cases/feed.php', data).then(function (res) {
            if (!res.success) { alert(res.error ? res.error.message : 'The action failed.'); }
            if (res.success && res.data.url) { window.location.href = res.data.url; return; }
            load();
        });
    });

    setInterval(function () {
        document.querySelectorAll('[data-deadline]').forEach(function (el) { el.textContent = countdown(el.dataset.deadline); });
    }, 1000);

    load().then(startSse);
})();
