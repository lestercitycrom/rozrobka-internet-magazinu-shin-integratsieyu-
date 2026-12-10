const directory = document.querySelector('[data-directory]');
if (directory) {
    const links = [...directory.querySelectorAll('.et-directory-choice')];
    const select = () => {
        const target = document.getElementById(location.hash.slice(1));
        const selected = target?.closest('.et-directory-panel');
        for (const link of links) {
            const panel = document.getElementById(link.getAttribute('aria-controls'));
            panel.hidden = panel !== selected;
            link.setAttribute('aria-expanded', String(!panel.hidden));
        }
        if (selected) {
            selected.focus({preventScroll: true});
            target.scrollIntoView({block: 'start'});
        }
    };
    window.addEventListener('hashchange', select);
    for (const link of links) {
        link.addEventListener('click', () => {
            if (link.hash === location.hash) select();
        });
    }
    select();

    const toggle = directory.querySelector('.et-directory-motion');
    let timer;
    const advance = () => {
        if (document.hidden) return;
        for (const link of links) {
            const images = [...link.querySelectorAll('img')];
            if (images.length < 2) continue;
            const current = link.querySelector('.is-current') || images[0];
            current.classList.remove('is-current');
            images[(images.indexOf(current) + 1) % images.length].classList.add('is-current');
        }
    };
    const play = (on) => {
        clearInterval(timer);
        timer = on ? setInterval(advance, 5600) : null;
        toggle.textContent = on ? toggle.dataset.pause : toggle.dataset.play;
    };
    toggle.hidden = !links.some(link => link.querySelectorAll('img').length > 1);
    toggle.addEventListener('click', () => play(!timer));
    play(!toggle.hidden && !matchMedia('(prefers-reduced-motion: reduce)').matches);
}
