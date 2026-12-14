// Progressive enhancement: without JS the form explicitly requests a manual quote.
export function initOilVehicle(form) {
    const root = form.querySelector('[data-oil-catalog]');
    const make = root?.querySelector('[data-oil-make]');
    if (!make) return;

    const { oil_model: model, oil_vehicle: vehicle, oil_version: version } = form.elements;
    const status = root.querySelector('[data-oil-status]');
    const labels = root.dataset;
    const formatter = new Intl.NumberFormat('nb-NO', {maximumFractionDigits: 3});
    const money = minor => (minor % 100
        ? new Intl.NumberFormat('nb-NO', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(minor / 100)
        : formatter.format(minor / 100)).replaceAll('\u00a0', ' ') + ' kr';
    let options = new Map();
    let pending;

    function draw(row) {
        const ml = row?.ml ?? row?.estimated_ml;
        const estimated = row?.ml == null && row?.estimated_ml > 0;
        for (const panel of form.querySelectorAll('[data-other-place]')) {
            const rateLine = panel.querySelector('[data-quote-line="per_litre"]');
            const rate = Number(rateLine.dataset.minor);
            const oil = ml > 0 ? Math.floor((ml * rate + 500) / 1000) : null;
            rateLine.querySelector('span').textContent = oil === null ? labels.rateLabel :
                labels.motor + ' (' + formatter.format(ml / 1000) + ' l × ' + money(rate) + '/l)';
            rateLine.querySelector('b').textContent = money(oil ?? rate);
            const known = oil !== null && !!panel.querySelector('[data-quote-line="work"]');
            const total = panel.querySelector('[data-quote-total]');
            total.hidden = !known;
            total.querySelector('span').textContent = estimated ? labels.estimatedTotal : labels.total;
            panel.querySelector('[data-oil-estimate-note]').hidden = !(known && estimated);
            panel.querySelector('[data-manual-total]').hidden = known;
            if (known) {
                const fixed = [...panel.querySelectorAll('[data-quote-line]:not([data-quote-line="per_litre"])')]
                    .reduce((sum, p) => sum + Number(p.dataset.minor), 0);
                total.querySelector('b').textContent = money(oil + fixed);
            } else {
                total.querySelector('b').textContent = '';
            }
        }
        const volumeLabel = estimated ? labels.estimatedVolume : labels.volume;
        status.textContent = !row ? '' : ml > 0 ? volumeLabel + ': ' + formatter.format(ml / 1000) + ' l' : labels.unknown;
    }

    function reset(select) {
        select.replaceChildren(new Option(labels.prompt, ''));
        select.disabled = true;
    }
    function selectVehicle() {
        const row = options.get(vehicle.value);
        version.disabled = !row;
        version.value = row?.version ?? '';
        draw(row);
    }
    async function load(level, restoring = false) {
        pending?.abort();
        const controller = pending = new AbortController();
        if (level === 'models') reset(model);
        reset(vehicle);
        options = new Map();
        selectVehicle();
        make.setCustomValidity('');
        model.setCustomValidity('');
        root.querySelector('[data-oil-fallback-notice]').hidden = make.value !== 'manual';
        if (!make.value || make.value === 'manual' || (level === 'vehicles' && !model.value)) return;
        const parent = level === 'models' ? make : model;
        const child = level === 'models' ? model : vehicle;
        parent.setCustomValidity(labels.loading);
        status.textContent = labels.loading;
        try {
            const base = labels.api.replace('MAKE', encodeURIComponent(make.value));
            const response = await fetch(level === 'models' ? base : base + '/' + encodeURIComponent(model.value),
                {signal: controller.signal, headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error();
            const rows = await response.json();
            if (controller.signal.aborted) return;
            if (!rows.length) throw new Error();
            for (const row of rows) child.add(new Option(row.name, String(row.id)));
            parent.setCustomValidity('');
            status.textContent = '';
            child.disabled = false;
            if (level === 'vehicles') options = new Map(rows.map(row => [String(row.id), row]));
            if (restoring) {
                child.value = (level === 'models' ? labels.oldModel : labels.oldVehicle) || '';
                if (child.selectedIndex < 0) child.value = '';
                if (level === 'models' && child.value) await load('vehicles', true);
                if (level === 'vehicles') selectVehicle();
            }
        } catch {
            if (!controller.signal.aborted) {
                parent.setCustomValidity(labels.loadError);
                status.textContent = labels.loadError;
            }
        }
    }
    make.addEventListener('change', () => load('models'));
    model.addEventListener('change', () => load('vehicles'));
    vehicle.addEventListener('change', selectVehicle);
    root.querySelector('[data-oil-fallback]').disabled = true;
    root.querySelector('[data-oil-selects]').hidden = false;
    make.disabled = false;
    load('models', true);
}
