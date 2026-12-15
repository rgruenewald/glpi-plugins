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
    if (!window.bootstrap?.Dropdown || !header || !main || header.querySelector('.sp-options')) return;
    const wrapper = element('div', 'dropdown sp-options');
    const toggle = button(t('Ticket options', 'Ticketoptionen'), 'btn btn-sm btn-outline-secondary dropdown-toggle');
    toggle.dataset.bsToggle = 'dropdown';
    toggle.setAttribute('aria-expanded', 'false');
    const list = element('div', 'dropdown-menu dropdown-menu-end');
    wrapper.append(toggle, list);
    header.append(wrapper);
    tabs.classList.add('sp-tabs');
    const back = button(t('‹ Back to ticket', '‹ Zum Ticket'), 'btn btn-sm btn-outline-secondary sp-back');
    back.addEventListener('click', () => main.click());
    wrapper.before(back);
    const current = () => main.classList.contains('active');
    const sync = () => {
      back.hidden = current();
      if (!current()) return;
      const card = document.querySelector('#itil-object-container');
      const heading = card?.querySelector('.ITILContent .read-only-content > .card-title.card-header');
      if (heading && !heading.childElementCount) {
        const title = heading.textContent.trim();
        heading.hidden = !!title && !!header.querySelector('h1')?.textContent.includes(title);
      }
      const panel = card?.querySelector('.itil-right-side #item-main');
      if (!panel || panel.querySelector('.sp-fields-toggle')) return;
      const fields = [...panel.querySelectorAll('.form-field[data-testid]')].filter(field =>
        /^form-field-(date|type|itilcategories_id|requesttypes_id|urgency|impact|priority|locations_id|actiontime|externalid)$/.test(field.dataset.testid)
        && !field.querySelector('[required], [aria-required=true], .required, .is-invalid'));
      if (fields.length) {
        const details = button(t('More details', 'Weitere Angaben'), 'btn btn-sm btn-link sp-fields-toggle');
        details.setAttribute('aria-expanded', 'false');
        fields.forEach(field => field.classList.add('sp-secondary-field'));
        const show = expanded => {
          details.setAttribute('aria-expanded', String(expanded));
          panel.classList.toggle('sp-fields-compact', !expanded);
        };
        details.addEventListener('click', () => show(panel.classList.contains('sp-fields-compact')));
        panel.addEventListener('invalid', () => show(true), true);
        panel.querySelector('.accordion-body')?.append(details);
        if (details.isConnected) show(false);
      }
      const actors = card.querySelector('#actors.collapse:not(.show)');
      if (actors) window.bootstrap?.Collapse?.getOrCreateInstance(actors, {toggle: false}).show();
    };
    tabs.addEventListener('shown.bs.tab', sync);
    const content = tabs.parentElement.querySelector('.tab-content');
    if (content) new MutationObserver(sync).observe(content, {childList: true, subtree: true});
    sync();
    toggle.addEventListener('show.bs.dropdown', () => {
      list.replaceChildren();
      const footerTop = document.querySelector('#itil-footer')?.getBoundingClientRect().top || innerHeight;
      const room = Math.min(innerHeight, footerTop) - toggle.getBoundingClientRect().bottom - 12;
      list.style.setProperty('--sp-room', Math.max(130, room) + 'px');
      const add = (target, label) => {
        if (!target || target.hidden || target.disabled || target.matches('.disabled, [aria-disabled=true]')) return;
        const entry = button(label, 'dropdown-item');
        entry.addEventListener('click', () => target.click());
        list.append(entry);
      };
      // Only offer shortcuts to actions already supplied by Ticketmailer.
      // Leave GLPI's footer and reply controls intact in every mode.
      const footer = current() && document.querySelector('#itil-footer:has([data-ticket-actions=compact])');
      if (footer && !footer.querySelector('.ticketmailer-timeline-action[hidden], .main-actions[style*="display: none"]')) {
        add(footer.querySelector('.ticketmailer-action-task'), t('Add task', 'Aufgabe hinzufügen'));
        add(footer.querySelector('.ticketmailer-action-document'), t('Add document', 'Dokument hinzufügen'));
      }
      for (const link of tabs.querySelectorAll('.nav-link:not(.active)')) {
        if (link === main || link.closest('[hidden], .nav-item.d-none, .nav-link.d-none')) continue;
        const name = link.textContent.trim().replace(/\s+/g, ' ');
        add(link, name);
      }
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ticketOptions, {once: true});
  else ticketOptions();
})();
