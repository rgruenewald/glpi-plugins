(() => {
    'use strict';
    const form = document.querySelector('form#superpowers-settings');
    if (!form?.elements.complete) return;
    const german = /^de(?:[-_]|$)/i.test(document.documentElement.lang);
    const t = (en, de) => german ? de : en;
    const on = name => form.elements.namedItem(name)?.checked;
    const profiles = name => Array.from(form.querySelectorAll('input[name="' + name + '[]"]:checked'),
        field => field.labels[0].textContent.trim());

    function summarize() {
        const agents = profiles('agent_profiles');
        const recipients = profiles('recipients');
        const views = [];
        if (on('overview')) views.push(t('Overview', 'Übersicht'));
        if (on('details') && agents.length) views.push('Details: ' + agents.join(', '));
        form.querySelector('[data-no-effect]').hidden = !on('modules[workspace]') || !!views.length;
        for (const summary of form.querySelectorAll('[data-scope]')) {
            const key = summary.dataset.scope;
            const enabled = on('modules[' + key + ']');
            let description = '';
            if (key === 'workspace') description = views.join(' · ');
            if (key === 'navigation') {
                const shortcuts = on('landing') || on('navigation');
                const targets = [];
                if (form.elements.logo.value === 'tickets') targets.push(t('Logo: ticket list', 'Logo: Ticketliste'));
                if (shortcuts) targets.push(agents.join(', ') || t('No agent profiles', 'Keine Agentenprofile'));
                description = targets.join(' · ') || t('No destination or shortcuts selected', 'Kein Ziel und keine Schnellzugriffe gewählt');
            }
            if (key === 'notifications') {
                description = form.querySelector('#sp-notifications .alert-warning')
                    ? t('Blocked', 'Blockiert') : recipients.join(', ') || t('No recipients', 'Keine Empfänger');
            }
            summary.textContent = enabled ? description || t('On', 'Ein') : t('Off', 'Aus');
        }
    }
    form.addEventListener('change', event => {
        const option = { 'modules[workspace]': 'sp-workspace-options', 'modules[navigation]': 'sp-navigation-options',
            'modules[notifications]': 'sp-recipients' }[event.target.name];
        if (option && event.target.checked) document.getElementById(option).open = true;
        summarize();
    });
    form.querySelectorAll('a[href="#sp-search-settings"]').forEach(link => link.addEventListener('click', () => {
        const searches = document.getElementById('sp-search-settings');
        searches.open = true;
        searches.querySelector('summary').focus();
    }));
    const indicator = form.querySelector('[data-unsaved]');
    const initial = indicator.hidden ? JSON.stringify([...new FormData(form)]) : null;
    function markChanges() {
        indicator.hidden = initial === JSON.stringify([...new FormData(form)]);
    }
    form.addEventListener('input', markChanges);
    form.addEventListener('change', markChanges);
    form.querySelector('#sp-group-editor').addEventListener('click', markChanges);
    let submission;
    form.addEventListener('submit', event => { submission = event; });
    window.addEventListener('beforeunload', event => {
        if (!indicator.hidden && (!submission || submission.defaultPrevented)) {
            event.preventDefault();
            event.returnValue = true;
        }
    });
    summarize();
    window.addEventListener('pageshow', () => {
        submission = null;
        summarize();
        markChanges();
    });
})();
