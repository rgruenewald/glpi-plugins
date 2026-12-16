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
        const missing = t('Select agent profiles', 'Agentenprofile auswählen');
        const scope = agents.join(', ') || missing;
        const views = [];
        if (on('overview')) views.push(t('Overview', 'Übersicht'));
        if (on('details')) views.push('Details: ' + scope);
        const targets = [];
        if (form.elements.logo.value === 'tickets') targets.push(t('Logo: ticket list', 'Logo: Ticketliste'));
        if (on('navigation')) targets.push(t('Shortcuts', 'Schnellzugriffe'));
        if (on('landing')) targets.push(t('Tickets at sign-in', 'Tickets bei Anmeldung'));
        const needsAgents = on('navigation') || on('landing');
        if (needsAgents) targets.push(scope);
        const conflict = form.querySelector('[data-conflict]');
        if (conflict) conflict.hidden = !on('modules[notifications]');
        const modules = {
            navigation: {
                description: targets.join(' · ') || t('Choose a destination or shortcuts', 'Ziel oder Schnellzugriffe auswählen'),
                incomplete: !targets.length || (needsAgents && !agents.length),
            },
            workspace: {
                description: views.join(' · ') || t('Select a ticket view', 'Ticketansicht auswählen'),
                incomplete: !views.length || (on('details') && !agents.length),
            },
            notifications: {
                description: recipients.join(', ') || t('Select recipient profiles', 'Empfängerprofile auswählen'),
                incomplete: !recipients.length, blocked: !!conflict,
            },
        };
        for (const summary of form.querySelectorAll('[data-scope]')) {
            const key = summary.dataset.scope;
            const enabled = on('modules[' + key + ']');
            const info = modules[key] || {};
            const state = summary.nextElementSibling;
            const [label, color] = !enabled ? [t('Off', 'Aus'), 'secondary']
                : info.blocked ? [t('Blocked', 'Blockiert'), 'danger']
                : info.incomplete ? [t('Incomplete', 'Unvollständig'), 'warning']
                : [t('Active', 'Aktiv'), 'success'];
            const description = enabled ? info.description || '' : '';
            if (summary.textContent !== description) summary.textContent = description;
            if (state.textContent !== label) {
                state.className = 'badge bg-' + color + '-lt';
                const text = document.createElement('span');
                text.className = 'text-body';
                text.textContent = label;
                state.replaceChildren(text);
            }
        }
    }
    form.addEventListener('change', event => {
        const option = { 'modules[workspace]': 'sp-workspace-options', 'modules[navigation]': 'sp-navigation-options',
            'modules[notifications]': 'sp-recipients' }[event.target.name];
        if (option && event.target.checked) document.getElementById(option).open = true;
        summarize();
    });
    form.querySelectorAll('a[href="#sp-search-settings"], a[href="#sp-profiles"]').forEach(link => link.addEventListener('click', event => {
        event.preventDefault();
        const section = document.querySelector(link.hash);
        section.open = true;
        section.querySelector('summary').focus();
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
