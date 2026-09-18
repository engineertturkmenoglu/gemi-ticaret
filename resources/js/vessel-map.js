// Last known position on a map, plus the recent track. Third-party data: the marker says how old it is.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

function boot(element) {
    if (element.dataset.fleet) {
        return bootFleet(element);
    }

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
        L.polyline(track.map((p) => [p.lat, p.lon]), { color: '#124c52', weight: 2, opacity: 0.6, dashArray: '4 4' }).addTo(map);
        track.slice(0, -1).forEach((point) => {
            L.circleMarker([point.lat, point.lon], { radius: 3, color: '#124c52', weight: 1, fillOpacity: 0.5 })
                .bindPopup(`${point.reported}`)
                .addTo(map);
        });
    }

    L.circleMarker([latest.lat, latest.lon], { radius: 7, color: '#124c52', weight: 2, fillColor: '#124c52', fillOpacity: 0.9 })
        .bindPopup(element.dataset.label || '')
        .addTo(map)
        .openPopup();

    // The container starts hidden inside a card on some layouts; Leaflet needs a nudge once it is laid out.
    requestAnimationFrame(() => map.invalidateSize());
}

// Several ships of one operation on one map: a marker each, the view framed around them.
function bootFleet(element) {
    const vessels = JSON.parse(element.dataset.fleet || '[]');
    if (vessels.length === 0) {
        return;
    }

    const map = L.map(element, { scrollWheelZoom: false, attributionControl: true });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; OpenStreetMap',
    }).addTo(map);

    const points = vessels.map((vessel) => {
        L.circleMarker([vessel.lat, vessel.lon], { radius: 7, color: '#124c52', weight: 2, fillColor: '#124c52', fillOpacity: 0.9 })
            .bindTooltip(vessel.name, { permanent: vessels.length <= 3, direction: 'top', offset: [0, -8] })
            .addTo(map);

        return [vessel.lat, vessel.lon];
    });

    if (points.length === 1) {
        map.setView(points[0], 8);
    } else {
        map.fitBounds(L.latLngBounds(points).pad(0.3));
    }

    requestAnimationFrame(() => map.invalidateSize());
}

document.querySelectorAll('[data-vessel-map]').forEach(boot);
