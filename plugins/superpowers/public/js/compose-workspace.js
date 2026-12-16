// Enhance the native GLPI forms without changing their submission contracts.
(() => {
    'use strict';

    function statusPicker(panel, template) {
        const footer = panel.querySelector('.superpowers-actions, .superpowers-note-actions');
        if (!footer || !template) return;
        const fields = {
            assigned: footer.querySelector('[name=set_assigned]'),
            waiting: footer.querySelector('[name=set_waiting], input[type=checkbox][name=pending]'),
            solved: footer.querySelector('[name=set_solved], [name=_superpowers_set_solved]'),
        };

        const picker = template.content.firstElementChild.cloneNode(true);
        const select = picker.querySelector('select');
        const submit = footer.querySelector('[type=submit], [name=add]');
        const solution = footer.querySelector('[data-solution-help]');
        const updateAction = () => {
            if (!solution) return;
            const solved = select.value === 'solved';
            submit.querySelector('span').hidden = solved;
            submit.querySelector('[data-send-solved]').hidden = !solved;
            solution.hidden = !solved;
            if (solved) submit.setAttribute('aria-describedby', solution.id);
            else submit.removeAttribute('aria-describedby');
        };
        for (const [value, field] of Object.entries(fields)) {
            if (!field) {
                select.querySelector('[value=' + value + ']')?.remove();
                continue;
            }
            const label = field.closest('label');
            (label.closest('[data-bs-toggle=tooltip]') || label).classList.add('superpowers-status-source');
            if (field.checked) select.value = value;
            field.addEventListener('change', () => {
                if (field.checked) select.value = value;
                else if (select.value === value) select.value = '';
                updateAction();
            });
        }
        select.addEventListener('change', () => {
            const target = select.value;
            for (const [value, field] of Object.entries(fields)) {
                if (field && field.checked !== (target === value)) {
                    field.checked = target === value;
                    field.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
            select.value = target;
        });
        if (select.options.length === 1) select.replaceWith(select.options[0].textContent);
        submit.before(picker);
        updateAction();
    }

    function attachments(form) {
        const files = form.querySelector('[data-history-attachments]');
        if (files) {
            const count = () => {
                files.querySelector('[data-file-count]').textContent = files.querySelectorAll('input:checked').length;
            };
            files.addEventListener('change', count);
            count();
            const filter = files.querySelector('input[type=search]');
            filter?.addEventListener('keydown', event => {
                // Enter in this search field must not trigger the form's Send button.
                if (event.key === 'Enter') event.preventDefault();
            });
            let entries;
            filter?.addEventListener('input', event => {
                const query = event.target.value.trim().toLocaleLowerCase();
                entries ??= Array.from(files.querySelectorAll('li'), row => [row, row.textContent.toLocaleLowerCase()]);
                for (const [row, label] of entries) {
                    const hidden = !label.includes(query);
                    if (row.hidden !== hidden) row.hidden = hidden;
                }
            });
        }
        const preview = form.querySelector('[data-history-preview]');
        let pending;
        preview?.addEventListener('toggle', async () => {
            pending?.abort();
            if (!preview.open) return;
            pending = new AbortController();
            const output = preview.querySelector('[role=status]');
            output.textContent = '…';
            const url = new URL('forward_preview.php', new URL(form.dataset.uploadUrl, document.baseURI));
            url.searchParams.set('tickets_id', form.elements.tickets_id.value);
            try {
                const response = await fetch(url, { signal: pending.signal, cache: 'no-store' });
                if (!response.ok) throw new Error();
                output.textContent = (await response.json()).body_text;
            } catch (error) {
                if (error.name !== 'AbortError') output.textContent = output.dataset.error;
            }
        });
    }

    function init(delivery) {
        const form = delivery.querySelector('.superpowers-compose');
        if (!form || delivery.dataset.workspace) return;
        delivery.dataset.workspace = 'ready';
        for (const button of form.querySelectorAll('[data-show-recipient]')) {
            const row = form.querySelector('#' + CSS.escape(button.getAttribute('aria-controls')));
            if (!row || row.querySelector('input[type=hidden]').value || row.querySelector('input[type=text]').value) continue;
            row.hidden = true;
            button.hidden = false;
            button.addEventListener('click', event => {
                event.stopPropagation();
                row.hidden = false;
                button.hidden = true;
                row.querySelector('input[type=text]').focus();
            });
        }
        const tools = form.querySelector('.superpowers-compose-tools');
        if (tools) {
            tools.addEventListener('keydown', event => {
                if (event.key !== 'Escape' || event.defaultPrevented) return;
                const menu = tools.querySelector(':scope > details[open]');
                if (!menu) return;
                event.preventDefault();
                event.stopPropagation();
                menu.open = false;
                menu.querySelector('summary').focus();
            });
            const closeMenu = () => {
                const menu = tools.querySelector(':scope > details[open]');
                if (menu) menu.open = false;
            };
            delivery.addEventListener('pointerdown', event => {
                if (!event.target.closest('.superpowers-compose-tools > details')) closeMenu();
            });
            // Focus inside TinyMCE's iframe does not bubble to the outer form.
            const editor = form.querySelector('.superpowers-editor');
            editor?.addEventListener('focusin', closeMenu);
            const bindFrame = frame => frame.contentWindow?.addEventListener('focus', closeMenu);
            editor?.querySelectorAll('iframe.tox-edit-area__iframe').forEach(bindFrame);
            editor?.addEventListener('load', event => {
                if (event.target.matches('iframe.tox-edit-area__iframe')) bindFrame(event.target);
            }, true);
        }
        const missing = form.querySelector('[data-missing-recipient]');
        if (missing && delivery.closest('.superpowers-dock')) {
            form.addEventListener('submit', event => {
                // Include typed but not yet committed tokens. PHP validates their syntax.
                if ([...form.querySelectorAll('[name^=recipients_], .superpowers-recipient-input')]
                    .some(input => input.value.trim())) return;
                event.preventDefault();
                event.stopImmediatePropagation();
                missing.hidden = false;
                form.querySelector('.superpowers-recipient-input').focus();
            }, true);
            form.addEventListener('input', event => {
                if (event.target.matches('.superpowers-recipient-input')) missing.hidden = true;
            });
        }
        attachments(form);
        const template = form.querySelector('[data-status-template]');
        const dock = delivery.closest('.superpowers-dock');
        for (const panel of delivery.querySelectorAll('[data-superpowers-panel]')) {
            statusPicker(panel, template);
            const add = panel.querySelector('.superpowers-note-actions [name=add]');
            if (add) {
                add.textContent = delivery.dataset.addNote;
                add.closest('.superpowers-note-actions').classList.remove('mx-n3', 'mb-n3');
            }
            const cancel = panel.querySelector('.superpowers-actions [data-superpowers-dock-cancel], .superpowers-note-cancel');
            if (dock && cancel) cancel.textContent = delivery.dataset.hideLabel;
        }
        const error = form.querySelector('.superpowers-errors');
        if (error) {
            const missing = form.querySelector('[data-ticket-details] select[aria-required=true]:enabled:has(option[value="0"]:checked)');
            (missing || error).focus();
        }
        else if (!document.querySelector('.superpowers-dock-switch [data-panel=draft]:focus') && delivery.dataset.initialMode !== 'internal_note' && !form.closest('[hidden]') && !matchMedia('(pointer: coarse)').matches) {
            const hasRecipients = ['to', 'cc', 'bcc'].some(name => form.elements['recipients_' + name].value);
            if (!hasRecipients) form.querySelector('.superpowers-recipient-input').focus({ preventScroll: true });
            else {
                const editor = window.tinymce?.get(form.dataset.editorId);
                const focus = () => {
                    if (form.getClientRects().length && (!dock || document.activeElement === dock.querySelector('.btn-close'))) editor.focus();
                };
                if (editor?.initialized) focus();
                else editor?.once('init', focus);
            }
        }
        protectChanges(delivery);
    }

    function protectChanges(delivery) {
        const discard = delivery.querySelector('[data-discard]');
        const forms = [...delivery.querySelectorAll('[data-superpowers-panel] form')];
        // Capture user-editable fields only, never CSRF tokens, template selectors or editor internals.
        const values = form => Array.from(form.querySelectorAll(
            '[name=subject], [name=sender_entity], [data-ticket-details] select, [name^=recipients_], .superpowers-recipient-input, ' +
            '[name=new_conversation], [name=include_history], [name^=history_attachments], ' +
            '[name^=attachments], [name^=inline_images], [name^=_filename], .superpowers-status select'
        ), field => field.type === 'checkbox' ? field.checked : field.value);
        const baseline = forms.map(form => JSON.stringify(values(form)));
        const changed = (form, index) => form.querySelector('.superpowers-errors') !== null
            || baseline[index] !== JSON.stringify(values(form))
            || (window.tinymce?.editors || window.tinymce?.get() || [])
                .some(editor => form.contains(editor.getElement()) && editor.isDirty());
        if (discard && delivery.closest('.superpowers-dock')) {
            discard.hidden = false;
            const note = delivery.querySelector('.superpowers-note-actions');
            if (note) note.prepend(discard.cloneNode(true));
            delivery.addEventListener('click', event => {
                if (!event.target.closest('[data-discard]')) return;
                const count = forms.filter(changed).length;
                const message = count > 1 ? delivery.dataset.discardBoth : delivery.dataset.discardConfirm;
                if (count && !window.confirm(message)) return;
                delivery.dispatchEvent(new CustomEvent('superpowers:discard', { bubbles: true }));
            });
        }
        delivery.superpowersDirty = () => forms.some(changed);
    }

    let submission;
    document.addEventListener('submit', event => {
        if (event.target.closest('[data-superpowers-delivery]')) submission = event;
    }, true);
    window.addEventListener('pageshow', () => { submission = null; });
    window.addEventListener('beforeunload', event => {
        if (submission && !submission.defaultPrevented) return;
        if (![...document.querySelectorAll('[data-superpowers-delivery]')].some(item => item.superpowersDirty?.())) return;
        event.preventDefault();
        event.returnValue = true;
    });
    function mount(event) {
        event.target.querySelectorAll('[data-superpowers-delivery]').forEach(init);
    }
    document.addEventListener('DOMContentLoaded', mount);
    document.addEventListener('superpowers:compose-mounted', mount);
})();
