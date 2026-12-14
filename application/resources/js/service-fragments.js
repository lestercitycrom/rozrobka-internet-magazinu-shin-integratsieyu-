/* A direct hash can be positioned before webfonts finish. Only repair an
   obscured target; never pull the visitor back after manual scrolling. */
const servicePage = document.querySelector('.et-service-page');
const nav = servicePage?.querySelector('.et-service-anchor');
const sticky = servicePage && (nav ?? document.querySelector('[data-site-header]'));
if (sticky) {
    const ids = new Set(['#service-details', '#service-request-final']);
    let interrupted = false;
    const stop = () => { interrupted = true; };
    window.addEventListener('wheel', stop, { passive: true });
    window.addEventListener('pointerdown', stop, { passive: true });
    window.addEventListener('touchmove', stop, { passive: true });
    window.addEventListener('keydown', event => {
        if (['PageUp', 'PageDown', 'Home', 'End', ' ', 'ArrowUp', 'ArrowDown'].includes(event.key)) stop();
    });
    const repair = () => requestAnimationFrame(() => {
        if (interrupted || !ids.has(location.hash)) return;
        const target = document.getElementById(location.hash.slice(1));
        if (!target) return;
        const top = target.getBoundingClientRect().top, bottom = sticky.getBoundingClientRect().bottom;
        if (bottom <= 0 || bottom > window.innerHeight / 2 || top < -16 || top > bottom + 7) return;
        window.scrollBy({top: top - bottom - 16, behavior: 'instant'});
    });
    window.addEventListener('hashchange', () => { interrupted = false; repair(); });
    nav?.addEventListener('click', event => {
        if (event.target.closest('a[href^="#"]')) { interrupted = false; repair(); }
    });
    window.addEventListener('load', repair, {once: true});
    window.addEventListener('pageshow', repair);
    document.addEventListener('scrollend', repair, {passive: true});
    document.fonts?.ready.then(repair);
}
