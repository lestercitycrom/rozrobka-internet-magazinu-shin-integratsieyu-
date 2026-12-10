const desktopHover = window.matchMedia('(min-width: 768px) and (hover: hover) and (pointer: fine)');

document.querySelectorAll('[data-oil-pair]').forEach((pair) => {
    const details = pair.querySelector('details');
    const summary = details.querySelector('summary');
    let preview = false;

    pair.addEventListener('pointerenter', (event) => {
        if (desktopHover.matches && event.pointerType === 'mouse' && !details.open) {
            preview = true;
            details.open = true;
        }
    });

    const closePreview = () => {
        if (!preview || details.matches(':focus-within')) return;
        preview = false;
        details.open = false;
    };

    pair.addEventListener('pointerleave', closePreview);
    details.addEventListener('focusout', (event) => {
        if (!details.contains(event.relatedTarget) && !pair.matches(':hover') && preview) {
            preview = false;
            details.open = false;
        }
    });

    // Activating an image-hover preview keeps it open after the pointer leaves.
    summary.addEventListener('click', (event) => {
        if (preview) {
            preview = false;
            event.preventDefault();
        }
    });

    desktopHover.addEventListener('change', closePreview);
});
