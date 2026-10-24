// Motion for the public pages (welcome, sign-in). Everything here is decoration over a page that is already
// complete without it: reveals only hide what this script will show again, counters end on the number already
// printed, and a reader who asked for reduced motion gets none of it.
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// The navigation gains a solid ground once the page scrolls under it (style, not motion: always on).
const nav = document.querySelector('[data-public-nav]');
if (nav) {
    const onScroll = () => nav.classList.toggle('is-scrolled', window.scrollY > 24);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
}

// Lists that show one line at a time: without motion only the first line, never cycling.
document.querySelectorAll('[data-rotate]').forEach((list) => {
    const items = [...list.children];
    if (items.length < 2) return;
    list.classList.add('is-rotating');
    let current = 0;
    items[0].classList.add('is-current');
    if (reduced) return;
    setInterval(() => {
        items[current].classList.remove('is-current');
        current = (current + 1) % items.length;
        items[current].classList.add('is-current');
    }, Number(list.dataset.rotate || 4200));
});

if (!reduced) {
    document.documentElement.classList.add('cf-motion');

    // Reveal on scroll, once; children of a [data-reveal-group] arrive one after another.
    document.querySelectorAll('[data-reveal-group]').forEach((group) => {
        group.querySelectorAll(':scope > [data-reveal]').forEach((child, index) => {
            child.style.setProperty('--cf-delay', `${index * 90}ms`);
        });
    });

    const counters = new WeakSet();
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-visible');
            entry.target.querySelectorAll('[data-count-to]').forEach((el) => countUp(el, counters));
            if (entry.target.matches('[data-count-to]')) countUp(entry.target, counters);
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.15, rootMargin: '0px 0px -8% 0px' });

    document.querySelectorAll('[data-reveal], [data-chain], [data-hash], [data-count-group]').forEach((el) => observer.observe(el));

    // The headline's word changes: tonne, hour, dollar, invoice.
    document.querySelectorAll('[data-rotate-words]').forEach((holder) => {
        const words = JSON.parse(holder.dataset.rotateWords || '[]');
        if (words.length < 2) return;
        let index = 0;
        setInterval(() => {
            index = (index + 1) % words.length;
            const span = document.createElement('span');
            span.className = 'cf-word';
            span.textContent = words[index];
            holder.replaceChildren(span);
        }, 2600);
    });

    // The hero's glow drifts a little slower than the page.
    const layers = [...document.querySelectorAll('[data-parallax]')];
    if (layers.length > 0) {
        let ticking = false;
        window.addEventListener('scroll', () => {
            if (ticking) return;
            ticking = true;
            requestAnimationFrame(() => {
                layers.forEach((layer) => {
                    layer.style.transform = `translate3d(0, ${window.scrollY * Number(layer.dataset.parallax)}px, 0)`;
                });
                ticking = false;
            });
        }, { passive: true });
    }
}

// Counts a figure up from zero to the number already printed, in the page's own number format.
function countUp(el, done) {
    if (done.has(el)) return;
    done.add(el);
    const target = Number(el.dataset.countTo);
    if (!Number.isFinite(target)) return;
    const format = new Intl.NumberFormat(document.documentElement.lang || 'en');
    const started = performance.now();
    const duration = 1400;
    const step = (now) => {
        const progress = Math.min(1, (now - started) / duration);
        const eased = 1 - Math.pow(1 - progress, 3);
        el.textContent = format.format(Math.round(target * eased));
        if (progress < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}
