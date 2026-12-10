document.addEventListener('DOMContentLoaded', () => {
    const shell = document.getElementById('app-shell');
    const toggle = document.getElementById('mobile-menu-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');
    const setOpen = open => {
        shell?.classList.toggle('sidebar-open', open);
        toggle?.setAttribute('aria-expanded', String(open));
        if (backdrop) backdrop.hidden = !open;
    };
    toggle?.addEventListener('click', () => setOpen(!shell.classList.contains('sidebar-open')));
    backdrop?.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', event => { if (event.key === 'Escape') setOpen(false); });
});
