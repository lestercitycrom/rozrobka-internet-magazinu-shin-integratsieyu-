const preferenceKey = 'easytire-cookie-preferences-v1';
const lifetime = 180 * 24 * 60 * 60 * 1000;
const banner = document.querySelector('#cookie-preferences');

function readPreference() {
    try {
        const raw = localStorage.getItem(preferenceKey);
        if (raw === null) return null;

        const value = JSON.parse(raw);
        if (['allow', 'deny'].includes(value?.choice) && Number.isFinite(value.expiresAt) && value.expiresAt > Date.now()) {
            return value.choice;
        }

        localStorage.removeItem(preferenceKey);
    } catch {
        // An unavailable or unreadable preference never unlocks external content.
    }

    return null;
}

if (banner) {
    const heading = banner.querySelector('h2');
    const error = banner.querySelector('[data-cookie-error]');
    const settingsButtons = [...document.querySelectorAll('[data-cookie-settings]')];
    const statuses = banner.querySelectorAll('[data-cookie-status]');
    const maps = [...document.querySelectorAll('[data-map-consent]')].map((template) => ({
        template,
        fallback: template.parentElement.querySelector('[data-map-fallback]'),
        active: [],
    }));

    let choice = readPreference();
    let opener = null;
    let unsavedChoice = false;

    function renderChoice() {
        for (const map of maps) {
            if (choice === 'allow') {
                if (map.active.length === 0) {
                    const contents = map.template.content.cloneNode(true);
                    map.active = [...contents.children];
                    map.template.after(contents);
                }
                map.fallback.hidden = true;
            } else {
                map.active.forEach((node) => node.remove());
                map.active = [];
                map.fallback.hidden = false;
            }
        }

        for (const status of statuses) {
            status.hidden = status.dataset.cookieStatus !== choice;
        }
    }

    function setOpen(open) {
        banner.hidden = !open;
        for (const button of settingsButtons) button.setAttribute('aria-expanded', String(open));
    }

    function finishChoice() {
        setOpen(false);

        if (opener && !opener.closest('[hidden]')) {
            opener.focus();
        } else if (opener?.closest('[data-map-card]')) {
            opener.closest('[data-map-card]').focus();
        } else {
            document.querySelector('#innhold')?.focus({ preventScroll: true });
        }

        opener = null;
    }

    for (const button of settingsButtons) {
        button.hidden = false;
        button.addEventListener('click', () => {
            opener = button;
            setOpen(true);
            heading.focus();
        });
    }

    for (const button of banner.querySelectorAll('[data-cookie-choice]')) {
        button.addEventListener('click', () => {
            const requested = button.dataset.cookieChoice;
            try {
                localStorage.setItem(preferenceKey, JSON.stringify({ choice: requested, expiresAt: Date.now() + lifetime }));
            } catch {
                unsavedChoice = true;
                choice = null;
                renderChoice();
                try { localStorage.removeItem(preferenceKey); } catch { /* Storage is not available. */ }
                error.textContent = error.dataset.message;
                return;
            }

            unsavedChoice = false;
            choice = requested;
            error.textContent = '';
            renderChoice();
            finishChoice();
        });
    }

    function syncFromStorage() {
        if (unsavedChoice) return;
        const saved = readPreference();
        if (saved === choice) return;

        choice = saved;
        renderChoice();
        if (!opener) setOpen(choice === null);
    }

    window.addEventListener('storage', (event) => {
        if (event.key === preferenceKey || event.key === null) syncFromStorage();
    });
    window.addEventListener('pageshow', syncFromStorage);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') syncFromStorage();
    });

    renderChoice();
    setOpen(choice === null);
}
