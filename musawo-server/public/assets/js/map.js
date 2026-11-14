/* Musawo dashboard map: facilities (coloured by availability) + live active cases linked to their facility. */
(function () {
    'use strict';
    var d = window.MUSAWO || {};
    var esc = window.musawoEscape;
    if (typeof L === 'undefined') { return; }
    var colours = { green: '#16a34a', amber: '#f59e0b', grey: '#94a3b8' };
    var map = L.map('map').setView([d.center.lat, d.center.lng], 13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    var bounds = [];
    (d.facilities || []).forEach(function (f) {
        var icon = L.divIcon({ className: '', iconSize: [26, 26], iconAnchor: [13, 13],
            html: '<div style="width:26px;height:26px;border-radius:50%;background:' + colours[f.marker] + ';border:3px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4);display:grid;place-items:center;color:#fff;font-weight:700;font-size:13px">+</div>' });
        var html = '<strong>' + esc(f.name) + '</strong><br>' + esc((f.type || '').replace(/_/g, ' '))
            + (f.status ? ' &middot; <em>' + esc(f.status) + '</em>' : '')
            + '<br>' + (f.is_open ? 'Open now' : 'Closed') + ' &middot; ' + f.available_doctors + ' available, ' + f.on_call_doctors + ' on call'
            + (f.emergency_phone ? '<br><a href="tel:' + esc(f.emergency_phone) + '">' + esc(f.emergency_phone) + '</a>' : '')
            + (f.can_open ? '<br><a href="' + esc(f.url) + '">Open facility</a>' : '');
        L.marker([f.lat, f.lng], { icon: icon }).addTo(map).bindPopup(html);
        bounds.push([f.lat, f.lng]);
    });
    if (bounds.length > 1) { map.fitBounds(bounds, { padding: [40, 40] }); }

    if (!d.casesFeed) { return; }
    var caseLayer = L.layerGroup().addTo(map);
    var version = '';
    function loadCases() {
        fetch(d.casesFeed, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (res) {
            if (!res.success) { return; }
            version = res.data.version;
            caseLayer.clearLayers();
            res.data.cases.forEach(function (c) {
                var colour = c.status === 'unassigned_alert' ? '#7f1d1d' : c.severity === 'critical' ? '#dc2626' : c.severity === 'urgent' ? '#f59e0b' : '#0ea5e9';
                L.circleMarker([c.lat, c.lng], { radius: 8, color: '#fff', weight: 2, fillColor: colour, fillOpacity: 1 }).addTo(caseLayer)
                    .bindPopup('<strong>' + esc(c.ref) + '</strong><br>' + esc(c.category) + ' &middot; ' + esc(c.severity) + '<br>' + esc(c.status.replace(/_/g, ' '))
                        + (c.facility ? '<br>&rarr; ' + esc(c.facility.name) : '') + '<br><a href="' + esc(c.url) + '">Open case</a>');
                if (c.facility) { L.polyline([[c.lat, c.lng], [c.facility.lat, c.facility.lng]], { color: colour, weight: 2, dashArray: '5 6' }).addTo(caseLayer); }
            });
        }).catch(function () {});
    }
    loadCases();
    var toggle = document.getElementById('show-cases');
    if (toggle) { toggle.addEventListener('change', function () { if (toggle.checked) { caseLayer.addTo(map); } else { map.removeLayer(caseLayer); } }); }
    if (window.EventSource) {
        var errors = 0;
        var es = new EventSource(d.sse);
        es.addEventListener('version', function (e) { errors = 0; if (JSON.parse(e.data).version !== version) { loadCases(); } });
        es.onerror = function () { if (++errors >= 3) { es.close(); setInterval(loadCases, 5000); } };
    } else {
        setInterval(loadCases, 5000);
    }
})();
