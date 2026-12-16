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
});
