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
        L.polyline(track.map((p) => [p.lat, p.lon]), { color: '#2557e3', weight: 2, opacity: 0.6, dashArray: '4 4' }).addTo(map);
        track.slice(0, -1).forEach((point) => {
            L.circleMarker([point.lat, point.lon], { radius: 3, color: '#2557e3', weight: 1, fillOpacity: 0.5 })
                .bindPopup(`${point.reported}`)
                .addTo(map);
        });
    }

    L.circleMarker([latest.lat, latest.lon], { radius: 7, color: '#2557e3', weight: 2, fillColor: '#2557e3', fillOpacity: 0.9 })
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

    // Ships berthed side by side get their name labels pointing different ways, so none hides another.
    const directions = ['top', 'right', 'bottom', 'left'];
    const offsets = { top: [0, -10], right: [10, 0], bottom: [0, 10], left: [-10, 0] };
    const placed = [];

    const points = vessels.map((vessel) => {
        // Ships working now in blue, ships still on their way in violet.
        const fill = vessel.kind === 'coming' ? '#7c3aed' : '#2557e3';
        const near = placed.filter((p) => Math.abs(p[0] - vessel.lat) < 1.2 && Math.abs(p[1] - vessel.lon) < 1.2).length;
        placed.push([vessel.lat, vessel.lon]);
        const direction = directions[near % directions.length];

        const marker = L.circleMarker([vessel.lat, vessel.lon], { radius: 8, color: '#ffffff', weight: 3, fillColor: fill, fillOpacity: 1 })
            .bindTooltip(`<strong>${vessel.name}</strong>`, { permanent: vessels.length <= 10, direction, offset: offsets[direction], className: 'cf-ship-label' })
            .addTo(map);
        // The full story — reference, status, age of the sighting — on hover.
        if (vessel.reference) {
            marker.bindPopup(`<strong>${vessel.name}</strong><br>${vessel.reference} · ${vessel.status}${vessel.age ? `<br><span style="opacity:.7">${vessel.age}</span>` : ''}`, { closeButton: false, offset: [0, -6] });
            marker.on('mouseover', () => marker.openPopup());
            marker.on('mouseout', () => marker.closePopup());
        }
        // On the live board a ship opens her operation.
        if (vessel.url) {
            marker.on('click', () => window.location.assign(vessel.url));
        }

        return [vessel.lat, vessel.lon];
    });

    if (points.length === 1) {
        map.setView(points[0], 8);
    } else {
        // Ships berthed side by side must not zoom the map down to street level.
        map.fitBounds(L.latLngBounds(points).pad(0.3), { maxZoom: 9 });
    }

    requestAnimationFrame(() => map.invalidateSize());
}

document.querySelectorAll('[data-vessel-map]').forEach(boot);
