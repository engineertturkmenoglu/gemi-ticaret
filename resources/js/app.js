import Alpine from 'alpinejs';
import { offlineCapture } from './offline-capture';

window.Alpine = Alpine;

Alpine.data('offlineCapture', offlineCapture);

Alpine.start();

// Vessel position map, only on the pages that render one.
if (document.querySelector('[data-vessel-map]')) {
    import('./vessel-map.js');
}
