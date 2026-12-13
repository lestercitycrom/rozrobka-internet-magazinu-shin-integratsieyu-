const dialog = document.querySelector('#et-launch-dialog');
if (dialog && typeof dialog.showModal === 'function') {
    const trigger = document.querySelector('[data-launch-trigger]');
    const cookies = document.querySelector('#cookie-preferences');
    const key = 'easytire-launch-dismissed-v1';
    let dismissed = false;

    // Keep booking and telephone controls clickable even when they land in the
    // badge's corner. Measure from its resting position, not its last offset.
    let lift = 0;
    let frame = 0;
    let settled = 0;
    const visible = new Set();
    function positionBadge() {
        frame = 0;
        if (trigger.hidden || dialog.open) return;
        const badge = trigger.getBoundingClientRect();
        const bottom = document.documentElement.clientHeight - parseFloat(getComputedStyle(trigger).bottom);
        const controls = [...visible].map(el => el.getBoundingClientRect())
            .filter(rect => rect.width && rect.height && rect.right > badge.left - 6 &&
                rect.left < badge.right + 6 && rect.top < bottom + 6 && rect.height < innerHeight / 3)
            .sort((a, b) => b.bottom - a.bottom);
        let next = bottom;
        for (const rect of controls) {
            if (rect.bottom + 6 < next - badge.height) break;
            if (rect.top < next + 6) next = rect.top - 8;
        }
        const offset = next > innerHeight / 2 ? Math.ceil(bottom - next) : 0;
        if (lift !== offset) {
            lift = offset;
            trigger.style.translate = '0 -' + lift + 'px';
        }
    }
    const schedulePosition = () => {
        if (!frame && !trigger.hidden) frame = requestAnimationFrame(positionBadge);
    };
    // Sticky-header transitions and the closing dialog can finish after the last
    // scroll event. Recheck once after layout settles, including in older WebKit.
    const afterLayout = () => {
        schedulePosition();
        clearTimeout(settled);
        settled = setTimeout(schedulePosition, 220);
    };
    const controls = new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (entry.isIntersecting) visible.add(entry.target);
            else visible.delete(entry.target);
        }
        schedulePosition();
    }, { rootMargin: '128px 0px' });
    const action = 'a,button,summary,input,select,textarea,[role="button"]';
    const main = document.querySelector('#innhold');
    document.querySelectorAll('#innhold :is(' + action + '), .et-footer :is(a,button)').forEach(el => controls.observe(el));
    new MutationObserver(records => {
        for (const record of records) {
            for (const node of record.removedNodes) {
                if (!(node instanceof Element)) continue;
                for (const el of [node, ...node.querySelectorAll(action)]) {
                    controls.unobserve(el);
                    visible.delete(el);
                }
            }
            for (const node of record.addedNodes) {
                if (!(node instanceof Element)) continue;
                if (node.matches(action)) controls.observe(node);
                node.querySelectorAll(action).forEach(el => controls.observe(el));
            }
        }
        schedulePosition();
    }).observe(main, { childList: true, subtree: true });
    window.addEventListener('scroll', afterLayout, { passive: true });
    window.addEventListener('resize', afterLayout);
    new ResizeObserver(afterLayout).observe(trigger);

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
        afterLayout();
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
            schedulePosition();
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
