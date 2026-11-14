/* Musawo: pick a location on a Leaflet map, with manual entry and "use my location". */
(function () {
    'use strict';
    var el = document.getElementById('picker-map');
    if (!el || typeof L === 'undefined') { return; }
    var latInput = document.getElementById('lat');
    var lngInput = document.getElementById('lng');
    var center = (window.MUSAWO && window.MUSAWO.center) || { lat: -0.6152, lng: 30.6582 };
    var start = latInput.value && lngInput.value ? [parseFloat(latInput.value), parseFloat(lngInput.value)] : [center.lat, center.lng];
    var map = L.map(el).setView(start, 14);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    var marker = latInput.value ? L.marker(start, { draggable: true }).addTo(map) : null;

    function place(lat, lng, pan) {
        latInput.value = lat.toFixed(7);
        lngInput.value = lng.toFixed(7);
        if (!marker) {
            marker = L.marker([lat, lng], { draggable: true }).addTo(map);
            marker.on('dragend', function () { var p = marker.getLatLng(); place(p.lat, p.lng, false); });
        } else {
            marker.setLatLng([lat, lng]);
        }
        if (pan) { map.setView([lat, lng], Math.max(map.getZoom(), 15)); }
    }
    if (marker) { marker.on('dragend', function () { var p = marker.getLatLng(); place(p.lat, p.lng, false); }); }
    map.on('click', function (e) { place(e.latlng.lat, e.latlng.lng, false); });
    [latInput, lngInput].forEach(function (input) {
        input.addEventListener('change', function () {
            var lat = parseFloat(latInput.value), lng = parseFloat(lngInput.value);
            if (!isNaN(lat) && !isNaN(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180) { place(lat, lng, true); }
        });
    });
    var btn = document.getElementById('use-location');
    if (btn) {
        btn.addEventListener('click', function () {
            if (!navigator.geolocation) { alert('Your browser cannot share its location. Click the map instead.'); return; }
            btn.disabled = true;
            navigator.geolocation.getCurrentPosition(function (pos) {
                btn.disabled = false; place(pos.coords.latitude, pos.coords.longitude, true);
            }, function () {
                btn.disabled = false; alert('Location is not available. Click the map or type the coordinates.');
            }, { enableHighAccuracy: true, timeout: 10000 });
        });
    }
    setTimeout(function () { map.invalidateSize(); }, 200);
})();
