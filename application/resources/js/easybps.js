import '../css/easybps.css';

const root = document.querySelector('[data-bps]');
if (root) init(root);

function init(root) {
    const { groups, prices, pickup, from, t, ui } = JSON.parse(root.dataset.bps);
    const find = selector => root.querySelector(selector);
    const all = selector => [...root.querySelectorAll(selector)];
    const dialog = find('[data-booking]');
    const form = dialog.querySelector('form');
    const field = name => form.elements.namedItem(name);
    const service = field('service'), car = field('category'), pkg = field('package');
    const error = find('[data-error]'), success = find('[data-success]');
    function markErrors(errors = {}) {
        for (const input of form.querySelectorAll('[aria-describedby="bp-error"]')) {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        }
        for (const name of Object.keys(errors ?? {})) {
            const input = field(name.startsWith('photos') ? 'photos[]' : name);
            for (const control of input instanceof RadioNodeList ? input : [input]) {
                if (control && control.type !== 'hidden' && !control.disabled) {
                    control.setAttribute('aria-invalid', 'true');
                    control.setAttribute('aria-describedby', error.id);
                }
            }
        }
    }
    const categories = { interior: 'car', polishing: 'car' };
    const price = (amount, key) => amount == null ? ui.quote :
        (from.includes(key) ? ui.from + ' ' : '') + amount.toLocaleString('nb-NO') + ' kr';
    function refreshCards() {
        for (const panel of all('[data-panel]')) {
            const category = categories[panel.dataset.panel] || 'any';
            panel.querySelectorAll('[data-price]').forEach(node => {
                const key = node.dataset.price;
                node.textContent = price(prices[key][category], key);
            });
            panel.querySelectorAll('[data-car]').forEach(button => button.setAttribute('aria-pressed', button.dataset.car === category));
        }
    }
    function expand(key, focus) {
        all('[data-open]').forEach(button => button.setAttribute('aria-expanded', button.dataset.open === key));
        all('[data-panel]').forEach(panel => {
            panel.hidden = panel.dataset.panel !== key;
            if (!panel.hidden && focus) {
                panel.focus({preventScroll:true});
                panel.scrollIntoView({block:'start'});
            }
        });
    }
    const openHash = () => {
        const key = location.hash.slice(1);
        if (Object.hasOwn(groups,key)) expand(key,true);
    };
    openHash();
    window.addEventListener('hashchange',openHash);
    refreshCards();
    function visible(input, show) {
        input.disabled = !show;
        input.closest('label').hidden = !show;
    }
    function options(selected = '') {
        const group = service.value;
        visible(car, !!categories[group]);
        car.value = categories[group] || 'car';
        visible(pkg, !!group);
        pkg.replaceChildren(new Option(ui.choose,''));
        for (const key of groups[group] || []) {
            pkg.add(new Option(t[key] + ' · ' + price(prices[key][categories[group] || 'any'],key),key));
        }
        pkg.value = selected;
        summary();
    }
    function summary() {
        const key = pkg.value, polishing = service.value === 'polishing', repair = service.value === 'repair';
        const category = repair ? 'any' : car.value;
        find('[data-contact]').hidden = !key;
        visible(field('address'), !!pickup[key]);
        visible(field('photos[]'), repair);
        const coatings = form.querySelector('fieldset');
        coatings.disabled = coatings.hidden = !polishing;
        if (!key) return;
        const base = prices[key][category];
        const coating = polishing && field('coating').value;
        const extra = coating ? prices[coating][category] : 0;
        find('[data-base]').textContent = t[key] + ' · ' + price(base,key);
        find('[data-pickup]').hidden = !pickup[key];
        find('[data-estimate]').hidden = !repair;
        const thumb = find('[data-thumb]');
        if (thumb.dataset.key !== key) {
            thumb.replaceChildren(find('[data-book="'+key+'"]').closest('article').querySelector('.bp-photo').cloneNode(true));
            thumb.dataset.key = key;
        }
        for (const node of all('[data-extra]')) node.textContent = price(prices[node.dataset.extra][category]);
        find('[data-total]').textContent = price(base == null || extra == null ? null : base + extra,key);
    }
    root.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const data = button.dataset;
        if ('close' in data) button.closest('dialog').close();
        if ('compare' in data) find('[data-table]').showModal();
        if ('open' in data) expand(button.getAttribute('aria-expanded') === 'true' ? '' : data.open,true);
        if ('car' in data) {
            categories[button.closest('[data-panel]').dataset.panel] = data.car;
            refreshCards();
        }
        if ('book' in data) {
            service.value = button.closest('[data-panel]')?.dataset.panel || '';
            field('coating').value = '';
            options(data.book);
            markErrors();
            error.textContent = '';
            dialog.showModal();
            dialog.scrollTop = 0;
        }
    });
    service.addEventListener('change', () => {
        field('coating').value = '';
        options();
    });
    car.addEventListener('change', () => {
        categories[service.value] = car.value;
        refreshCards();
        options(pkg.value);
    });
    form.addEventListener('change', summary);
    form.addEventListener('input', event => {
        if (event.target.getAttribute('aria-describedby') === error.id) {
            event.target.removeAttribute('aria-invalid');
            event.target.removeAttribute('aria-describedby');
        }
    });
    const requested = new URLSearchParams(location.search).get('book');
    if (Object.hasOwn(groups, requested)) {
        service.value = requested;
        options();
        dialog.showModal();
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!pkg.value) return;
        const submit = form.querySelector('[type=submit]');
        if (submit.disabled) return;
        submit.disabled = true;
        markErrors();
        error.textContent = '';
        try {
            const body = new FormData(form);
            const photos = field('photos[]');
            if (!photos.files.length) body.delete('photos[]');
            if (!photos.disabled && (photos.files.length > 4 || [...photos.files].some(file => file.size > 5242880))) {
                markErrors({ photos: true });
                throw new Error(ui.photos);
            }
            const response = await fetch(form.action,{method:'POST',body,headers:{Accept:'application/json'}});
            const result = await response.json().catch(() => ({}));
            if (!response.ok || !result.reference) {
                markErrors(result.errors);
                throw new Error(Object.values(result.errors || {}).flat().join(' ') || ui.failure);
            }
            form.reset();
            form.hidden = true;
            success.hidden = false;
            success.textContent = ui.sent + ' ' + result.reference;
            if (!dialog.open) dialog.showModal();
            success.focus();
            dialog.addEventListener('close', () => {
                if (!crypto.randomUUID) {
                    location.reload();
                    return;
                }
                field('token').value = crypto.randomUUID();
                success.hidden = true;
                form.hidden = false;
            },{once:true});
        } catch (reason) {
            error.textContent = reason instanceof TypeError ? ui.failure : reason.message;
            error.focus();
        } finally {
            submit.disabled = false;
        }
    });
}
