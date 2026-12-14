export function seasonalForm(root) {
    const one = (selector, scope = root) => scope.querySelector(selector);
    const all = (selector, scope = root) => [...scope.querySelectorAll(selector)];
    const review = one('[data-review]');
    const prices = JSON.parse(root.dataset.seasonalPrices);
    const rules = JSON.parse(review.dataset.rules);
    const labels = JSON.parse(review.dataset.labels);
    const count = one('[data-car-count]');
    const cars = all('[data-seasonal-vehicle]');
    const extras = all('[data-extras]');
    const mobile = () => one('[name=fulfilment]:checked')?.value === 'mobile';
    const date = one('[name=preferred_date]');
    const time = one('[name=seasonal_time]');
    const availability = one('[data-seasonal-availability]');
    const status = one('[role=status]', availability);
    const placeholder = time.options[0].text;
    const address = one('[name=address]');
    let sequence = 0;

    async function loadTimes(restore = '') {
        const request = ++sequence;
        time.replaceChildren(new Option(placeholder, ''));
        update();
        status.textContent = '';
        if (!date.value) return;
        status.textContent = availability.dataset.loading;
        const url = new URL(availability.dataset.endpoint, location.href);
        url.searchParams.set('seasonal', '1');
        url.searchParams.set('date', date.value);
        url.searchParams.set('fulfilment', mobile() ? 'mobile' : 'workshop');
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('availability');
            const { slots } = await response.json();
            if (request !== sequence) return;
            for (const slot of slots) time.add(new Option(slot.label, slot.key, false, restore === slot.key));
            status.textContent = slots.length ? '' : availability.dataset.empty;
            update();
        } catch {
            if (request === sequence) status.textContent = availability.dataset.error;
        }
    }
    date.addEventListener('change', () => loadTimes());
    all('[name=fulfilment]').forEach(input => input.addEventListener('change', () => {
        address.value = '';
        loadTimes();
    }));
    const show = (field, visible) => {
        field.closest('label').hidden = !visible;
        field.disabled = !visible;
    };
    const money = value => (value / 100).toLocaleString('nb-NO');
    const range = values => {
        if (!values.length || !values.every(Number.isFinite)) return labels.manual;
        const min = Math.min(...values), max = Math.max(...values);
        return money(min) + (min === max ? '' : '–' + money(max)) + '\u00a0kr';
    };
    extras.forEach((box, i) => one('[data-add-hotel]', box).addEventListener('click', () => {
        const plan = one('[data-plan]', cars[i]);
        one('[data-stored]', cars[i]).checked = false;
        plan.value = 'new';
        update();
    }));

    function update() {
        const home = mobile();
        one('[data-count-label]').hidden = !home;
        one('[data-workshop-address]').hidden = home;
        address.disabled = !home;
        if (!home) count.value = '1';
        const active = cars.slice(0, Number(count.value));
        const largeGroup = home && active.some(car => one('[data-large]', car).checked);
        const group = home && active.length > 1 ? rules[active.length === 2 ? 'pair' : 'group'] : 0;
        const early = rules.active && (home || rules.early_workshop);
        const evening = home && time.value.slice(0,5) >= '17:00';
        let manual = largeGroup && active.length > 1;
        let low = 0, high = 0;
        one('[data-itinerary]').textContent = [home ? address.value : 'Ringvegen 200, 9018 Tromsø', date.value.split('-').reverse().join('.'), time.selectedOptions[0]?.text].join(' · ');
        cars.forEach((car, i) => {
            const box = extras[i];
            car.disabled = car.hidden = box.disabled = box.hidden = !active.includes(car);
            if (car.hidden) return;
            const field = name => one('[data-' + name + ']', car);
            const large = home && field('large').checked;
            const plan = field('plan').value;
            const hotel = plan === 'new';
            show(field('stored'), hotel);
            show(field('large'), home);
            show(field('wheels'), large);
            field('passenger').disabled = large;
            const known = field('known');
            const rimSelect = field('rim');
            const needsRim = !largeGroup && known.checked;
            show(known, !largeGroup);
            // Submit exactly one known value for each passenger car outside a large-vehicle group.
            field('known-no').disabled = largeGroup || known.checked;
            if (!known.checked) rimSelect.value = '';
            show(rimSelect, needsRim);
            rimSelect.required = needsRim;
            const rim = needsRim ? rimSelect.value : '';
            const bands = large ? [field('wheels').value === 'six_wheels' ? 'six-wheels' : 'large-vehicle']
                : rim ? [rim] : ['r15','r16-r18','r19'];
            const lookup = prefix => bands.map(band => prices[prefix + band]);
            const base = lookup(home ? 'mobile-' : 'workshop-');
            const storage = lookup(home ? 'hotel-' : 'hotel-workshop-');
            const earlyDiscount = early ? rules[hotel ? 'early_hotel' : 'early'] : 0;
            const discount = Math.max(group, earlyDiscount) * 100;
            const premium = base.map(price => evening ? Math.round(price * rules.evening / 100) : 0);
            if (!plan || (large && !field('wheels').value)) manual = true;
            const offer = one('[data-add-hotel]', box);
            offer.hidden = hotel;
            one('span', offer).textContent = range(storage);
            one('[data-description]', box).textContent = [field('plate').value,
                large ? labels.large + ' · ' + field('wheels').selectedOptions[0].text : rim ? rimSelect.selectedOptions[0].text : '',
                labels[plan], hotel && field('stored').checked ? labels.stored : ''].filter(Boolean).join(' · ');
            const lines = [labels.change + ': ' + range(base)];
            if (hotel) lines.push(labels.storage + ': ' + range(storage));
            if (evening) lines.push(labels.evening + ': +' + range(premium));
            if (discount) lines.push(labels[earlyDiscount > group ? 'early' : 'group_discount'] + ': −' + range(base.map(price => Math.min(price, discount))));
            let added = 0;
            all('[data-extra]:checked', box).forEach(input => {
                const price = prices['seasonal-' + input.value];
                lines.push(labels[input.value] + ': ' + range([price]));
                added += price;
            });
            one('[data-lines]', box).textContent = lines.join('\n');
            const totals = base.map((price,j) => Math.max(0,price-discount) + premium[j] + (hotel ? storage[j] : 0) + added);
            low += Math.min(...totals);
            high += Math.max(...totals);
        });
        const text = manual || !Number.isFinite(low + high) ? labels.manual :
            labels[low === high ? 'total' : 'estimate'] + ': ' + range([low,high]);
        all('[data-seasonal-quote-text],[data-seasonal-summary-price],[data-total]').forEach(el => el.textContent = text);
    }
    if (date.value) loadTimes(time.dataset.oldSlot);
    return update;
}
