// Enhance the native GLPI forms without changing their submission contracts.
(() => {
    'use strict';

    function statusPicker(panel, template) {
        const footer = panel.querySelector('.ticketmailer-actions, .ticketmailer-note-actions');
        if (!footer || !template) return;
        const fields = {
            assigned: footer.querySelector('[name=set_assigned]'),
            waiting: footer.querySelector('[name=set_waiting], input[type=checkbox][name=pending]'),
            solved: footer.querySelector('[name=set_solved], [name=_ticketmailer_set_solved]'),
        };
        if (!fields.waiting && !fields.solved && !fields.assigned) return;
        const picker = template.content.firstElementChild.cloneNode(true);
        const select = picker.querySelector('select');
        for (const [value, field] of Object.entries(fields)) {
            if (!field) {
                select.querySelector('[value=' + value + ']')?.remove();
                continue;
            }
            const label = field.closest('label');
            (label.closest('[data-bs-toggle=tooltip]') || label).classList.add('ticketmailer-status-source');
            if (field.checked) select.value = value;
            field.addEventListener('change', () => {
                if (field.checked) select.value = value;
                else if (select.value === value) select.value = '';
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
        footer.querySelector('[type=submit], [name=add]').before(picker);
    }

    function replyAction(form) {
        const action = form.elements.reply_action;
        if (!action) return;
        const button = form.querySelector('.ticketmailer-actions button[type=submit]');
        const original = Array.from(button.childNodes);
        const status = form.querySelector('.ticketmailer-status select');
        const hint = form.querySelector('[data-save-hint-output]');
        let explicit = false;
        status?.addEventListener('change', () => { explicit = true; });
        const sync = () => {
            if (form.dataset.ticketmailerSending) return;
            const empty = ['to', 'cc', 'bcc'].every(key => form.elements['recipients_' + key]?.value === '')
                && !Array.from(form.querySelectorAll('.ticketmailer-recipient-input')).some(input => input.value.trim());
            action.value = empty ? 'save' : 'send';
            hint.textContent = empty ? action.dataset.saveHint : '';
            if (empty) button.textContent = action.dataset.saveLabel;
            else button.replaceChildren(...original);
            if (!explicit && status && action.dataset.defaultWaiting === '1') {
                status.value = empty ? '' : 'waiting';
                form.elements.set_waiting.checked = !empty;
            }
        };
        form.addEventListener('ticketmailer:recipients', sync);
        form.addEventListener('input', event => {
            if (event.target.matches('.ticketmailer-recipient-input')) sync();
        });
        sync();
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
        const form = delivery.querySelector('.ticketmailer-compose');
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
        const tools = form.querySelector('.ticketmailer-compose-tools');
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
                if (!event.target.closest('.ticketmailer-compose-tools > details')) closeMenu();
            });
            // Focus inside TinyMCE's iframe does not bubble to the outer form.
            const editor = form.querySelector('.ticketmailer-editor');
            editor?.addEventListener('focusin', closeMenu);
            const bindFrame = frame => frame.contentWindow?.addEventListener('focus', closeMenu);
            editor?.querySelectorAll('iframe.tox-edit-area__iframe').forEach(bindFrame);
            editor?.addEventListener('load', event => {
                if (event.target.matches('iframe.tox-edit-area__iframe')) bindFrame(event.target);
            }, true);
        }
        attachments(form);
        const template = form.querySelector('[data-status-template]');
        const dock = delivery.closest('.ticketmailer-dock');
        for (const panel of delivery.querySelectorAll('[data-ticketmailer-panel]')) {
            statusPicker(panel, template);
            const add = panel.querySelector('.ticketmailer-note-actions [name=add]');
            if (add) {
                add.textContent = delivery.dataset.addNote;
                add.closest('.ticketmailer-note-actions').classList.remove('mx-n3', 'mb-n3');
            }
            const cancel = panel.querySelector('.ticketmailer-actions [data-ticketmailer-dock-cancel], .ticketmailer-actions [data-bs-dismiss="modal"], .ticketmailer-note-cancel');
            if ((dock || delivery.closest('.modal')) && cancel) cancel.textContent = delivery.dataset.hideLabel;
        }
        replyAction(form);
        const error = form.querySelector('.ticketmailer-errors');
        if (error) {
            const missing = form.querySelector('[data-ticket-details] select[aria-required=true]:enabled:has(option[value="0"]:checked)');
            (missing || error).focus();
        }
        else if (!delivery.closest('.modal') && !document.querySelector('.ticketmailer-dock-switch [data-panel=draft]:focus') && !form.closest('[hidden]') && !matchMedia('(pointer: coarse)').matches) {
            const hasRecipients = ['to', 'cc', 'bcc'].some(name => form.elements['recipients_' + name].value);
            if (!hasRecipients) form.querySelector('.ticketmailer-recipient-input').focus({ preventScroll: true });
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
        const forms = [...delivery.querySelectorAll('[data-ticketmailer-panel] form')];
        // Capture user-editable fields only, never CSRF tokens, template selectors or editor internals.
        const values = () => forms.map(form => Array.from(form.querySelectorAll(
            '[name=subject], [name=sender_entity], [data-ticket-details] select, [name^=recipients_], .ticketmailer-recipient-input, ' +
            '[name=new_conversation], [name=include_history], [name^=history_attachments], ' +
            '[name^=attachments], [name^=inline_images], [name^=_filename], .ticketmailer-status select'
        ), field => field.type === 'checkbox' ? field.checked : field.value));
        const baseline = JSON.stringify(values());
        const editors = () => (window.tinymce?.editors || window.tinymce?.get() || [])
            .filter(editor => delivery.contains(editor.getElement()));
        const dirty = () => baseline !== JSON.stringify(values()) || editors().some(editor => editor.isDirty());
        if (discard && delivery.closest('.ticketmailer-dock')) {
            discard.hidden = false;
            discard.addEventListener('click', () => {
                if (dirty() && !window.confirm(delivery.dataset.discardConfirm)) return;
                delivery.dispatchEvent(new CustomEvent('ticketmailer:discard', { bubbles: true }));
            });
        }
        delivery.ticketmailerDirty = dirty;
    }

    let submission;
    document.addEventListener('submit', event => {
        if (event.target.closest('[data-ticketmailer-delivery]')) submission = event;
    }, true);
    window.addEventListener('pageshow', () => { submission = null; });
    window.addEventListener('beforeunload', event => {
        if (submission && !submission.defaultPrevented) return;
        if (![...document.querySelectorAll('[data-ticketmailer-delivery]')].some(item => item.ticketmailerDirty?.())) return;
        event.preventDefault();
        event.returnValue = true;
    });
    function mount(event) {
        event.target.querySelectorAll('[data-ticketmailer-delivery]').forEach(init);
    }
    document.addEventListener('DOMContentLoaded', mount);
    document.addEventListener('ticketmailer:compose-mounted', mount);
})();
