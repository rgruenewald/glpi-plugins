(() => {
    // Followups are GLPI records. Keep their original text and resolve old
    // Ticketmailer download links only when used, including AJAX-loaded entries.
    const resolveDownload = (event) => {
        const link = event.target.closest?.('a[href*="/ticketmailer/front/download.php?"]');
        if (!link) return;
        const target = new URL(link.href, location.href);
        const root = location.pathname.replace(/\/front\/ticket\.form\.php$/, '');
        if (target.origin !== location.origin || !['plugins', 'marketplace'].some((dir) =>
            target.pathname === root + '/' + dir + '/ticketmailer/front/download.php')) return;
        target.pathname = root + '/plugins/superpowers/front/download.php';
        link.href = target.href;
    };
    for (const event of ['pointerdown', 'click', 'contextmenu']) {
        document.addEventListener(event, resolveDownload, true);
    }

    let classObserver;
    let syncPending = false;
    const COMPOSE_SELECTOR = '.superpowers-compose';
    const NATIVE_FORM_SELECTOR = '#new-itilobject-form > .collapse';
    const isFormVisible = (el) => {
        // A non-modal dock must not toggle GLPI's native action controls.
        if (!el || el.closest('.superpowers-dock')) return false;
        const collapse = el.closest('.collapse');
        if (collapse) {
            return collapse.classList.contains('show')
                || collapse.classList.contains('in')
                || collapse.classList.contains('collapsing');
        }
        const style = getComputedStyle(el);
        return el.offsetHeight > 0 && style.display !== 'none' && style.visibility !== 'hidden';
    };
    const syncComposeActions = () => {
        const composeActive = Array.prototype.some.call(document.querySelectorAll(COMPOSE_SELECTOR), isFormVisible);
        const nativeActive = Array.prototype.some.call(
            document.querySelectorAll(NATIVE_FORM_SELECTOR),
            (collapse) => !collapse.querySelector(COMPOSE_SELECTOR)
                && (collapse.classList.contains('show')
                    || collapse.classList.contains('in')
                    || collapse.classList.contains('collapsing')),
        );
        document.body?.classList.toggle('superpowers-compose-active', composeActive);
        document.querySelectorAll('.superpowers-timeline-action').forEach((action) => {
            if (action.hidden !== nativeActive) action.hidden = nativeActive;
        });
        // GLPI hides both action groups whenever any timeline form opens.
        if (typeof $ === 'function' && !document.body.classList.contains('superpowers-docking')) {
            const answerActions = $('#itil-footer .answer-action, #itil-footer .dropdown-toggle-split');
            if (typeof answerActions.toggle === 'function') answerActions.toggle(!composeActive);
            if (composeActive) $('#itil-footer .main-actions, #right-actions').toggle(true);
        }
        // Attribute writes must not feed back into the observer.
        if (classObserver) {
            classObserver.takeRecords();
            observeTicket();
        }
    };
    let observedHost;
    function observeTicket() {
        const host = document.getElementById?.('itil-object-container')?.parentElement || document.body;
        if (host === observedHost) return;
        classObserver.disconnect();
        observedHost = host;
        classObserver.observe(host, {
            subtree: true, attributes: true, childList: true, attributeOldValue: true,
            attributeFilter: ['class', 'style', 'hidden'],
        });
    }
    // Collapse, Ajax and observer notifications often describe the same update.
    const scheduleSync = () => {
        if (syncPending) return;
        syncPending = true;
        requestAnimationFrame(() => {
            syncPending = false;
            syncComposeActions();
        });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scheduleSync);
    } else {
        scheduleSync();
    }
    for (const event of [
        'show.bs.collapse', 'shown.bs.collapse', 'hide.bs.collapse', 'hidden.bs.collapse',
        'superpowers:compose-mounted',
    ]) {
        document.addEventListener(event, scheduleSync);
    }
    if (typeof $ === 'function') {
        $(document)
            .on('show.bs.collapse', scheduleSync)
            .on('shown.bs.collapse', scheduleSync)
            .on('hide.bs.collapse', scheduleSync)
            .on('hidden.bs.collapse', scheduleSync)
            .ajaxComplete((event, xhr, settings) => {
                if (settings?.dataType !== 'json' && settings?.dataType !== 'script') scheduleSync();
            });
    }
    if (typeof MutationObserver !== 'undefined' && document.body) {
        classObserver = new MutationObserver((records) => {
            // Ignore unrelated timeline/editor classes. Watch form visibility,
            // native collapse state and dynamically inserted/removed forms.
            const relevant = (node) => node.nodeType === 1 && (
                node.classList.contains('superpowers-compose')
                || node.id === 'new-itilobject-form'
                || (node.parentElement?.id === 'new-itilobject-form' && node.classList.contains('collapse'))
                || node.getElementsByClassName('superpowers-compose').length > 0
            );
            if (records.some((record) => record.type === 'childList'
                ? record.target.id === 'new-itilobject-form'
                    || [...record.addedNodes, ...record.removedNodes].some((node) => relevant(node)
                        || (node.nodeType === 1 && node.querySelector('#new-itilobject-form')))
                : relevant(record.target)
                    || (record.attributeName === 'class' && (record.oldValue || '').split(/\s+/).some((name) =>
                        name === 'superpowers-compose'
                        || (name === 'collapse' && record.target.parentElement?.id === 'new-itilobject-form'))))) {
                scheduleSync();
            }
        });
        observeTicket();
    }
})();
