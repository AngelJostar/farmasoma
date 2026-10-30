(() => {
    const workspaces = document.querySelectorAll('.marketing-workspace-panel');
    const reflectLocation = () => {
        workspaces.forEach(workspace => {
            workspace.querySelectorAll('.marketing-dashboard-tabs, .marketing-settings-nav').forEach(nav => {
                const links = [...nav.querySelectorAll('a[href^="#"]')];
                const current = links.find(link => link.hash === location.hash);
                if (!current) return;
                links.forEach(link => {
                    link.classList.toggle('is-active', link === current);
                    if (link === current) link.setAttribute('aria-current', 'location');
                    else link.removeAttribute('aria-current');
                });
            });
        });
    };
    workspaces.forEach(workspace => {
        workspace.querySelectorAll('.marketing-dashboard-tabs a[href^="#"], .marketing-settings-nav a[href^="#"]').forEach(link => {
            link.addEventListener('click', event => {
                const target = document.getElementById(link.hash.slice(1));
                if (!target) return;
                event.preventDefault();
                history.pushState(null, '', link.hash);
                target.scrollIntoView({behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth', block: 'start'});
                target.setAttribute('tabindex', '-1');
                target.focus({preventScroll: true});
                reflectLocation();
            });
        });
    });
    addEventListener('hashchange', reflectLocation);
    addEventListener('popstate', reflectLocation);
    reflectLocation();
})();
