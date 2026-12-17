(() => {
    'use strict';
    const de = /^de/i.test(document.documentElement.lang);
    const t = (en, german) => de ? german : en;
    const pending = new Map();
    const failed = new Map();
    let busy = false;
    let reloadLayout = false;
    let timer;
    let manual = false;
    let savedGroups;
    let raw;
    const notice = document.createElement('div');
    notice.className = 'position-fixed bottom-0 end-0 m-2 p-3 rounded shadow text-break';
    notice.style.cssText = 'z-index:1050;max-width:min(28rem,94vw)';
    notice.setAttribute('role', 'status');
    notice.id = 'sp-save-status';
    notice.hidden = true;


    function updateStatus() {
        clearTimeout(timer);
        notice.hidden = false;
        notice.classList.remove('bg-danger','bg-success','text-white','bg-warning','text-dark');
        if (failed.size) {
            const [key, job] = failed.entries().next().value;
            notice.classList.add('bg-danger','text-white');
            notice.textContent = job.error || t('Save failed.', 'Speichern fehlgeschlagen.');
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.className = 'btn btn-sm ms-2';
            retry.textContent = t('Retry', 'Erneut versuchen');
            retry.onclick = () => {
                if (job.row) {
                    const reset = job.row.querySelector('[name$="[inherit]"]');
                    if (reset && job.data.has(reset.name)) reset.disabled = false;
                }
                schedule(job.form, key, job.row);
            };
            notice.append(retry);
        } else if (busy || pending.size || (raw && raw.value !== savedGroups)) {
            notice.classList.add('bg-warning','text-dark');
            notice.textContent = busy || pending.size ? t('Saving…', 'Wird gespeichert …')
                : manual ? t('Save JSON separately.', 'JSON separat speichern.')
                    : t('Complete the search group.', 'Suchgruppe vervollständigen.');
        } else {
            notice.classList.add('bg-success','text-white');
            notice.textContent = t('✓ Saved', '✓ Gespeichert');
            timer = setTimeout(() => { notice.hidden = true; }, 2100);
        }
    }

    function count(panel) {
        if (!panel) return;
        const checks = panel.querySelectorAll('input[type=checkbox]');
        panel.querySelector('[data-profile-count]').textContent = [...checks].filter(c => c.checked).length + ' / ' + checks.length;
    }

    function preparePreferences(form) {
        form.querySelector('[data-fallback]')?.remove();
        form.querySelectorAll('[data-superpowers-reset]').forEach(button => { button.hidden = false; });
    }

    // Serialize writes, including those from independent forms. Never submit the raw
    // editor as a side effect of changing a switch or another profile selection.
    function schedule(form, key = form, row = null) {
        const data = new FormData(form);
        if (key === raw) {
            if (!raw.reportValidity() || !form.reportValidity() || !data.has('searches')) return;
        } else {
            data.delete('searches');
        }
        if (row) {
            const names = new Set([...row.querySelectorAll('[name]')].map(input => input.name));
            for (const name of [...data.keys()]) if (name.startsWith('prefs[') && !names.has(name)) data.delete(name);
            form.inert = true;
        }
        data.set('inline_save', '1');
        failed.delete(key);
        pending.set(key, {form, data, row});
        form.dataset.saving = 'true';
        updateStatus();
        if (!busy) void flush();
    }

    async function flush() {
        busy = true;
        while (pending.size) {
            const [key, job] = pending.entries().next().value;
            const {form, data, row} = job;
            pending.delete(key);
            const settings = document.getElementById('superpowers-settings');
            if (settings?.dataset.revision && !form.action.includes('config.form.php')) {
                data.set('revision', settings.dataset.revision);
            }
            const original = form.elements.original_default;
            if (original) data.set('original_default', original.value);
            try {
                const response = await fetch(form.action, {method: 'POST', body: data, redirect: 'error'});
                if (!response.ok) throw new Error();
                const result = await response.json();
                if (result.saved !== true) {
                    job.error = result.message;
                    throw new Error();
                }
                if (result.branding && !pending.has(key)) {
                    form.dispatchEvent(new CustomEvent('sp-brand-saved', {detail: result.branding, bubbles: true}));
                }
                if (data.has('menu_items') && !pending.has(key)) {
                    form.dispatchEvent(new CustomEvent('sp-menu-saved', {detail: data.get('menu_items')}));
                }
                if (result.revision) settings.dataset.revision = result.revision;
                if (original && typeof result.original === 'string') original.value = result.original;
                if (key === raw) {
                    savedGroups = data.get('searches');
                    if (raw.value === savedGroups) manual = false;
                }
                if (row) {
                    const next = new DOMParser().parseFromString(result.preferences, 'text/html').querySelector('[data-sp-preferences]');
                    if (!next) throw new Error();
                    preparePreferences(next);
                    next.querySelectorAll('tr[inert]').forEach(other => { other.inert = false; });
                    form.replaceWith(next);
                    next.elements.namedItem(row.querySelector('input[type=checkbox]').name)?.focus({preventScroll:true});
                }
                if (data.has('save_template_assignment')) {
                    document.querySelectorAll('[data-effective]').forEach(node => { node.textContent = node.dataset.effective; });
                }
                form.querySelector('[id^="sp-error-"]')?.remove();
                if (result.state) {
                    const badge = document.querySelector('[data-state]');
                    badge.className = 'badge bg-' + result.color + '-lt';
                    badge.firstElementChild.textContent = result.state;
                    const issue = document.querySelector('[data-issue]');
                    if (issue) {
                        issue.hidden = !result.issue;
                        issue.textContent = result.issue;
                    }
                }
            } catch {
                if (row) {
                    row.querySelector('[name$="[inherit]"]')?.setAttribute('disabled', '');
                    // A successful save replaces the entire form. Keep this edit
                    // recoverable before another entity can trigger a replacement.
                    form.querySelectorAll('tbody tr').forEach(other => { other.inert = other !== row; });
                }
                if (!pending.has(key)) failed.set(key, job);
            } finally {
                if (row) form.inert = false;
                if (![...pending.values()].some(entry => entry.form === form)) delete form.dataset.saving;
            }
        }
        busy = false;
        updateStatus();
        if (reloadLayout && !guarded()) window.location.reload();
    }

    function changed(event) {
        const input = event.target;
        const form = input.form;
        if (!form?.matches('[data-autosave]') || !input.name || input === raw) return;
        if (input.name === 'page_layout' || input.name === 'header_mode' || input.name === 'menu_source') reloadLayout = true;
        count(input.closest('.sp-profiles'));
        schedule(form, form, form.hasAttribute('data-sp-preferences') ? input.closest('tr') : null);
    }
    // Select2 fires jQuery change events, including changes with no native event.
    if (window.jQuery) window.jQuery(document).on('change', changed);
    else document.addEventListener('change', changed);
    document.addEventListener('submit', event => {
        if (!event.target.matches('[data-autosave]')) return;
        event.preventDefault();
    });
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-superpowers-reset]');
        if (!button) return;
        const row = button.closest('tr');
        row.querySelector('[name$="[inherit]"]').disabled = false;
        schedule(button.form, button.form, row);
    });
    function guarded() {
        return busy || pending.size || failed.size || (raw && raw.value !== savedGroups);
    }
    window.addEventListener('beforeunload', event => {
        if (guarded()) {
            event.preventDefault();
            event.returnValue = true;
        }
    });
    document.addEventListener('hide.bs.tab', event => {
        if (guarded() && document.querySelector('[data-sp-preferences]')) event.preventDefault();
    });
    function init() {
        raw = document.getElementById('sp-searches');
        const saveJson = document.querySelector('[data-save-json]');
        document.body.append(notice);
        document.querySelectorAll('#superpowers-settings [data-fallback]').forEach(el => { el.style.setProperty('display', 'none', 'important'); });
        document.querySelectorAll('.sp-profiles').forEach(count);
        if (raw) {
            savedGroups = raw.value;
            saveJson.hidden = false;
            saveJson.onclick = () => schedule(raw.form, raw);
            raw.addEventListener('input', () => { manual = raw.value !== savedGroups; updateStatus(); });
            raw.addEventListener('change', updateStatus);
            raw.addEventListener('sp-group-commit', () => {
                if (!manual && !raw.form.querySelector('#sp-groups :invalid')) schedule(raw.form, raw);
                else updateStatus();
            });
        }
        if (!document.getElementById('superpowers-settings')) {
            // GLPI inserts preference tabs asynchronously.
            const prepare = () => document.querySelectorAll('[data-sp-preferences]:has([data-fallback])').forEach(preparePreferences);
            prepare();
            new MutationObserver(prepare).observe(document.body, {subtree:true, childList:true});
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
