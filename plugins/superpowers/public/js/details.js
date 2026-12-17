// Ergänzt die native GLPI-Ticketansicht. Berechtigungen und Filter bleiben bei GLPI.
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

  function icon(name) {
    const node = element('i', 'ti ti-' + name);
    node.setAttribute('aria-hidden', 'true');
    return node;
  }

  function button(label, classes) {
    const control = element('button', classes, label);
    control.type = 'button';
    return control;
  }

  // Keep GLPI's tab handlers, form targets and access checks on the original controls.
  function ticketOptions() {
    const header = document.querySelector('#navigationheader');
    const tabs = document.querySelector('.card-tabs > #tabspanel');
    const main = tabs?.querySelector('[data-bs-target^="#tab-Ticket_main-"]');
    const content = tabs?.parentElement.querySelector(':scope > .tab-content');
    if (typeof window.bootstrap?.Dropdown !== 'function' || typeof window.bootstrap?.Tab !== 'function'
      || !header || !main || !content || header.querySelector('.sp-options')) return;
    const available = link => !link.closest('[hidden], .nav-item.d-none, .nav-link.d-none, .disabled, [aria-disabled=true], [disabled]');
    const name = link => (link.getAttribute('aria-label') || link.textContent).trim().replace(/\s+/g, ' ');
    const links = () => [...tabs.querySelectorAll('a, button')].filter(available);
    const supported = link => {
      if (!name(link) || link.dataset.bsToggle !== 'tab') return false;
      if (link.dataset.showAllTabs === 'true') return true;
      const target = link.dataset.bsTarget;
      return target?.startsWith('#') && content.contains(document.getElementById(target.slice(1)));
    };
    const canCompact = () => {
      const items = links();
      return items.includes(main) && items.length > 1 && items.every(supported);
    };
    if (!canCompact()) return;
    const wrapper = element('div', 'dropdown sp-options');
    const toggle = button(t('Ticket options', 'Ticketoptionen'), 'btn btn-sm btn-outline-secondary dropdown-toggle');
    toggle.dataset.bsToggle = 'dropdown';
    toggle.setAttribute('aria-expanded', 'false');
    const list = element('div', 'dropdown-menu dropdown-menu-end');
    wrapper.append(toggle, list);
    header.append(wrapper);
    const back = button(t('Back to ticket', 'Zum Ticket'), 'btn btn-sm btn-outline-secondary sp-back');
    back.prepend(icon('arrow-left'));
    back.addEventListener('click', () => main.click());
    wrapper.before(back);
    const current = () => main.classList.contains('active');
    const sync = () => {
      const compact = canCompact();
      // Keep native navigation (including GLPI's mobile selector) available.
      tabs.classList.toggle('sp-ticket-tabs', compact);
      wrapper.hidden = !compact;
      back.hidden = !compact || current();
      if (!current()) return;
      const card = document.querySelector('#itil-object-container');
      const heading = card?.querySelector('.ITILContent .read-only-content > .card-title.card-header');
      if (heading && !heading.childElementCount) {
        const title = heading.textContent.trim();
        heading.hidden = !!title && !!header.querySelector('h1')?.textContent.includes(title);
      }
      const panel = card?.querySelector('.itil-right-side #item-main');
      const body = panel?.querySelector('.accordion-body');
      if (!body || panel.querySelector('.sp-fields-toggle')) return;
      const fields = [...body.querySelectorAll('.form-field')].filter(field => {
        const protectedField = '[required], .required, .is-invalid, [aria-required=true], [aria-invalid=true], :invalid, [role=alert]';
        if (field.matches(protectedField) || field.querySelector(protectedField)) return false;
        const inputs = field.querySelectorAll('input[name], select[name], textarea[name]');
        return inputs.length && [...inputs].every(input =>
          /^(date|requesttypes_id|urgency|impact|locations_id|actiontime|externalid)$/.test(input.name));
      });
      if (fields.length) {
        const details = button(t('More details', 'Weitere Angaben'), 'btn btn-sm btn-outline-secondary sp-fields-toggle');
        const chevron = icon('chevron-right');
        details.prepend(chevron);
        details.setAttribute('aria-controls', panel.id);
        fields.forEach(field => field.classList.add('sp-secondary-field'));
        const show = expanded => {
          chevron.className = expanded ? 'ti ti-chevron-down' : 'ti ti-chevron-right';
          details.setAttribute('aria-expanded', String(expanded));
          panel.classList.toggle('sp-fields-compact', !expanded);
        };
        details.addEventListener('click', () => show(panel.classList.contains('sp-fields-compact')));
        panel.addEventListener('invalid', () => show(true), true);
        body.prepend(details);
        if (details.isConnected) show(false);
      }
      const actors = card.querySelector('#actors.collapse:not(.show)');
      if (actors) window.bootstrap.Collapse?.getOrCreateInstance?.(actors, {toggle: false})?.show?.();
    };
    tabs.addEventListener('shown.bs.tab', sync);
    const observer = new MutationObserver(sync);
    observer.observe(content, {childList: true, subtree: true});
    observer.observe(tabs, {childList: true, subtree: true, attributes: true,
      attributeFilter: ['class', 'hidden', 'disabled', 'aria-disabled', 'data-bs-target', 'data-bs-toggle']});
    toggle.addEventListener('show.bs.dropdown', () => {
      list.replaceChildren();
      const footerTop = document.querySelector('#itil-footer')?.getBoundingClientRect().top || innerHeight;
      const room = Math.min(innerHeight, footerTop) - toggle.getBoundingClientRect().bottom - 12;
      list.style.setProperty('--sp-room', Math.max(130, room) + 'px');
      for (const link of links()) {
        if (link === main || link.classList.contains('active')) continue;
        const entry = button(name(link), 'dropdown-item');
        entry.addEventListener('click', () => {
          if (tabs.contains(link) && available(link)) link.click();
        });
        list.append(entry);
      }
    });
    sync();
  }

  // Keep the native tabs until both the tab panes and Bootstrap exist.
  if (document.readyState === 'loading' && !(document.querySelector('.card-tabs > .tab-content') && window.bootstrap?.Tab)) {
    document.addEventListener('DOMContentLoaded', ticketOptions, {once: true});
  } else ticketOptions();
})();
