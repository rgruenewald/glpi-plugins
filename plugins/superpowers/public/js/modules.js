(() => {
    'use strict';
    const form = document.querySelector('#superpowers-settings form.sp-detail');
    if (!form) return;
    const picker = form.querySelector('#sp-landing');
    if (picker) {
        const trigger = picker.querySelector('summary');
        const close = () => {
            picker.open = false;
            trigger.focus({preventScroll: true});
        };
        picker.addEventListener('change', ({target}) => {
            if (target.name !== 'landing_id') return;
            const group = target.closest('details');
            const prefix = group === picker ? '' : group.querySelector('summary').textContent + ' · ';
            trigger.querySelector('strong').textContent = prefix + target.nextElementSibling.textContent;
        });
        picker.addEventListener('click', ({target}) => {
            if (target.name === 'landing_id') close();
        });
        picker.addEventListener('keydown', event => {
            if (event.key === 'Escape' && picker.open) close();
        });
    }
    for (const target of form.querySelectorAll('[data-depends]')) {
        const controls = form.querySelectorAll('[name="' + target.dataset.depends + '"]');
        const update = () => {
            target.hidden = !Array.from(controls).some(control => control.checked && ['1', 'tickets', 'custom'].includes(control.value));
            if (target.tagName === 'FIELDSET') target.disabled = target.hidden;
        };
        controls.forEach(control => control.addEventListener('change', update));
        update();
    }
})();
