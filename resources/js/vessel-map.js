// Last known position on a map, plus the recent track. Third-party data: the marker says how old it is.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

function boot(element) {
    const track = JSON.parse(element.dataset.track || '[]');
    if (track.length === 0) {
        return;
    }

    const latest = track[track.length - 1];
    const map = L.map(element, { scrollWheelZoom: false, attributionControl: true })
        .setView([latest.lat, latest.lon], track.length > 1 ? 7 : 9);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; OpenStreetMap',
    }).addTo(map);

    if (track.length > 1) {
        L.polyline(track.map((p) => [p.lat, p.lon]), { color: '#17698c', weight: 2, opacity: 0.6, dashArray: '4 4' }).addTo(map);
        track.slice(0, -1).forEach((point) => {
            L.circleMarker([point.lat, point.lon], { radius: 3, color: '#17698c', weight: 1, fillOpacity: 0.5 })
                .bindPopup(`${point.reported}`)
                .addTo(map);
        });
    }

    L.circleMarker([latest.lat, latest.lon], { radius: 7, color: '#17698c', weight: 2, fillColor: '#17698c', fillOpacity: 0.9 })
        .bindPopup(element.dataset.label || '')
        .addTo(map)
        .openPopup();

    // The container starts hidden inside a card on some layouts; Leaflet needs a nudge once it is laid out.
    requestAnimationFrame(() => map.invalidateSize());
}

document.querySelectorAll('[data-vessel-map]').forEach(boot);
