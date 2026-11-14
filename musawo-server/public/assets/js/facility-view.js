/* Musawo: small read-only map on the facility page. */
(function () {
    'use strict';
    var d = window.MUSAWO || {};
    var el = document.getElementById('facility-map');
    if (!el || typeof L === 'undefined') { return; }
    var map = L.map(el).setView([d.lat, d.lng], 15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    L.marker([d.lat, d.lng]).addTo(map).bindPopup(window.musawoEscape(d.name));
})();
