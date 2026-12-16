(() => {
    // One prepared form per ticket view. Never pre-mount editors or validate recipients.
    const requests = new WeakMap();
    const scheduled = new WeakSet();

    function preload(entry) {
        if (!requests.has(entry)) {
            const pending = new Promise((resolve, reject) => {
                $.ajax({ url: entry.dataset.composeUrl, dataType: 'html', global: false })
                    .done(resolve).fail(reject);
            }).catch(error => {
                requests.delete(entry);
                throw error;
            });
            requests.set(entry, pending);
        }
        return requests.get(entry);
    }

    async function mount(entry, state) {
        // Retry only the read-only form request, never a submission.
        const html = await preload(entry).catch(error => {
            if (!entry.isConnected || !state.body.isConnected) throw error;
            return preload(entry);
        });
        if (!entry.isConnected || !state.body.isConnected) return;
        requests.delete(entry);
        // Execute GLPI editor setup in the final host. The last click wins during loading.
        $(state.body).html(html);
        const delivery = state.body.querySelector('[data-ticketmailer-delivery]');
        if (!delivery?.querySelector('.ticketmailer-compose')) throw new Error('Compose form unavailable');
        delivery.dataset.initialMode = state.trigger.dataset.composeMode;
        state.body.dispatchEvent(new Event('ticketmailer:compose-mounted', { bubbles: true }));
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest?.('[data-ticketmailer-compose-target]');
        if (!trigger) return;
        const entry = document.getElementById(trigger.dataset.ticketmailerComposeTarget);
        if (!entry) return;
        event.preventDefault();
        const fallback = (source = trigger) => {
            const url = new URL(entry.dataset.composeUrl, document.baseURI);
            url.searchParams.set('initial_mode', source.dataset.composeMode);
            window.location.assign(url);
        };
        const open = new CustomEvent('ticketmailer:compose-open', {
            bubbles: true, cancelable: true, detail: { trigger, mount, fallback },
        });
        if (entry.dispatchEvent(open)) fallback();
    });

    function schedule() {
        if (document.readyState !== 'complete') return;
        document.querySelectorAll('[data-ticketmailer-entry]').forEach(entry => {
            if (scheduled.has(entry)) return;
            scheduled.add(entry);
            const load = () => {
                if (entry.isConnected) preload(entry).catch(() => {});
            };
            if (window.requestIdleCallback) window.requestIdleCallback(load, { timeout: 2000 });
            else window.setTimeout(load, 250);
        });
    }
    if (document.readyState === 'complete') schedule();
    else window.addEventListener('load', schedule, { once: true });
    $(document).ajaxComplete((event, xhr, settings) => {
        if (settings?.dataType !== 'json' && settings?.dataType !== 'script') schedule();
    });
})();
