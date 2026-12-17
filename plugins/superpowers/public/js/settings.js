(() => {
    'use strict';

    function init() {
        const settings = document.getElementById('superpowers-settings');
        if (!settings) return;
        const tabs = document.getElementById('sp-mail-tabs');
        if (tabs) {
            function showPanel() {
                const hash = location.hash.slice(1);
                const key = hash.startsWith('creation') ? 'creation' : hash.startsWith('superpowers-assignment-')
                    || hash === 'templates' ? 'templates' : hash === 'actions' ? 'actions' : 'replies';
                for (const link of tabs.querySelectorAll('a')) {
                    const active = link.hash === '#' + key;
                    link.classList.toggle('active', active);
                    if (active) link.setAttribute('aria-current', 'page');
                    else link.removeAttribute('aria-current');
                }
                for (const panel of settings.querySelectorAll('[data-mail-panel]')) {
                    panel.hidden = !panel.dataset.mailPanel.split(' ').includes(key);
                }
                document.getElementById(hash)?.scrollIntoView();
            }
            tabs.hidden = false;
            showPanel();
            window.addEventListener('hashchange', showPanel);
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
