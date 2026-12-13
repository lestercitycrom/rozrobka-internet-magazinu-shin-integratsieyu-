const dialog = document.querySelector('#et-launch-dialog');
if (dialog && typeof dialog.showModal === 'function') {
    const trigger = document.querySelector('[data-launch-trigger]');
    const cookies = document.querySelector('#cookie-preferences');
    const key = 'easytire-launch-dismissed-v1';
    let dismissed = false;

    const previouslyClosed = () => {
        try { return localStorage.getItem(key) === '1'; }
        catch { return false; }
    };

    function dismiss() {
        dismissed = true;
        try { localStorage.setItem(key, '1'); }
        catch { /* Keep the current visit usable even with browser storage blocked. */ }
        dialog.close();
        trigger.hidden = false;
        trigger.focus({ preventScroll: true });
    }

    function render() {
        const waiting = cookies && (cookies.dataset.cookieReady !== 'true' || !cookies.hidden);
        if (waiting) {
            trigger.hidden = true;
            if (dialog.open) dialog.close();
            return;
        }
        if (dismissed || previouslyClosed()) {
            trigger.hidden = false;
            return;
        }
        if (!dialog.open && !document.querySelector('dialog[open]')) dialog.showModal();
    }

    trigger.addEventListener('click', () => dialog.showModal());
    dialog.querySelector('[data-launch-close]').addEventListener('click', dismiss);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        dismiss();
    });
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const rect = dialog.getBoundingClientRect();
        if (event.clientX < rect.left || event.clientX > rect.right ||
            event.clientY < rect.top || event.clientY > rect.bottom) dismiss();
    });

    document.addEventListener('easytire:cookie-preferences-change', render);
    window.addEventListener('pageshow', render);
    window.addEventListener('storage', event => {
        if (event.key === key && previouslyClosed()) {
            if (dialog.open) dialog.close();
            render();
        }
    });
    render();
}
