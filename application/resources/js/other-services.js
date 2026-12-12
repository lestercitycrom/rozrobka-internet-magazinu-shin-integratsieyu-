import { initOilVehicle } from './oil-vehicle';

const form = document.querySelector('[data-other-form]');
if (form) {
    initOilVehicle(form);
    document.querySelector('[data-other-switch]').addEventListener('change', e => location.assign(e.target.value));
    const place = form.elements.fulfilment;
    const garage = form.elements.garage;
    const refresh = () => {
        if (place.value === 'mobile' && garage?.value === 'no') {
            place.value = 'workshop';
            garage.value = '';
            const note = form.querySelector('[data-garage-note]');
            note.setAttribute('tabindex', '-1');
            note.focus();
        }
        form.querySelectorAll('[data-mobile]').forEach(label => {
            const control = label.querySelector('input,select');
            label.hidden = control.disabled = place.value !== 'mobile';
            control.required = !label.hidden;
        });
        form.querySelectorAll('[data-other-place]').forEach(el => el.hidden = el.dataset.otherPlace !== place.value);
    };
    place.addEventListener('change', refresh);
    garage?.addEventListener('change', refresh);
    window.addEventListener('pageshow', refresh);
    refresh();
}
