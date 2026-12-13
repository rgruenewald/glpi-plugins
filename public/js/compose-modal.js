(() => {
    const states = new Map();
    const selector = '[data-ticketmailer-compose-modal]';

    function prepare(modal) {
        let state = states.get(modal);
        if (state) return state;
        const owner = document.createComment('ticketmailer compose owner');
        modal.before(owner);
        document.body.append(modal);
        state = { pending: null, owner };
        states.set(modal, state);
        // Keyboard events inside TinyMCE's iframe do not bubble to Bootstrap.
        modal.addEventListener('load', (event) => {
            const iframe = event.target;
            if (!iframe.matches?.('iframe.tox-edit-area__iframe')) return;
            iframe.contentDocument?.addEventListener('keydown', (keyEvent) => {
                if (keyEvent.key !== 'Escape' || keyEvent.defaultPrevented) return;
                const openModals = document.querySelectorAll('.modal.show');
                if (openModals[openModals.length - 1] !== modal) return;
                // Preserve TinyMCE popup/dialog handling and the in-flight send lock.
                if (document.querySelector('.tox-dialog, .tox-menu:not([style*="display: none"])')
                    || modal.querySelector('[data-ticketmailer-sending]')) return;
                modal.dispatchEvent(new KeyboardEvent('keydown', {
                    key: 'Escape', bubbles: true, cancelable: true,
                }));
            });
        }, true);
        state.preload = () => {
            if (state.pending) return state.pending;
            state.pending = new Promise((resolve, reject) => {
                $.ajax({
                    url: modal.dataset.composeUrl,
                    data: { _in_modal: 1 },
                    dataType: 'html',
                    // The response is mounted explicitly, not by GLPI's tab loader.
                    global: false,
                }).done(resolve).fail(reject);
            }).catch((error) => {
                state.pending = null;
                throw error;
            });
            return state.pending;
        };
        state.load = async (target = modal.querySelector('.modal-body')) => {
            const html = await state.preload();
            if (!target.isConnected || !owner.isConnected) throw new Error('Detached composer');
            if (target.querySelector('.ticketmailer-compose')) return;
            try {
                // Execute GLPI's native editor and dropdown setup scripts in their final host.
                $(target).html(html);
                if (!target.querySelector('.ticketmailer-compose')) throw new Error('Compose form unavailable');
                target.dispatchEvent(new Event('ticketmailer:compose-mounted', { bubbles: true }));
            } catch (error) {
                state.pending = null;
                throw error;
            }
        };
        return state;
    }

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-ticketmailer-compose-target]');
        if (!button) return;
        const modal = document.getElementById(button.dataset.ticketmailerComposeTarget);
        if (!modal) return;
        event.preventDefault();
        const state = prepare(modal);
        if (state.usesModal) {
            showModal(modal, button);
            return;
        }
        const open = new CustomEvent('ticketmailer:compose-open', {
            bubbles: true, cancelable: true, detail: { trigger: button, load: state.load },
        });
        if (modal.dispatchEvent(open)) showModal(modal, button);
    });

    document.addEventListener('ticketmailer:compose-fallback', (event) => showModal(event.target, event.detail));

    function showModal(modal, button) {
        const state = prepare(modal);
        // Claim the modal before loading, even if it is closed before the retry completes.
        state.usesModal = true;
        bootstrap.Modal.getOrCreateInstance(modal, { keyboard: true }).show(button);
        state.load().catch(() => {
            // Retain the ACL-protected full-page fallback if loading fails.
            if (modal.isConnected) window.location.assign(modal.dataset.composeUrl);
        });
    }

    function schedule() {
        states.forEach((state, modal) => {
            if (state.owner.isConnected) return;
            modal.querySelectorAll('textarea').forEach((element) => {
                const editor = window.tinymce?.get(element.id);
                if (editor?.getElement() === element) editor.remove();
            });
            const instance = bootstrap.Modal.getInstance(modal);
            instance?.hide();
            instance?.dispose();
            modal.remove();
            states.delete(modal);
        });
        if (document.readyState !== 'complete') return;
        document.querySelectorAll(selector + '[data-ticketmailer-preload]').forEach((modal) => {
            const state = prepare(modal);
            if (state.scheduled) return;
            state.scheduled = true;
            const load = () => {
                if (!state.owner.isConnected) return;
                // Preload only the normal email entry. Other modes load on intent so
                // opening a ticket does not mount editors or trigger validation.
                state.preload().catch(() => {});
            };
            if (typeof window.requestIdleCallback === 'function') {
                window.requestIdleCallback(load, { timeout: 2000 });
            } else {
                window.setTimeout(load, 250);
            }
        });
    }
    if (document.readyState === 'complete') schedule();
    else window.addEventListener('load', schedule, { once: true });
    $(document).ajaxComplete((event, xhr, settings) => {
        if (settings?.dataType !== 'json' && settings?.dataType !== 'script') schedule();
    });
})();
