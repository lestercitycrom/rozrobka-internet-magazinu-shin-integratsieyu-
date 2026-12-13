// Native pickers keep keyboard/touch behaviour. Only long selections need a
// wrapping text layer: a closed native select can display only a single line.
const selector = ':is(.et-other, .et-booking-flow, .et-generic-request, [data-wheel-booking], .bps [data-booking]) select.et-select';
const selects = [...document.querySelectorAll(selector)];
if (selects.length && window.ResizeObserver) {
    const labels = new Map();
    const canvas = document.createElement('canvas').getContext('2d');
    function refresh(el) {
        if (!canvas || !el.clientWidth) return;
        const style = getComputedStyle(el);
        canvas.font = style.fontWeight + ' ' + style.fontSize + ' ' + style.fontFamily;
        const value = el.selectedOptions[0]?.label || '';
        const available = el.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        const long = canvas.measureText(value).width > available - 2;
        let label = labels.get(el);
        if (long && !label) {
            const focused = document.activeElement === el;
            const box = document.createElement('span');
            box.className = 'et-long-choice';
            label = document.createElement('span');
            label.setAttribute('aria-hidden', 'true');
            el.before(box);
            box.append(el, label);
            labels.set(el, label);
            if (focused) el.focus({preventScroll: true});
        }
        if (label) {
            label.hidden = !long;
            label.textContent = long ? value : '';
            el.classList.toggle('et-select--wrap', long);
        }
    }
    const resize = new ResizeObserver(entries => entries.forEach(entry => refresh(entry.target)));
    const options = new MutationObserver(entries => {
        for (const el of new Set(entries.map(entry => entry.target.closest('select')))) {
            if (el) refresh(el);
        }
    });
    for (const el of selects) {
        resize.observe(el);
        options.observe(el, { childList: true, subtree: true });
    }
    // Changes can also reset a dependent field (engine, package or storage).
    const refreshAll = () => selects.forEach(refresh);
    document.addEventListener('change', refreshAll);
    document.addEventListener('reset', () => requestAnimationFrame(refreshAll));
    document.addEventListener('click', event => {
        if (event.target.closest('[data-add-hotel], [data-book]')) refreshAll();
    });
    document.fonts.ready.then(refreshAll);
}
