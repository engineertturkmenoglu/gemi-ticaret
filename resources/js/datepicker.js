import flatpickr from 'flatpickr';
import { Turkish } from 'flatpickr/dist/l10n/tr.js';

// Every date and date-time field gets the same calendar. The field still submits exactly what the
// browser's own control did — Y-m-d, or Y-m-dTH:i in the port's or user's local time — so no server
// code changes; only what a person sees and clicks does.
const formats = {
    date: { value: 'Y-m-d', tr: 'd.m.Y', en: 'd M Y', time: false },
    'datetime-local': { value: 'Y-m-d\\TH:i', tr: 'd.m.Y H:i', en: 'd M Y, H:i', time: true },
};

function enhance(el) {
    const kind = formats[el.type];
    if (!kind || el.dataset.datepickerReady || el.closest('[data-no-select2], [data-no-datepicker]')) {
        return;
    }
    el.dataset.datepickerReady = '1';

    const turkish = (document.documentElement.lang || 'en').startsWith('tr');

    flatpickr(el, {
        locale: turkish ? Turkish : 'default',
        dateFormat: kind.value,
        altInput: true,
        altFormat: turkish ? kind.tr : kind.en,
        altInputClass: `${el.className} cf-date-input`,
        allowInput: true,
        enableTime: kind.time,
        time_24hr: true,
        minuteIncrement: 1,
        disableMobile: true,
        minDate: el.min || null,
        maxDate: el.max || null,
        defaultDate: el.value || null,
        monthSelectorType: 'static',
        prevArrow: '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M11.78 5.22a.75.75 0 0 1 0 1.06L8.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06l-4.25-4.25a.75.75 0 0 1 0-1.06l4.25-4.25a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd"/></svg>',
        nextArrow: '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06l-4.25 4.25a.75.75 0 0 1-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>',
        onReady: (_, __, instance) => {
            // The visible field answers to the label and error text of the original one.
            const alt = instance.altInput;
            if (alt) {
                alt.id = `${el.id}-display`;
                const label = el.id ? document.querySelector(`label[for="${CSS.escape(el.id)}"]`) : null;
                label?.setAttribute('for', alt.id);
                ['aria-describedby', 'aria-invalid', 'placeholder'].forEach((name) => {
                    if (el.hasAttribute(name)) alt.setAttribute(name, el.getAttribute(name));
                });
                alt.disabled = el.disabled;
            }
        },
    });
}

export function enhanceDates(root = document) {
    root.querySelectorAll('input[type="date"], input[type="datetime-local"]').forEach(enhance);
}
