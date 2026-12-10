(() => {
    const sidebar = document.getElementById('adminSidebar');
    const toggle = sidebar?.querySelector('.sidebar-toggle');
    const main = sidebar?.parentElement.querySelector('.main-content');
    const opener = main?.querySelector('.mobile-menu-button');
    if (!toggle || !opener) return;

    const mobile = window.matchMedia('(max-width: 768px)');
    const backdrop = document.createElement('div');
    backdrop.className = 'admin-mobile-backdrop';
    backdrop.hidden = true;
    backdrop.setAttribute('aria-hidden', 'true');
    sidebar.after(backdrop);

    let desktopCollapsed = sidebar.classList.contains('collapsed');
    let drawerOpen = false;

    function applySidebarState() {
        const collapsed = mobile.matches ? drawerOpen : desktopCollapsed;
        const expanded = mobile.matches ? drawerOpen : !desktopCollapsed;
        sidebar.classList.toggle('collapsed', collapsed);
        sidebar.inert = mobile.matches && !drawerOpen;
        opener.hidden = !mobile.matches;
        opener.setAttribute('aria-expanded', String(drawerOpen));
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.setAttribute('aria-label', mobile.matches
            ? 'Close navigation menu'
            : (expanded ? 'Collapse sidebar' : 'Expand sidebar'));
        toggle.querySelector('i').className = mobile.matches
            ? 'bx bx-x'
            : (expanded ? 'bx bx-chevron-left' : 'bx bx-chevron-right');
        backdrop.hidden = !drawerOpen;
        main.inert = drawerOpen;
        document.documentElement.classList.toggle('admin-mobile-drawer-open', drawerOpen);
    }

    function setDrawer(open) {
        if (!mobile.matches || drawerOpen === open) return;
        drawerOpen = open;
        applySidebarState();
        (open ? toggle : opener).focus({ preventScroll: true });
    }

    const links = [...sidebar.querySelectorAll('.sidebar-nav a[href], .sidebar-bottom li a[href]')];
    const currentPath = window.location.pathname.replace(/\/$/, '');
    if (!links.some(link => link.hasAttribute('aria-current'))) {
        const matchingLink = links
            .filter(link => currentPath === link.pathname || currentPath.startsWith(link.pathname + '/'))
            .sort((a, b) => b.pathname.length - a.pathname.length)[0];
        matchingLink?.setAttribute('aria-current', matchingLink.pathname === currentPath ? 'page' : 'location');
    }

    opener.addEventListener('click', () => setDrawer(true));
    backdrop.addEventListener('click', () => setDrawer(false));
    toggle.addEventListener('click', () => {
        if (mobile.matches) {
            setDrawer(false);
        } else {
            desktopCollapsed = !desktopCollapsed;
            applySidebarState();
        }
    });
    sidebar.addEventListener('submit', event => {
        if (event.target.matches('.logout-form') && drawerOpen) setDrawer(false);
    }, true);
    sidebar.addEventListener('click', event => {
        if (event.target.closest('a[href]') && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) setDrawer(false);
    });
    document.addEventListener('keydown', event => {
        if (!drawerOpen) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setDrawer(false);
        }

        if (event.key !== 'Tab') return;
        const items = [...sidebar.querySelectorAll('a[href], button:not([disabled]), [tabindex="0"]')]
            .filter(item => item.getClientRects().length > 0);
        const edge = event.shiftKey ? items[0] : items.at(-1);
        if (document.activeElement === edge) {
            event.preventDefault();
            (event.shiftKey ? items.at(-1) : items[0]).focus();
        }
    });
    mobile.addEventListener('change', () => {
        const focusWasInSidebar = sidebar.contains(document.activeElement);
        const focusWasOnOpener = document.activeElement === opener;
        drawerOpen = false;
        applySidebarState();
        if (mobile.matches && focusWasInSidebar) opener.focus({ preventScroll: true });
        if (!mobile.matches && focusWasOnOpener) toggle.focus({ preventScroll: true });
    });

    document.body.classList.add('admin-mobile-ready');
    applySidebarState();
})();
