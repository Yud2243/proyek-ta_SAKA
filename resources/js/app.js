import './bootstrap';

const themeToggle = document.querySelector('[data-theme-toggle]');
if (themeToggle) {
    const savedTheme = localStorage.getItem('saka-theme');
    const setTheme = (dark) => {
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        themeToggle.setAttribute('aria-pressed', String(dark));
    };

    setTheme(savedTheme ? savedTheme === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches);
    themeToggle.hidden = false;
    themeToggle.addEventListener('click', () => {
        const dark = themeToggle.getAttribute('aria-pressed') !== 'true';
        setTheme(dark);
        localStorage.setItem('saka-theme', dark ? 'dark' : 'light');
    });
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
const search = directory?.querySelector('[data-site-search]');
if (search) {
    const entries = [...directory.querySelectorAll('[data-site-entry]')];
    const noResults = directory.querySelector('[data-site-no-results]');
    search.hidden = false;
    search.querySelector('input').addEventListener('input', (event) => {
        const query = event.target.value.trim().toLocaleLowerCase('id');
        for (const entry of entries) {
            entry.hidden = !entry.textContent.toLocaleLowerCase('id').includes(query);
        }
        noResults.hidden = entries.some((entry) => !entry.hidden);
    });
}
