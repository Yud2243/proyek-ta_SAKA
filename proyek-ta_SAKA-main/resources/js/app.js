import './bootstrap';
import './article-editor';

for (const image of document.querySelectorAll('[data-dashboard-cover]')) {
    if (image.complete && !image.naturalWidth) image.remove();
    else image.addEventListener('error', () => image.remove(), { once: true });
}

const mobileMenu = document.querySelector('[data-mobile-menu]');
if (mobileMenu) {
    document.addEventListener('click', (event) => {
        if (!mobileMenu.contains(event.target)) mobileMenu.open = false;
    });

    mobileMenu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mobileMenu.open) {
            mobileMenu.open = false;
            mobileMenu.querySelector('summary').focus();
        }
    });
}

const passwordToggle = document.querySelector('[data-password-toggle]');
if (passwordToggle) {
    const input = document.getElementById(passwordToggle.getAttribute('aria-controls'));
    passwordToggle.hidden = false;
    passwordToggle.addEventListener('click', () => {
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        passwordToggle.textContent = visible ? 'Sembunyikan' : 'Tampilkan';
    });
}

const directory = document.querySelector('[data-site-directory]');
if (directory) {
    const track = directory.querySelector('[data-site-track]');
    const entries = [...directory.querySelectorAll('[data-site-entry]')];
    const controls = directory.querySelector('[data-site-controls]');
    const previous = controls?.querySelector('[data-site-previous]');
    const next = controls?.querySelector('[data-site-next]');

    function updateControls() {
        if (!controls) return;

        const maxScroll = track.scrollWidth - track.clientWidth;
        controls.hidden = maxScroll <= 1;
        previous.setAttribute('aria-disabled', String(track.scrollLeft <= 1));
        next.setAttribute('aria-disabled', String(track.scrollLeft >= maxScroll - 1));
    }

    if (controls) {
        for (const [button, direction] of [[previous, -1], [next, 1]]) {
            button.addEventListener('click', () => {
                if (button.getAttribute('aria-disabled') === 'true') return;

                const card = entries.find((entry) => !entry.hidden);
                const gap = parseFloat(getComputedStyle(track).columnGap);
                track.scrollBy({ left: direction * (card.getBoundingClientRect().width + gap) });
            });
        }
        track.addEventListener('scroll', updateControls, { passive: true });
        new ResizeObserver(updateControls).observe(track);
        updateControls();
    }

    const search = directory.querySelector('[data-site-search]');
    if (search) {
        const noResults = directory.querySelector('[data-site-no-results]');
        search.hidden = false;
        search.querySelector('input').addEventListener('input', (event) => {
            const query = event.target.value.trim().toLocaleLowerCase('id');
            for (const entry of entries) {
                entry.hidden = !entry.textContent.toLocaleLowerCase('id').includes(query);
            }
            noResults.hidden = entries.some((entry) => !entry.hidden);
            track.scrollTo({ left: 0, behavior: 'instant' });
            updateControls();
        });
    }
}
