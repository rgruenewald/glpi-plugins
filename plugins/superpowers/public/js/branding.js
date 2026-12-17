(() => {
    'use strict';
    const meta = document.querySelector('meta[name="sp-branding"]');
    if (!meta) return;
    const root = document.documentElement;
    const theme = root.dataset.glpiTheme;
    const original = new Map();
    let generation = 0;
    function set(key, value) {
        if (!original.has(key)) original.set(key, root.style.getPropertyValue(key));
        root.style.setProperty(key, value);
    }
    function apply(data) {
        const current = ++generation;
        for (const [key, value] of original) root.style.setProperty(key, value);
        root.dataset.glpiTheme = theme;
        delete root.dataset.spLogo;
        delete root.dataset.spShape;
        delete root.dataset.spColors;
        if (!data.shape) return;
        if (data.image) {
            const image = new Image();
            image.onload = () => {
                if (generation === current) set('--sp-logo-ratio', image.naturalWidth + ' / ' + image.naturalHeight);
            };
            image.src = 'data:image/png;base64,' + data.image;
            set('--sp-logo', 'url(' + image.src + ')');
            root.dataset.spLogo = '1';
        }
        if (data.image || data.shape !== 'rectangle') root.dataset.spShape = data.shape;
        if (root.dataset.highContrast === '1' || matchMedia('(forced-colors: active)').matches) return;
        const mode = root.dataset.glpiThemeDark === '1' ? 'dark' : 'light';
        const palette = data[mode];
        if (!palette || palette === 'default') return;
        if (palette !== 'custom') {
            root.dataset.glpiTheme = palette;
            return;
        }
        const {menu, text, primary, accent, background} = data[mode + '_colors'];
        const rgb = color => color.slice(1).match(/../g).map(hex => parseInt(hex, 16));
        const luminance = rgb(primary).reduce((sum, byte, i) => {
            const v = byte / 255;
            return sum + [0.2126, 0.7152, 0.0722][i] * (v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4);
        }, 0);
        const vars = {
            'glpi-mainmenu-bg': menu, 'glpi-mainmenu-fg': text, 'glpi-mainmenu-fg-muted': text + 'cc',
            'glpi-mainmenu-active-bg': accent, 'glpi-helpdesk-header': menu,
            'tblr-primary': primary, 'tblr-primary-rgb': rgb(primary).join(','),
            'tblr-primary-fg': luminance > .179 ? '#000' : '#fff',
            'tblr-body-bg': background, 'tblr-body-bg-rgb': rgb(background).join(','), 'sp-accent': accent,
        };
        for (const [key, value] of Object.entries(vars)) set('--' + key, value);
        root.dataset.spColors = 'custom';
    }
    apply(JSON.parse(meta.content));
    root.dataset.spBrandReady = '1';
    document.addEventListener('sp-brand-saved', event => apply(event.detail));
})();
