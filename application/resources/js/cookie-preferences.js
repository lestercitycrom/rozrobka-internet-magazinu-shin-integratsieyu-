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
    const summaryTitle = heading.textContent;
    const summary = banner.querySelector('[data-cookie-summary]');
    const customize = banner.querySelector('[data-cookie-customize]');
    const details = banner.querySelector('#cookie-preference-form');
    const mapOption = banner.querySelector('[data-cookie-map]');
    const quickActions = banner.querySelector('[data-cookie-quick-actions]');
    const detailActions = banner.querySelector('[data-cookie-detail-actions]');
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

    function notifyChange() {
        document.dispatchEvent(new CustomEvent('easytire:cookie-preferences-change', {
            detail: { open: !banner.hidden, choice },
        }));
    }

    function setView(showDetails) {
        heading.textContent = showDetails ? heading.dataset.settingsTitle : summaryTitle;
        summary.hidden = quickActions.hidden = showDetails;
        details.hidden = detailActions.hidden = !showDetails;
        customize.setAttribute('aria-expanded', String(showDetails));
    }

    function restoreFocus() {
        if (opener && !opener.closest('[hidden]')) {
            opener.focus();
        } else if (opener?.closest('[data-map-card]')) {
            opener.closest('[data-map-card]').focus();
        } else {
            document.querySelector('#innhold')?.focus({ preventScroll: true });
        }

        opener = null;
    }

    function closeBanner() {
        setOpen(false);
        setView(false);
        restoreFocus();
        notifyChange();
    }

    function showDetails(button = null) {
        opener = button;
        mapOption.checked = choice === 'allow';
        setOpen(true);
        setView(true);
        heading.focus();
        notifyChange();
    }

    function backFromDetails() {
        if (choice !== null) {
            closeBanner();
            return;
        }

        setView(false);
        if (opener) restoreFocus();
        else customize.focus();
        notifyChange();
    }

    for (const button of settingsButtons) {
        button.hidden = false;
        button.addEventListener('click', () => showDetails(button));
    }

    customize.addEventListener('click', () => showDetails());
    banner.querySelector('[data-cookie-back]').addEventListener('click', backFromDetails);
    banner.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || details.hidden || event.defaultPrevented) return;
        event.preventDefault();
        event.stopPropagation();
        backFromDetails();
    });

    function saveChoice(requested) {
        try {
            localStorage.setItem(preferenceKey, JSON.stringify({ choice: requested, expiresAt: Date.now() + lifetime }));
        } catch {
            unsavedChoice = true;
            choice = null;
            renderChoice();
            try { localStorage.removeItem(preferenceKey); } catch { /* Storage is not available. */ }
            error.textContent = error.dataset.message;
            notifyChange();
            return;
        }

        unsavedChoice = false;
        choice = requested;
        error.textContent = '';
        renderChoice();
        closeBanner();
    }

    for (const button of banner.querySelectorAll('[data-cookie-choice]')) {
        button.addEventListener('click', () => saveChoice(button.dataset.cookieChoice));
    }
    details.addEventListener('submit', (event) => {
        event.preventDefault();
        saveChoice(mapOption.checked ? 'allow' : 'deny');
    });

    function syncFromStorage() {
        if (unsavedChoice) return;
        const saved = readPreference();
        if (saved === choice) return;

        choice = saved;
        renderChoice();
        if (details.hidden) {
            const moveFocus = choice !== null && banner.contains(document.activeElement);
            setOpen(choice === null);
            if (moveFocus) restoreFocus();
        }
        notifyChange();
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
    banner.dataset.cookieReady = 'true';
    notifyChange();
}
