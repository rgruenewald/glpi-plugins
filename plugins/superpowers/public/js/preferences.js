// GLPI loads the preferences tab asynchronously. Stage changes in the form only.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-superpowers-reset]');
    if (!button) {
        return;
    }
    const row = button.closest('tr');
    const marker = row.querySelector('input[name$="[inherit]"]');
    const pending = marker.disabled;
    marker.disabled = !pending;
    row.querySelectorAll('input[type="checkbox"]').forEach((input) => {
        input.disabled = pending;
    });
    row.querySelector('[role="status"] span').hidden = !pending;
    button.children[0].hidden = pending;
    button.children[1].hidden = !pending;
    markPreferences(button.form);
});

function markPreferences(form) {
    const pending = form.querySelector('[name$="[inherit]"]:enabled');
    const changed = [...form.querySelectorAll('input[type="checkbox"]')]
        .some(input => input.checked !== input.defaultChecked);
    form.querySelector('[data-unsaved]').hidden = !pending && !changed;
}

document.addEventListener('change', event => {
    const form = event.target.closest('[data-sp-preferences]');
    if (form) markPreferences(form);
});
// GLPI switches preference tabs without a page unload.
document.addEventListener('hide.bs.tab', event => {
    const pane = document.getElementById(event.target.dataset.bsTarget?.slice(1));
    const form = pane?.querySelector('[data-sp-preferences]');
    if (!form || form.querySelector('[data-unsaved]').hidden) return;
    if (!window.confirm(form.dataset.discard)) {
        event.preventDefault();
        return;
    }
    event.target.addEventListener('hidden.bs.tab', () => {
        form.querySelectorAll('[name$="[inherit]"]:enabled').forEach(marker => {
            marker.closest('tr').querySelector('[data-superpowers-reset]').click();
        });
        form.reset();
        markPreferences(form);
    }, { once: true });
});
let preferenceSubmission;
document.addEventListener('submit', event => {
    if (event.target.matches('[data-sp-preferences]')) preferenceSubmission = event;
});
window.addEventListener('pageshow', () => { preferenceSubmission = null; });
window.addEventListener('beforeunload', event => {
    if (preferenceSubmission && !preferenceSubmission.defaultPrevented) return;
    if (document.querySelector('[data-sp-preferences] [data-unsaved]:not([hidden])')) {
        event.preventDefault();
        event.returnValue = true;
    }
});
