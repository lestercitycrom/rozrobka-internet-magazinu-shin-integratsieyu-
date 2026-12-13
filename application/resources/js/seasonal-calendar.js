// Work with calendar days, not instants in the visitor's time zone. The server
// supplies the earliest Oslo date. The native field remains the no-JS fallback.
const iso = date => date.toISOString().slice(0, 10);
const day = (month, number) => new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth(), number));
const addMonths = (month, delta) => new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + delta, 1));

export function bookingCalendar(root) {
    const dialog = root.querySelector('#seasonal-calendar');
    if (!dialog?.showModal) return;
    const trigger = root.querySelector('#seasonal-date-button');
    const input = trigger.closest('.et-field').querySelector('input[type=date]');
    const label = input.labels[0];
    // The booking form may itself be a modal (EasyBPS). Keep the calendar
    // outside its scrolling/colour context and let native dialogs manage focus.
    document.body.append(dialog);
    const text = trigger.querySelector('span');
    const prompt = text.textContent;
    const clear = dialog.querySelector('[data-clear-date]');
    const required = input.required;
    clear.hidden = required;
    const earliest = new Date(input.min + 'T00:00:00Z');
    const locale = document.documentElement.lang.startsWith('ru') ? 'ru-RU' : 'nb-NO';
    const formatter = opts => new Intl.DateTimeFormat(locale, { timeZone: 'UTC', ...opts });
    const title = formatter({ month: 'long', year: 'numeric' });
    const full = formatter({ dateStyle: 'full' });
    const short = formatter({ weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' });
    const week = formatter({ weekday: 'short' });
    const grid = dialog.querySelector('.et-date-picker__days');
    const previous = dialog.querySelector('[data-month="-1"]');
    let month;

    const allowed = date => date >= earliest && date.getUTCDay() !== 0;
    const selected = input.valueAsDate;
    if (selected && !allowed(selected)) input.value = '';
    const initial = input.value;
    input.type = 'hidden';
    input.className = '';
    trigger.hidden = false;
    label.htmlFor = trigger.id;
    if (input.hasAttribute('aria-describedby')) {
        trigger.setAttribute('aria-describedby', 'seasonal-closed-day ' + input.getAttribute('aria-describedby'));
    }
    if (input.getAttribute('aria-invalid') === 'true') trigger.setAttribute('aria-invalid', 'true');
    input.removeAttribute('aria-invalid');
    const refresh = () => {
        text.textContent = input.value ? short.format(new Date(input.value + 'T00:00:00Z')) : prompt;
        trigger.setAttribute('aria-label', label.textContent.trim() + ': ' + text.textContent);
    };
    refresh();
    input.form.addEventListener('reset', () => {
        input.value = initial;
        trigger.removeAttribute('aria-invalid');
        refresh();
    });
    input.form.addEventListener('submit', event => {
        if (!required || input.value || input.form.noValidate || event.submitter?.formNoValidate) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        trigger.setAttribute('aria-invalid', 'true');
        trigger.focus();
        trigger.click();
    }, true);

    for (let i = 0; i < 7; i++) {
        const el = document.createElement('span');
        el.textContent = week.format(new Date(Date.UTC(2024, 0, 1 + i))); // Monday first
        dialog.querySelector('.et-date-picker__week').append(el);
    }

    function render() {
        dialog.querySelector('#seasonal-month').textContent = title.format(month);
        previous.disabled = month <= day(earliest, 1);
        grid.replaceChildren();
        const length = day(addMonths(month, 1), 0).getUTCDate();
        for (let n = 1; n <= length; n++) {
            const date = day(month, n);
            const el = document.createElement('button');
            el.type = 'button';
            el.textContent = String(n);
            el.dataset.date = iso(date);
            el.disabled = !allowed(date);
            el.setAttribute('aria-label', full.format(date));
            el.setAttribute('aria-pressed', String(el.dataset.date === input.value));
            if (el.dataset.date === input.min) el.setAttribute('aria-current', 'date');
            if (n === 1) el.style.gridColumnStart = String(date.getUTCDay() || 7);
            grid.append(el);
        }
    }

    trigger.addEventListener('click', () => {
        month = day(input.value ? new Date(input.value + 'T00:00:00Z') : earliest, 1);
        render();
        dialog.showModal();
        (grid.querySelector('[aria-pressed=true]') || grid.querySelector(':enabled') || dialog.querySelector('[data-month="1"]')).focus();
    });
    dialog.querySelector('[data-date-close]').addEventListener('click', () => dialog.close());
    dialog.querySelectorAll('[data-month]').forEach(button => button.addEventListener('click', () => {
        month = addMonths(month, Number(button.dataset.month));
        render();
        if (button.disabled) grid.querySelector(':enabled')?.focus();
    }));
    grid.addEventListener('keydown', event => {
        const offset = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
        if (!offset || !event.target.dataset.date) return;
        event.preventDefault();
        const current = new Date(event.target.dataset.date + 'T00:00:00Z');
        let next = day(current, current.getUTCDate() + offset);
        if (next.getUTCDay() === 0) next = day(next, next.getUTCDate() + Math.sign(offset));
        if (!allowed(next)) return;
        if (day(next, 1).getTime() !== month.getTime()) {
            month = day(next, 1);
            render();
        }
        grid.querySelector('[data-date="' + iso(next) + '"]').focus();
    });
    function choose(value) {
        dialog.close();
        if (input.value === value) return;
        input.value = value;
        trigger.removeAttribute('aria-invalid');
        refresh();
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }
    clear.addEventListener('click', () => choose(''));
    grid.addEventListener('click', event => {
        const button = event.target.closest('button[data-date]:enabled');
        if (button) choose(button.dataset.date);
    });
    return trigger;
}
