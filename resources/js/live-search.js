// Search and filter forms answer as you type: no Enter, no Filter button. The same GET request the form
// would have sent is fetched in the background and only the page's content is swapped, so the box keeps
// its cursor and the address bar keeps a link that reproduces the result.
import { enhanceDates } from './datepicker';
import { enhanceSelects } from './select';

const TYPING_DELAY = 350;
let controller = null;
let timer = null;

function isLiveForm(form) {
    return form instanceof HTMLFormElement
        && (form.getAttribute('method') || 'get').toLowerCase() === 'get'
        && form.dataset.noLive === undefined
        && form.closest('[data-no-select2]') === null;
}

function urlFor(form) {
    const url = new URL(form.action || window.location.href, window.location.origin);
    const params = new URLSearchParams();
    for (const [key, value] of new FormData(form)) {
        // An empty filter is no filter; leaving it out keeps the address readable.
        if (typeof value === 'string' && value.trim() !== '') {
            params.append(key, value);
        }
    }
    url.search = params.toString();

    return url;
}

async function run(form) {
    const url = urlFor(form);
    controller?.abort();
    controller = new AbortController();

    const focused = document.activeElement;
    const focusName = focused instanceof HTMLInputElement && focused.form === form ? focused.name : null;
    const inHeader = form.closest('header') !== null;

    document.documentElement.classList.add('cf-loading');
    try {
        const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, signal: controller.signal });
        if (!response.ok || response.redirected && new URL(response.url).pathname !== url.pathname) {
            window.location.assign(url);
            return;
        }
        const next = new DOMParser().parseFromString(await response.text(), 'text/html');
        const incoming = next.querySelector('main#content');
        const current = document.querySelector('main#content');
        if (!incoming || !current) {
            window.location.assign(url);
            return;
        }

        // Whatever was typed while the request was in flight is kept, not replaced by the older value.
        const typed = focusName !== null && focused instanceof HTMLInputElement ? focused.value : null;
        const caret = focused instanceof HTMLInputElement ? focused.selectionStart : null;

        document.querySelectorAll('.select2-container--open').forEach((open) => open.remove());
        current.innerHTML = incoming.innerHTML;
        document.title = next.title;
        // The title beside the search box and the section marked in the menu follow the new screen.
        for (const selector of ['[data-page-title]', '[data-main-nav]']) {
            const fresh = next.querySelector(selector);
            const here = document.querySelector(selector);
            if (fresh && here) here.innerHTML = fresh.innerHTML;
        }
        // A new screen (the header box opening search) is a step back can return from; a refined filter is not.
        if (url.pathname === window.location.pathname) {
            window.history.replaceState({ live: true }, '', url);
        } else {
            window.history.pushState({ live: true }, '', url);
        }

        enhanceSelects(current);
        enhanceDates(current);

        if (focusName !== null && !inHeader) {
            const field = current.querySelector(`form [name="${CSS.escape(focusName)}"]`);
            if (field instanceof HTMLInputElement) {
                if (typed !== null) field.value = typed;
                field.focus();
                if (caret !== null) field.setSelectionRange(caret, caret);
            }
        }
    } catch (error) {
        if (error.name !== 'AbortError') {
            window.location.assign(url);
        }
    } finally {
        document.documentElement.classList.remove('cf-loading');
    }
}

function schedule(form, delay) {
    clearTimeout(timer);
    timer = setTimeout(() => run(form), delay);
}

export function liveSearch() {
    // Back and forward through swapped screens load the address they show.
    window.addEventListener('popstate', () => window.location.reload());

    // Typing in a search or text field of a GET form.
    document.addEventListener('input', (event) => {
        const field = event.target;
        if (!(field instanceof HTMLInputElement) || !['search', 'text'].includes(field.type) || !isLiveForm(field.form)) {
            return;
        }
        // A single character finds too much to be useful; an emptied box shows everything again.
        const length = field.value.trim().length;
        if (length === 1) {
            return;
        }
        // The header box searches the whole company: it opens the search screen in place.
        if (field.id === 'global-search' && window.location.pathname !== new URL(field.form.action).pathname && length === 0) {
            return;
        }
        schedule(field.form, TYPING_DELAY);
    });

    // A changed filter (select, checkbox, date) applies at once.
    document.addEventListener('change', (event) => {
        const field = event.target;
        if (!(field instanceof HTMLSelectElement || field instanceof HTMLInputElement) || !isLiveForm(field.form)) {
            return;
        }
        if (field instanceof HTMLInputElement && ['search', 'text'].includes(field.type)) {
            return;
        }
        if (field.dataset.autosubmit !== undefined) {
            return;
        }
        schedule(field.form, 0);
    });

    // Enter still works, without a full page load.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (isLiveForm(form) && form.closest('main#content, header') !== null) {
            event.preventDefault();
            schedule(form, 0);
        }
    });
}
