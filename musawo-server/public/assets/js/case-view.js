/* Musawo: case map with the patient's location and the facility, linked with a line. */
(function () {
    'use strict';
    var d = window.MUSAWO || {};
    var el = document.getElementById('case-map');
    if (!el || typeof L === 'undefined' || !d.case) { return; }
    var map = L.map(el);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    var patient = L.circleMarker([d.case.lat, d.case.lng], { radius: 9, color: '#dc2626', fillColor: '#ef4444', fillOpacity: .9 }).addTo(map).bindPopup('Patient: ' + window.musawoEscape(d.case.ref));
    if (d.facility) {
        var fac = L.marker([d.facility.lat, d.facility.lng]).addTo(map).bindPopup(window.musawoEscape(d.facility.name));
        L.polyline([[d.case.lat, d.case.lng], [d.facility.lat, d.facility.lng]], { color: '#0f766e', dashArray: '6 6' }).addTo(map);
        map.fitBounds(L.latLngBounds([patient.getLatLng(), fac.getLatLng()]).pad(0.3));
    } else {
        map.setView([d.case.lat, d.case.lng], 15);
    }
})();
