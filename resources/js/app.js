import Alpine from 'alpinejs';
import { offlineCapture } from './offline-capture';
import { enhanceDates } from './datepicker';
import { liveSearch } from './live-search';
import { enhanceSelects } from './select';

window.Alpine = Alpine;

Alpine.data('offlineCapture', offlineCapture);

Alpine.start();

// Every select becomes a Select2 control and every date field a calendar, once Alpine has rendered.
enhanceSelects();
enhanceDates();
liveSearch();

// Vessel position map, only on the pages that render one.
if (document.querySelector('[data-vessel-map]')) {
    import('./vessel-map.js');
}
