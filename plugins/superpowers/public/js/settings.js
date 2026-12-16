(() => {
    'use strict';

    function init() {
        const settings = document.getElementById('superpowers-settings');
        if (!settings) return;
        const forms = [...settings.querySelectorAll('form')];
        // Read live controls: Select2 can change values without native events.
        const snapshot = form => JSON.stringify([...new FormData(form)]);
        const baseline = new Map(forms.map(form => [form, snapshot(form)]));
        const changed = form => snapshot(form) !== baseline.get(form);
        function refresh(form) {
            form.querySelector('[data-unsaved]').hidden = !changed(form);
        }
        function edited(event) {
            const form = event.target.form;
            if (!baseline.has(form)) return;
            const result = form.querySelector('[data-result]');
            result.className = '';
            result.textContent = '';
            refresh(form);
        }
        settings.addEventListener('input', edited);
        if (window.jQuery) window.jQuery(settings).on('change', edited);
        else settings.addEventListener('change', edited);

        let submission = null;
        let saving = false;
        settings.addEventListener('submit', async event => {
            if (event.defaultPrevented) return;
            const form = event.target;
            if (saving) {
                event.preventDefault();
                return;
            }
            // Keep the normal redirect, including the entity anchor, for the last save.
            if (!forms.some(other => other !== form && changed(other))) {
                submission = event;
                return;
            }
            event.preventDefault();
            const data = new FormData(form);
            const sent = snapshot(form);
            data.set('inline_save', '1');
            const result = form.querySelector('[data-result]');
            saving = true;
            settings.setAttribute('aria-busy', 'true');
            const buttons = settings.querySelectorAll('button[type=submit]');
            buttons.forEach(button => { button.disabled = true; });
            try {
                const response = await fetch(form.action, {method: 'POST', body: data, redirect: 'error'});
                if (!response.ok) throw new Error();
                const outcome = await response.json();
                if (outcome.saved === true) {
                    baseline.set(form, sent);
                    if (data.has('save_template_assignment')) {
                        settings.querySelectorAll('[data-effective]').forEach(node => {
                            node.textContent = node.dataset.effective;
                        });
                    }
                }
                result.className = outcome.saved ? 'fw-semibold' : 'alert alert-danger mb-0';
                result.textContent = outcome.message || settings.dataset.error;
            } catch {
                result.className = 'alert alert-danger mb-0';
                result.textContent = settings.dataset.error;
            } finally {
                saving = false;
                settings.removeAttribute('aria-busy');
                buttons.forEach(button => { button.disabled = false; });
                refresh(form);
            }
        });
        window.addEventListener('pageshow', () => {
            submission = null;
            forms.forEach(refresh);
        });
        window.addEventListener('beforeunload', event => {
            if (submission && !submission.defaultPrevented) return;
            if (!saving && !forms.some(changed)) return;
            event.preventDefault();
            event.returnValue = true;
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
