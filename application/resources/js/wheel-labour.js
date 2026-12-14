for (const form of document.querySelectorAll('[data-wheel-booking]')) {
    const { variants, quotes, labels } = JSON.parse(form.dataset.state);
    const variant = form.elements.namedItem('service_variant');
    const diameter = form.elements.namedItem('diameter');
    const count = form.elements.namedItem('wheel_count');
    const photo = form.elements.namedItem('damage_photo');
    const switches = [...form.querySelectorAll('[data-wheel-variant]')];
    const whole = new Intl.NumberFormat(document.documentElement.lang, { maximumFractionDigits: 0 });
    const fractional = new Intl.NumberFormat(document.documentElement.lang, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const quoteTotal = form.querySelector('[data-wheel-total]');
    const quoteAmount = form.querySelector('[data-wheel-amount]');

    function updateQuote() {
        const repair = variant.value === 'puncture_repair';
        const minor = quotes[variant.value]?.[diameter.value]?.[count.value] ?? null;

        quoteTotal.hidden = minor === null;
        const needsSelection = !repair && (!diameter.value || !count.value);
        quoteAmount.textContent = minor === null
            ? (needsSelection ? labels.fill : labels.manual)
            : `${(minor % 100 ? fractional : whole).format(minor / 100)} kr`;
    }

    function selectVariant(key) {
        const next = variants[key];
        if (!next || variant.value === key) return;
        const mounting = key === 'mounting_balancing';
        const repair = key === 'puncture_repair';
        const oldDiameter = Number(diameter.value);
        variant.value = key;
        form.action = next.post;
        form.querySelector('[data-wheel-title]').textContent = next.title;
        form.querySelector('[data-wheel-description]').textContent = next.description;
        const note = form.querySelector('[data-wheel-note]');
        note.textContent = next.note;
        note.hidden = !next.note;
        form.querySelector('[data-wheel-catalog]').hidden = !mounting;
        form.querySelector('[data-wheel-count-field]').hidden = repair;
        form.querySelector('[data-wheel-balancing-fee]').hidden = key !== 'balancing_only';
        count.disabled = repair;
        count.required = !repair;
        if (repair) count.value = '';
        form.querySelector('[data-wheel-photo-field]').hidden = !repair;
        photo.disabled = !repair;
        photo.value = '';
        diameter.replaceChildren(new Option(labels.chooseSize, ''), ...next.diameters.map((size) => new Option(`${size}″`, size)));
        diameter.value = next.diameters.includes(oldDiameter) ? String(oldDiameter) : '';
        for (const link of switches) {
            if (link.dataset.wheelVariant === key) link.setAttribute('aria-current', 'true');
            else link.removeAttribute('aria-current');
        }
        window.history.replaceState(null, '', next.url);
        updateQuote();
    }

    for (const link of switches) {
        link.addEventListener('click', (event) => {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            selectVariant(link.dataset.wheelVariant);
        });
    }
    diameter.addEventListener('change', updateQuote);
    count.addEventListener('change', updateQuote);
    updateQuote();
}
