(() => {
    'use strict';

    const script = document.currentScript;
    const root = document.getElementById('app');
    const settingsHref = script?.dataset.hetrixtoolsSettingsUrl;
    const namespace = script?.dataset.hetrixtoolsPluginNamespace;
    if (!root || !settingsHref || !namespace) {
        return;
    }

    let settingsUrl;
    try {
        settingsUrl = new URL(settingsHref, window.location.href);
    } catch {
        return;
    }
    if (!['http:', 'https:'].includes(settingsUrl.protocol) || settingsUrl.origin !== window.location.origin) {
        return;
    }

    const indexPath = window.location.pathname;
    const installedPanel = '[role="tabpanel"][aria-labelledby$="-trigger-installed"], [role="tabpanel"][id$="-content-installed"]';
    const rowSelector = '[data-slot="card-row"]';
    const nameSelector = ':scope > div:first-child > div > div > :is(a, span):first-child';
    const menuSelector = ':scope > div:last-child > button[data-slot="dropdown-menu-trigger"]';
    let installed = [];
    let targetIndex = -1;
    let link;

    const displayName = (value) => typeof value === 'string' ? value.trim() : '';

    function removeLink() {
        link?.remove();
        link = undefined;
    }

    function reconcile() {
        const panel = root.querySelector(installedPanel);
        if (!panel || panel.hidden || panel.dataset.state === 'inactive') {
            removeLink();
            return;
        }

        // The stock Installed tab preserves the order of its filtered page props.
        const rows = [...panel.querySelectorAll(rowSelector)];
        if (rows.length !== installed.length || rows.some((row, index) => (
            displayName(row.querySelector(nameSelector)?.textContent) !== displayName(installed[index].name)
        ))) {
            removeLink();
            return;
        }

        const row = rows[targetIndex];
        const menu = row?.querySelector(menuSelector);
        const alreadyConfigured = row && [...row.querySelectorAll('a[href]')].some((anchor) => (
            anchor !== link && anchor.href === settingsUrl.href
        ));
        if (!menu || alreadyConfigured) {
            removeLink();
            return;
        }
        if (link?.nextElementSibling === menu) {
            return;
        }

        removeLink();
        link = document.createElement('a');
        link.href = settingsUrl.href;
        link.textContent = 'Configure';
        link.setAttribute('aria-label', `Configure ${installed[targetIndex].name}`);
        link.setAttribute('data-slot', 'button');
        link.classList.add(...[...menu.classList].filter((name) => name !== 'w-8' && name !== 'p-0'), 'px-3');
        menu.before(link);
    }

    const observer = new MutationObserver(reconcile);

    function loadPage(page) {
        observer.disconnect();
        if (window.location.pathname !== indexPath || page?.component !== 'plugins/index' || !Array.isArray(page.props?.plugins)) {
            removeLink();
            return;
        }

        installed = page.props.plugins.filter((plugin) => plugin?.is_installed === true);
        targetIndex = installed.findIndex((plugin) => plugin.namespace === namespace && plugin.is_enabled === true);
        const name = displayName(installed[targetIndex]?.name);
        if (!name || installed.filter((plugin) => displayName(plugin.name) === name).length !== 1) {
            removeLink();
            return;
        }

        observer.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden', 'data-state'] });
        reconcile();
    }

    const initialPage = document.querySelector('script[data-page="app"][type="application/json"]');
    if (initialPage) {
        try {
            loadPage(JSON.parse(initialPage.textContent));
        } catch {
            return;
        }
    }
    document.addEventListener('inertia:navigate', (event) => loadPage(event.detail?.page));
})();
