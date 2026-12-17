// Shortcuts are references to the current user's GLPI menu, never stored URLs.
(() => {
  'use strict';
  const t = (en, de) => /^de(?:[-_]|$)/i.test(document.documentElement.lang) ? de : en;
  const root = window.CFG_GLPI?.root_doc || '';
  const defaults = ['tickets', 'knowledge', 'overview', 'help'];
  function element(tag, classes, text) {
    const node = document.createElement(tag);
    node.className = classes;
    if (text) node.textContent = text;
    return node;
  }

  // Same FNV-1a key as WorkspaceSettings::saveMenu. The key grants no access.
  function key(path) {
    if (path === '/front/ticket.php') return 'tickets';
    if (path === '/front/knowbaseitem.php') return 'knowledge';
    let id = 0xcbf29ce484222325n;
    for (const byte of new TextEncoder().encode(path)) {
      id = BigInt.asUintN(64, (id ^ BigInt(byte)) * 0x100000001b3n);
    }
    return 'm' + id.toString(16).padStart(16, '0');
  }

  function catalog(menu) {
    const entries = new Map();
    for (const group of menu.children) {
      const section = group.querySelector('.dropdown-header, .menu-label')?.textContent.trim() || 'GLPI';
      for (const link of group.querySelectorAll('a.dropdown-item[href]')) {
        const path = link.getAttribute('href');
        if (!path.startsWith(root + '/') || link.origin !== location.origin) continue;
        const id = key(path.slice(root.length));
        const label = link.textContent.trim().replace(/\s+/g, ' ');
        if (label && !entries.has(id)) entries.set(id, {label, section, link, icon: link.querySelector('i')?.className});
      }
    }
    const overview = element('a', 'nav-link');
    overview.href = root + '/front/central.php?ticketworkspace=overview';
    entries.set('overview', {section: 'GLPI', label: t('Overview', 'Übersicht'), icon: 'ti ti-dashboard', link: overview});
    const help = document.querySelector('.user-menu a:has(.ti-help)');
    if (help) entries.set('help', {section: 'GLPI', label: t('Help', 'Hilfe'), icon: 'ti ti-help', link: help});
    return entries;
  }

  function render(menu, entries, selection) {
    const bar = element('ul', 'navbar-nav sp-navigation');
    for (const id of selection) {
      const entry = entries.get(id);
      if (!entry) continue;
      const link = entry.link.cloneNode(false);
      link.removeAttribute('id');
      link.removeAttribute('accesskey');
      link.className = 'nav-link';
      if (link.pathname === location.pathname) link.setAttribute('aria-current', 'page');
      const icon = element('i', entry.icon || 'ti ti-link');
      icon.setAttribute('aria-hidden', 'true');
      link.append(icon, element('span', 'menu-label', entry.label));
      const item = element('li', 'nav-item');
      item.append(link);
      bar.append(item);
    }
    const more = element('li', 'nav-item');
    const open = element('button', 'nav-link');
    open.type = 'button';
    open.title = t('GLPI menu', 'GLPI-Menü');
    open.setAttribute('aria-label', open.title);
    open.append(element('i', 'ti ti-apps'));
    more.append(open);
    bar.append(more);
    const back = element('li', 'nav-item sp-back');
    const restore = element('button', 'nav-link');
    restore.type = 'button';
    restore.setAttribute('aria-label', 'Superpowers');
    restore.title = 'Superpowers';
    restore.append(element('i', 'ti ti-arrow-left'), element('span', 'menu-label', 'Superpowers'));
    back.append(restore);
    // Keep the entire native tree, event handlers, plugin entries and GLPI search intact.
    const fuzzy = menu.parentElement.querySelector('.trigger-fuzzy');
    function native(show) {
      menu.classList.toggle('sp-menu-hidden', !show);
      fuzzy?.classList.toggle('sp-menu-hidden', !show);
      bar.classList.toggle('sp-menu-hidden', show);
      if (show) menu.prepend(back);
      else back.remove();
    }
    open.onclick = () => { native(true); restore.focus(); };
    restore.onclick = () => { native(false); fit(); open.focus(); };
    const pins = [...bar.children].slice(0, -1);
    function fit() {
      if (!bar.clientWidth) return;
      for (const pin of pins) pin.hidden = false;
      if (!bar.closest('.topbar') || innerWidth < 1200) return;
      // All overflow items remain accessible through the native menu.
      const limit = bar.clientWidth - more.offsetWidth;
      let width = 0;
      for (const pin of pins) {
        width += pin.getBoundingClientRect().width;
        pin.hidden = width > limit + 1;
      }
    }
    const observer = new ResizeObserver(fit);
    observer.observe(menu.parentElement);
    menu.before(bar);
    native(false);
    fit();
    document.fonts?.ready.then(fit);
    return () => {
      observer.disconnect();
      native(true);
      back.remove();
      bar.remove();
    };
  }

  function init() {
    const meta = document.querySelector('meta[name=sp-shortcuts]');
    const editor = document.querySelector('#sp-menu-editor');
    const menus = [...document.querySelectorAll('ul.navbar-nav[id^="menu_"]')];
    const catalogs = menus.map(catalog);
    let cleanup = [];
    const update = value => {
      if (!meta || !window.bootstrap?.Dropdown || !window.ResizeObserver) return;
      for (const dispose of cleanup) dispose();
      cleanup = [];
      const ids = value ? value.split(',') : defaults;
      for (const [i, menu] of menus.entries()) {
        if (catalogs[i].size > 1) cleanup.push(render(menu, catalogs[i], ids));
      }
    };
    update(meta?.content);
    document.documentElement.dataset.spNavReady = '1';
    if (editor && catalogs.length) {
      editor.closest('form').addEventListener('sp-menu-saved', e => update(e.detail || 'none'));
      editor.dispatchEvent(new CustomEvent('sp-menu-ready', {detail: catalogs[0], bubbles: true}));
    }
  }
  // GLPI normally inserts this script after the markup. Keep the ready-event
  // fallback for early inclusion and for the menu editor's event listener.
  if (document.readyState === 'loading' && !(document.querySelector('ul.navbar-nav[id^="menu_"]') && window.bootstrap?.Dropdown && !document.querySelector('#sp-menu-editor'))) {
    document.addEventListener('DOMContentLoaded', init, {once: true});
  } else if (document.querySelector('#sp-menu-editor')) setTimeout(init, 0);
  else init();
})();
