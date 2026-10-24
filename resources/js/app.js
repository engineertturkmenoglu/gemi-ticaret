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

// A board that keeps itself current while it is open, visible and nobody is typing on it.
const refresh = document.querySelector('[data-auto-refresh]');
if (refresh) {
    setInterval(() => {
        const typing = document.activeElement instanceof HTMLInputElement || document.activeElement instanceof HTMLTextAreaElement;
        if (document.visibilityState === 'visible' && !typing) {
            window.location.reload();
        }
    }, Number(refresh.dataset.autoRefresh || 120) * 1000);
}

// Motion for the welcome and sign-in pages, only there.
if (document.querySelector('[data-public-motion]')) {
    import('./public-motion.js');
}

// Vessel position map, only on the pages that render one.
if (document.querySelector('[data-vessel-map]')) {
    import('./vessel-map.js');
}
