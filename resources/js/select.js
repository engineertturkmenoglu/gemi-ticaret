import $ from 'jquery';
import select2 from 'select2';

select2(window, $);

const searchThreshold = 8;

// Select2 reports a change through jQuery only, which Alpine, inline listeners and plain
// addEventListener never hear. Re-dispatch it as a native event; a native event reaches jQuery's
// handler too, but then carries an originalEvent, so it is not bounced back again.
function bridge(el) {
    $(el).on('change.cargoflow', (event) => {
        if (!event.originalEvent) {
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
}

function enhance(el) {
    if (el.dataset.select2Ready || el.dataset.noSelect2 !== undefined || el.closest('[data-no-select2]')) {
        return;
    }
    el.dataset.select2Ready = '1';

    const placeholderOption = el.querySelector('option[value=""]');
    const lang = document.documentElement.lang || 'en';

    $(el).select2({
        width: '100%',
        dir: document.documentElement.dir || 'ltr',
        // A short list opens straight away; a long one (ports, counterparties, plates) can be searched.
        minimumResultsForSearch: el.options.length > searchThreshold ? 0 : Infinity,
        placeholder: placeholderOption ? placeholderOption.textContent.trim() : undefined,
        allowClear: Boolean(placeholderOption) && !el.required && !el.multiple,
        dropdownAutoWidth: false,
        language: {
            noResults: () => (lang.startsWith('tr') ? 'Sonuç bulunamadı' : 'No results found'),
            searching: () => (lang.startsWith('tr') ? 'Aranıyor…' : 'Searching…'),
        },
    });

    const container = el.nextElementSibling;
    if (container && el.getAttribute('aria-invalid') === 'true') {
        container.classList.add('is-invalid');
    }

    bridge(el);
}

export function enhanceSelects(root = document) {
    root.querySelectorAll('select').forEach(enhance);
}

// The search box inside an open dropdown takes the cursor, as a native select would.
$(document).on('select2:open', () => {
    document.querySelector('.select2-container--open .select2-search__field')?.focus();
});

// "Change → submit" without inline script: <select data-autosubmit> submits its form.
document.addEventListener('change', (event) => {
    if (event.target instanceof HTMLSelectElement && event.target.dataset.autosubmit !== undefined) {
        event.target.form?.requestSubmit();
    }
});
