// Shared horizontal navigation. Only collapse the context bar once all its actions have a home.
(() => {
  'use strict';
  const root = window.CFG_GLPI?.root_doc || '';
  const front = root + '/front/';
  const german = /^de(?:[-_]|$)/i.test(document.documentElement.lang);
  const t = (en, de) => german ? de : en;
  const alphabet = new Intl.Collator(document.documentElement.lang || undefined);

  function element(tag, classes, text) {
    const node = document.createElement(tag);
    node.className = classes;
    if (text) node.textContent = text;
    return node;
  }

  function globalSearch(form) {
    const search = element('div', 'dropdown');
    const toggle = element('button', 'btn btn-sm btn-icon sp-global-toggle');
    toggle.type = 'button';
    toggle.title = t('Global search', 'Globale Suche');
    toggle.setAttribute('aria-label', toggle.title);
    toggle.setAttribute('aria-expanded', 'false');
    toggle.dataset.bsToggle = 'dropdown';
    toggle.dataset.bsAutoClose = 'outside';
    toggle.append(element('i', 'ti ti-search'));
    const panel = element('div', 'dropdown-menu dropdown-menu-end sp-global-panel p-2');
    panel.append(form);
    search.append(toggle, panel);
    toggle.addEventListener('shown.bs.dropdown', () => form.querySelector('input[name="globalsearch"]').focus());
    return search;
  }

  function primaryAction(links, config) {
    const section = location.pathname.replace('.form.php', '.php');
    const labels = new Map([
      ['ticket', t('New ticket', 'Neues Ticket')], ['knowbaseitem', t('New article', 'Neuer Artikel')],
      ['problem', t('New problem', 'Neues Problem')], ['change', t('New change', 'Neue Änderung')],
      ['computer', t('New computer', 'Neuer Computer')],
    ]);
    const key = [...labels.keys()].find(name => section === front + name + '.php');
    if (!key || (key === 'ticket' && config.content !== 'create')) return;
    const url = key === 'computer' ? 'setup.templates.php?itemtype=Computer&add=1' : key + '.form.php';
    const native = links.find(a => a.getAttribute('href') === front + url && a.matches('.btn-primary, .sp-new'));
    if (!native) return;
    const label = labels.get(key);
    const link = element('a', 'btn btn-sm btn-primary sp-new');
    link.href = native.href;
    native.parentElement.hidden = true;
    link.title = label;
    link.setAttribute('aria-label', label);
    link.append(element('i', 'ti ti-plus'), element('strong', '', label));
    return link;
  }

  function shortcut(link, classes, label) {
    const item = element('a', classes + ' sp-header-link');
    item.href = link.href;
    const text = label || link.querySelector('.visually-hidden')?.textContent.trim() || link.textContent.trim();
    item.append(link.querySelector('i')?.cloneNode() || '', element('span', '', text));
    return item;
  }

  function addTicketLinks(menu, links) {
    for (const link of links) {
      if ([...menu.querySelectorAll('a[href]')].some(a => a.href === link.href)) continue;
      const item = shortcut(link, 'dropdown-item');
      const next = [...menu.children].find(node => !node.matches('.dropdown-menu')
        && alphabet.compare(item.textContent, node.textContent.trim()) < 0);
      menu.insertBefore(item, next || null);
    }
  }

  function placeActions(bar, links) {
    const path = location.pathname;
    const ticket = path === front + 'ticket.php';
    const details = path === front + 'ticket.form.php';
    const article = path === front + 'knowbaseitem.form.php';
    const knowledge = article || path === front + 'knowbaseitem.php';
    const known = ticket || details ? ['tickettemplate.php', 'ticket.form.php?showglobalkanban=1']
      : knowledge ? ['knowbaseitem.form.php', 'knowbaseitem.php?list=1'] : [];
    if (!links.length || links.some(a => !known.some(url => a.getAttribute('href') === front + url))) return;
    const selector = ticket ? '.search-display-data .sp-tools' : details ? '.sp-options:not([hidden])'
      : article ? 'main .navigationheader .card-header.main-header' : 'main .search-controls';
    const sync = () => {
      const target = document.querySelector(selector);
      bar.classList.toggle('sp-header-replaced', !!target);
      if (!target || target.dataset.spHeader) return;
      target.dataset.spHeader = '1';
      if (ticket) addTicketLinks(target, links);
      if (details) {
        // Ticket options rebuild their entries on every open.
        target.addEventListener('show.bs.dropdown', () => addTicketLinks(target.querySelector('.dropdown-menu'), links));
      }
      if (knowledge) {
        const group = element('div', 'sp-article-links');
        for (const link of links) {
          const create = link.pathname === front + 'knowbaseitem.form.php';
          group.append(shortcut(link, 'btn btn-sm ' + (create ? 'btn-primary' : 'btn-outline-secondary'),
            create ? t('New article', 'Neuer Artikel') : null));
        }
        target.prepend(group);
      }
    };
    sync();
    const host = document.querySelector('.search_page > [data-glpi-search-container] .search-display-data') || document.querySelector('main');
    if (!host) return;
    // Observe AJAX replacements, not every edit in the article or ticket body.
    const targets = '.sp-options, .sp-tools, .search-controls, .navigationheader';
    const affectsActions = node => node.nodeType === 1 && (node.matches(targets) || node.querySelector(targets));
    const observer = new MutationObserver(records => {
      if (records.some(record => record.type === 'attributes' ? record.target.matches('.sp-options')
        : [...record.addedNodes, ...record.removedNodes].some(affectsActions))) sync();
    });
    const options = {childList: true, subtree: true};
    if (details) options.attributeFilter = ['hidden'];
    observer.observe(host, options);
  }

  function init() {
    const config = document.querySelector('meta[name="superpowers-header"]');
    const top = document.querySelector('.page > .topbar > .header-container');
    const nav = top?.querySelector(':scope > .navbar-collapse');
    const bar = document.querySelector('.page > .secondary-bar');
    const row = bar?.querySelector(':scope > .container-fluid');
    if (!config || !nav || !row || !window.bootstrap?.Dropdown || top.querySelector('.sp-header-actions')) return;
    const form = row.querySelector('form[role="search"]:has(input[name="globalsearch"])');
    const actions = row.querySelector(':scope > ul.navbar-nav');
    const links = [...(actions?.querySelectorAll(':scope > li > a:only-child') || [])];
    const shortcuts = element('div', 'sp-header-actions');
    const action = primaryAction(links, config);
    if (action) shortcuts.append(action);
    if (form) shortcuts.append(globalSearch(form));
    nav.after(shortcuts);
    const current = location.pathname.replace(/\.form\.php$/, '.php');
    for (const link of nav.querySelectorAll('.sp-navigation > li > a[href]')) {
      if (link.pathname === current) link.setAttribute('aria-current', 'page');
    }
    if (!row.querySelector(':scope > nav .breadcrumb') || row.children.length !== 1 + Number(!!actions) + Number(!!form)
      || (actions && actions.children.length !== links.length)) return;
    const remaining = links.filter(a => !a.parentElement.hidden);
    if (!remaining.length) {
      if (['central.php', 'ticket.php', 'ticket.form.php', 'knowbaseitem.php', 'knowbaseitem.form.php'].some(s => location.pathname === front + s)
        || location.pathname === root + '/plugins/superpowers/front/config.php') bar.classList.add('sp-header-replaced');
      return;
    }
    placeActions(bar, remaining);
  }

  // GLPI normally inserts this script after the markup. Keep the ready-event
  // fallback for early inclusion and for the menu editor's event listener.
  if (document.readyState === 'loading' && !(document.querySelector('.page > .secondary-bar') && window.bootstrap?.Dropdown && !document.querySelector('#sp-menu-editor'))) {
    document.addEventListener('DOMContentLoaded', init, {once: true});
  } else init();
})();
