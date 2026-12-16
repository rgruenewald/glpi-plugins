// Einheitliche Navigation für Agenten, unabhängig von der aktuellen GLPI-Seite.
(() => {
  'use strict';

  const german = /^de(?:[-_]|$)/i.test(document.documentElement.lang);
  const t = (en, de) => german ? de : en;
  function element(tag, className, text) {
    const node = document.createElement(tag);
    node.className = className;
    if (text) node.textContent = text;
    return node;
  }

  function simplifyNavigation() {
    if (!window.bootstrap?.Dropdown) return;
    const root = window.CFG_GLPI?.root_doc || '';
    for (const menu of document.querySelectorAll('ul.navbar-nav[id^="menu_"]')) {
      const ticket = menu.querySelector('a[href="' + root + '/front/ticket.php"]');
      // Bei abweichendem Plugin-Markup keine zusätzlichen Aktionen verlieren.
      if (!ticket || menu.querySelector('a:not(.dropdown-item), .dropdown-menu :is(button, form)')) continue;
      const kb = menu.querySelector('a[href="' + root + '/front/knowbaseitem.php"]');
      const help = document.querySelector('.user-menu a:has(.ti-help)');
      const overview = element('a', 'nav-link');
      overview.href = root + '/front/central.php?ticketworkspace=overview';
      const shortcuts = [
        ['Tickets', ticket, 'ti-ticket'],
        [t('Knowledge base', 'Wissensdatenbank'), kb, 'ti-book'],
        [t('Overview', 'Übersicht'), overview, 'ti-dashboard'],
        [t('Help', 'Hilfe'), help?.cloneNode(false), 'ti-help'],
      ];
      const sections = element('div', 'dropdown-menu dropdown-menu-end sp-sections-list');
      for (const group of menu.children) {
        const heading = group.querySelector('.dropdown-header');
        const links = [...group.querySelectorAll('a.dropdown-item')].filter(a => a !== ticket && a !== kb);
        if (!links.length) continue;
        if (heading) sections.append(heading);
        sections.append(...links);
      }
      // Nur eine Navigationsleiste: die vorhandenen GLPI-Links bleiben erhalten.
      menu.replaceChildren();
      menu.classList.add('sp-navigation');
      for (const [label, link, icon] of shortcuts) {
        if (!link) continue;
        link.className = 'nav-link';
        if (link.pathname === location.pathname) link.setAttribute('aria-current', 'page');
        const symbol = element('i', 'ti ' + icon);
        symbol.setAttribute('aria-hidden', 'true');
        link.replaceChildren(symbol, element('span', 'menu-label', label));
        const item = element('li', 'nav-item');
        item.append(link);
        menu.append(item);
      }
      const fuzzy = menu.parentElement.querySelector('.trigger-fuzzy');
      if (fuzzy) {
        if (sections.childElementCount) sections.append(element('div', 'dropdown-divider'));
        window.bootstrap?.Tooltip?.getInstance(fuzzy)?.dispose();
        fuzzy.removeAttribute('data-bs-toggle');
        fuzzy.className = 'dropdown-item trigger-fuzzy';
        fuzzy.title = t('Ctrl+Alt+G', 'Strg+Alt+G');
        const icon = element('i', 'ti ti-search');
        icon.setAttribute('aria-hidden', 'true');
        fuzzy.replaceChildren(icon, element('span', '', t('Search all sections', 'Alle Bereiche durchsuchen')));
        sections.append(fuzzy);
      }
      if (sections.childElementCount) {
        const item = element('li', 'nav-item dropdown sp-sections');
        const more = element('button', 'nav-link dropdown-toggle');
        more.type = 'button';
        more.dataset.bsToggle = 'dropdown';
        more.setAttribute('aria-expanded', 'false');
        const icon = element('i', 'ti ti-apps');
        icon.setAttribute('aria-hidden', 'true');
        more.append(icon, element('span', 'menu-label', t('More sections', 'Weitere Bereiche')));
        item.append(more, sections);
        menu.append(item);
      }
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', simplifyNavigation, {once: true});
  else simplifyNavigation();
})();
