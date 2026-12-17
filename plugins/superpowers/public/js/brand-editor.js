(() => {
    'use strict';
    const editor = document.getElementById('sp-brand-editor');
    if (!editor) return;
    const form = editor.closest('form');
    const upload = editor.querySelector('#sp-upload');
    const error = editor.querySelector('#sp-image-error');
    const clear = editor.querySelector('#sp-clear-logo');
    const choose = editor.querySelector('#sp-choose');
    const fields = form.elements;
    const change = field => field.dispatchEvent(new Event('change', {bubbles: true}));
    form.addEventListener('sp-brand-saved', () => {
        fields.logo_action.value = 'keep';
        fields.logo_png.value = '';
    });
    function logo(value) {
        const image = new Image();
        image.onload = () => {
            if (editor.dataset.preview === image.src) editor.style.setProperty('--sp-preview-ratio', image.naturalWidth + ' / ' + image.naturalHeight);
        };
        image.src = value ? 'data:image/png;base64,' + value : editor.dataset.standard;
        editor.dataset.preview = image.src;
        editor.style.setProperty('--sp-preview-logo', 'url("' + image.src + '")');
    }
    logo(editor.dataset.logo);
    const drop = editor.querySelector('#sp-logo-drop');
    const toggle = editor.querySelector('#sp-link-toggle');
    const panel = editor.querySelector('#sp-link-panel');
    const url = editor.querySelector('#sp-logo-url');
    const load = editor.querySelector('#sp-import-logo');
    const linkError = editor.querySelector('#sp-url-error');
    const limit = 2097152;
    function showLink(open) {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        linkError.hidden = true;
        if (open) url.focus();
        else url.value = '';
    }
    toggle.onclick = () => showLink(panel.hidden);
    load.onclick = () => importLogo();
    url.onkeydown = event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            load.click();
        }
        if (event.key === 'Escape') {
            showLink(false);
            toggle.focus();
        }
    };
    const card = drop.closest('.sp-card');
    card.ondragover = event => {
        event.preventDefault();
        event.dataTransfer.dropEffect = choose.disabled ? 'none' : 'copy';
        if (!choose.disabled) drop.classList.add('sp-drag-over');
    };
    card.ondragleave = event => {
        if (!card.contains(event.relatedTarget)) drop.classList.remove('sp-drag-over');
    };
    card.ondrop = event => {
        event.preventDefault();
        drop.classList.remove('sp-drag-over');
        const files = event.dataTransfer.files;
        importLogo(files.length === 1 ? files[0] : null);
    };
    // Fetch once in the administrator's browser, never on the GLPI server or login page.
    async function download() {
        const source = new URL(url.value);
        if (source.protocol !== 'https:' || source.username || source.password) throw Error();
        const response = await fetch(source, {
            credentials: 'omit', referrerPolicy: 'no-referrer', redirect: 'error', signal: AbortSignal.timeout(12000),
        });
        if (!response.ok || !response.body) throw Error();
        const reader = response.body.getReader();
        let size = 0;
        const parts = [];
        while (true) {
            const {done, value} = await reader.read();
            if (done) break;
            size += value.byteLength;
            if (size > limit) {
                await reader.cancel();
                return null;
            }
            parts.push(value);
        }
        return new Blob(parts, {type: (response.headers.get('content-type') || '').split(';')[0].trim()});
    }
    choose.onclick = () => upload.click();
    clear.onclick = () => {
        showLink(false);
        fields.logo_action.value = 'remove';
        fields.logo_png.value = upload.value = '';
        error.hidden = true;
        logo('');
        change(fields.logo_action);
    };
    upload.onchange = () => {
        if (upload.files.length) importLogo(upload.files[0]);
    };
    async function importLogo(file) {
        if (choose.disabled) return;
        choose.disabled = clear.disabled = toggle.disabled = load.disabled = url.disabled = true;
        drop.setAttribute('aria-busy', 'true');
        error.hidden = linkError.hidden = true;
        let bitmap;
        try {
            if (file === undefined) file = await download();
            if (!file || !['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > limit) throw Error();
            bitmap = await createImageBitmap(file);
            const canvas = document.createElement('canvas');
            // Keep the public PNG small, including when a photograph is selected.
            let scale = Math.min(1, 512 / bitmap.width, 256 / bitmap.height);
            let png;
            do {
                canvas.width = Math.max(1, Math.round(bitmap.width * scale));
                canvas.height = Math.max(1, Math.round(bitmap.height * scale));
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                png = canvas.toDataURL('image/png').split(',')[1];
                scale *= .8;
            } while (png.length > 52000);
            fields.logo_png.value = png;
            fields.logo_action.value = 'replace';
            logo(png);
            showLink(false);
            change(fields.logo_action);
        } catch {
            if (file === undefined) linkError.hidden = false;
            else error.hidden = false;
        } finally {
            bitmap?.close();
            upload.value = '';
            drop.removeAttribute('aria-busy');
            choose.disabled = clear.disabled = toggle.disabled = load.disabled = url.disabled = false;
        }
    }

    function light(hex) {
        return hex.slice(1).match(/../g).reduce((sum, pair, i) => {
            const v = parseInt(pair, 16) / 255;
            return sum + [0.2126, 0.7152, 0.0722][i] * (v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4);
        }, 0);
    }
    function contrast(a, b) {
        const x = light(a), y = light(b);
        return (Math.max(x,y) + .05) / (Math.min(x,y) + .05);
    }
    // Read GLPI's actual core palette variables, restoring the current theme before paint.
    function palette(key, dark) {
        const root = document.documentElement;
        const old = root.dataset.glpiTheme;
        const mode = root.dataset.glpiThemeDark;
        const style = root.getAttribute('style');
        try {
            root.removeAttribute('style');
            root.dataset.glpiTheme = key === 'default' ? (dark === (mode === '1') ? old : dark ? 'auror_dark' : 'auror') : key;
            root.dataset.glpiThemeDark = dark ? '1' : '0';
            const css = getComputedStyle(root);
            const get = name => css.getPropertyValue('--' + name).trim();
            return {menu:get('glpi-mainmenu-bg'), text:get('glpi-mainmenu-fg'), primary:get('tblr-primary'),
                accent:get('tblr-primary'), background:get('tblr-body-bg'), ink:get('tblr-body-color'),
                surface:get('tblr-bg-surface') || (dark ? '#1d273b' : '#ffffff'), 'button-ink':get('tblr-primary-fg')};
        } finally {
            root.dataset.glpiTheme = old;
            root.dataset.glpiThemeDark = mode;
            if (style !== null) root.setAttribute('style', style);
        }
    }
    const switches = editor.querySelectorAll('[data-switch]');
    const groups = editor.querySelectorAll('.sp-brand-mode');
    function show(mode) {
        for (const button of switches) button.setAttribute('aria-pressed', String(button.dataset.switch === mode));
        for (const group of groups) group.hidden = group.dataset.mode !== mode;
    }
    for (const button of switches) button.onclick = () => show(button.dataset.switch);
    show(document.documentElement.dataset.glpiThemeDark === '1' ? 'dark' : 'light');
    function paint(node, values) {
        for (const [k,v] of Object.entries(values)) node.style.setProperty('--' + k, v);
    }
    for (const group of groups) {
        const colors = group.querySelector('.sp-paint');
        const demo = group.querySelector('.sp-brand-demo');
        const warning = group.querySelector('[role=alert]');
        const dark = group.dataset.mode === 'dark';
        const palettes = new Map();
        for (const radio of group.querySelectorAll('input[type=radio]')) {
            if (radio.value === 'custom') continue;
            const values = radio.dataset.preset
                ? {...palettes.get('default'), ...JSON.parse(radio.dataset.preset)}
                : palette(radio.value, dark);
            if (radio.dataset.preset) values['button-ink'] = light(values.primary) > .179 ? '#000000' : '#ffffff';
            palettes.set(radio.value, values);
            paint(radio.closest('label').querySelector('.sp-swatch'), values);
        }
        function refresh() {
            const key = group.querySelector(':checked').value;
            const custom = key === 'custom';
            colors.hidden = !custom;
            const values = {...palettes.get('default')};
            for (const hex of colors.querySelectorAll('[data-color]')) {
                hex.disabled = hex.previousElementSibling.disabled = !custom;
                values[hex.dataset.color] = hex.previousElementSibling.value;
            }
            values['button-ink'] = light(values.primary) > .179 ? '#000000' : '#ffffff';
            warning.hidden = !custom || (contrast(values.menu, values.text) >= 4.5 && contrast(values.menu, values.accent) >= 3
                && contrast(values.background, dark ? '#f4f6fa' : '#1e293b') >= 4.5);
            paint(group.querySelector('.sp-palette:has([value=custom]) .sp-swatch'), values);
            paint(demo, custom ? values : palettes.get(key));
        }
        group.addEventListener('input', ({target}) => {
            if (target.type === 'color') target.nextElementSibling.value = target.value;
            if (target.dataset.color && target.validity.valid) {
                target.previousElementSibling.value = target.value;
                change(target.previousElementSibling);
            }
            refresh();
        });
        group.addEventListener('change', refresh);
        refresh();
    }
    function shape() {
        for (const mark of editor.querySelectorAll('.sp-brand-demo b')) mark.dataset.shape = fields.shape.value;
    }
    shape();
    editor.addEventListener('input', shape);
    window.addEventListener('beforeunload', event => {
        if (choose.disabled || editor.querySelector('[data-color]:invalid')) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
})();
