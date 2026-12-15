(() => {
    'use strict';

    function init() {
        const settings = document.getElementById('ticketmailer-settings');
        if (!settings) return;

        // Read the controls directly so Select2 changes and reverted edits count correctly.
        const forms = Array.from(settings.querySelectorAll('form'));
        function changed(form) {
            if ((form.id || '').startsWith('creation-')) {
                return Array.from(form.querySelectorAll('option')).some(option => option.selected !== option.defaultSelected);
            }
            const template = form.elements.namedItem('notificationtemplates_id');
            if (template) return (template.value || '0') !== form.dataset.template;
            return Array.from(form.querySelectorAll('input[type="checkbox"]'))
                .some(input => input.checked !== input.defaultChecked);
        }

        let submission = null;
        settings.addEventListener('submit', event => {
            if (forms.some(form => form !== event.target && changed(form))
                && !window.confirm(settings.dataset.discard)) {
                event.preventDefault();
                return;
            }
            submission = event;
        });
        window.addEventListener('pageshow', () => { submission = null; });
        window.addEventListener('beforeunload', event => {
            if (submission && !submission.defaultPrevented) return;
            if (!forms.some(changed)) return;
            event.preventDefault();
            event.returnValue = true;
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
