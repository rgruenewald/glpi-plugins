// Ergänzt die native GLPI-Ticketansicht. Berechtigungen und Filter bleiben bei GLPI.
(() => {
  'use strict';

  const german = /^de(?:[-_]|$)/i.test(document.documentElement.lang);
  const t = (en, de) => german ? de : en;

  const alphabet = new Intl.Collator(german ? 'de' : 'en', {numeric: true, sensitivity: 'base'});
  const root = window.CFG_GLPI?.root_doc || '';
  let context;
  try {
    context = JSON.parse(document.querySelector('meta[name="ticketworkspace-overview"]')?.content || '{}');
  } catch { return; }
  if (!context?.user) return;
  const storagePrefix = 'ticketworkspace.' + root + '.' + context.user + '.';
  const sections = Array.isArray(context.groups) ? context.groups.filter(group =>
    typeof group?.label === 'string' && group.label.trim() && Array.isArray(group.ids)) : [];
  sections.push({label: t('Other searches', 'Weitere Suchen'), ids: []},
    {label: t('My searches', 'Eigene Suchen'), ids: []});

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

  function groupSearches(tab) {
    const list = tab.querySelector(':scope > .sortable-savedsearches');
    if (!list || !list.children.length) return;
    const groups = sections.map(() => []);
    for (const row of list.children) {
      const label = row.querySelector(':scope > .text-truncate');
      if (!row.matches('.savedsearches-item') || !label) return;
      const id = Number(row.dataset.id);
      if (!Number.isSafeInteger(id) || id < 1 || !label.textContent.trim()) return;
      const known = sections.findIndex(group => group.ids.includes(id));
      const group = row.querySelector('.ti-lock') ? groups.at(-1) : known < 0 ? groups.at(-2) : groups[known];
      group.push({row, label, name: label.textContent.trim(), id});
    }

    const panel = tab.closest('.saved-searches-panel');
    if (!panel) return;
    const filter = panel.querySelector('.filter_savedsearch input');
    const content = document.createDocumentFragment();
    for (const [index, entries] of groups.entries()) {
      if (!entries.length) continue;
      const {label: heading, ids: order} = sections[index];
      const section = element('details', 'sp-search-group');
      section.append(element('summary', 'sp-heading', heading));
      const key = storagePrefix + 'group.' + index + '.' + heading;
      try { section.dataset.closed = localStorage.getItem(key) || ''; } catch { /* optional */ }
      section.open = section.dataset.closed !== 'closed' || Boolean(filter?.value);
      section.addEventListener('toggle', () => {
        if (!section.isConnected || filter?.value) return;
        section.dataset.closed = section.open ? '' : 'closed';
        try {
          if (section.open) localStorage.removeItem(key);
          else localStorage.setItem(key, 'closed');
        } catch { /* privater Modus */ }
      });
      entries.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id) || alphabet.compare(a.name, b.name));
      for (const {row, label, name} of entries) {
        row.classList.remove('grip-savedsearch');
        row.removeAttribute('draggable');
        label.title = name;
        section.append(row);
      }
      content.append(section);
    }
    list.replaceWith(content);
  }

  const sidebar = context.sidebar || {};
  const savedFilters = t('Saved filters', 'Suchfilter');

  function sidebarHeader(panel) {
    const header = panel.querySelector('.card-header');
    const manage = header?.querySelector('a[href]');
    const close = header?.querySelector('.close-saved-searches-panel');
    const title = header?.querySelector('.text-truncate');
    const tabs = panel.querySelector('.saved-searches-tabs > .nav-tabs');
    const tickets = tabs?.querySelector('[data-bs-target="#itemtype-filtered"]');
    const others = tabs?.querySelector('[data-bs-target="#all-savedsearches"]');
    if (!manage || !close || !title || !tickets || !others) return;

    const compact = sidebar.compact !== false;
    panel.classList.toggle('sp-compact', compact);
    panel.classList.toggle('sp-no-counts', sidebar.counts === false);
    title.textContent = savedFilters;
    const menu = element('div', 'dropdown-menu dropdown-menu-end');
    const more = button('', 'btn btn-sm btn-icon btn-ghost-secondary');
    more.setAttribute('aria-label', t('Filter options', 'Filteroptionen'));
    more.setAttribute('aria-expanded', 'false');
    more.dataset.bsToggle = 'dropdown';
    more.append(element('i', 'ti ti-dots'));
    const dropdown = element('div', 'dropdown');
    dropdown.append(more, menu);
    manage.replaceWith(dropdown);
    const link = element('a', 'dropdown-item', t('Manage filters', 'Filter verwalten'));
    link.href = manage.href;
    menu.append(link);
    if (context.manageGroups) {
      const groups = element('a', 'dropdown-item sp-manage-groups', t('Manage search groups', 'Suchgruppen verwalten'));
      groups.href = root + '/plugins/superpowers/front/config.php?section=workspace#sp-groups';
      menu.append(groups);
    }
    if (compact) {
      const label = t('Collapse sidebar', 'Seitenleiste einklappen');
      close.setAttribute('aria-label', label);
      close.title = close.dataset.bsOriginalTitle = label;
      close.replaceChildren(element('i', 'ti ti-layout-sidebar-left-collapse'));
    }
    if (!sidebar.tabs) {
      // GLPI checks jQuery :visible before loading. Keep a layout box, not a tab stop.
      tabs.classList.add('visually-hidden');
      tabs.inert = true;
      const switchArea = button('', 'dropdown-item');
      const update = () => {
        const other = others.classList.contains('active');
        title.textContent = other ? t('Other areas', 'Andere Bereiche') : savedFilters;
        switchArea.textContent = other ? t('Back to ticket filters', 'Zurück zu den Ticketfiltern')
          : t('Searches in other areas', 'Suchen anderer Bereiche');
      };
      switchArea.addEventListener('click', () => {
        (others.classList.contains('active') ? tickets : others).click();
        more.focus();
      });
      menu.append(element('div', 'dropdown-divider'), switchArea);
      new MutationObserver(update).observe(others, {attributes: true, attributeFilter: ['class']});
      update();
    }
  }

  function sidebarRail(panel, trigger, key, read, remember) {
    const rail = button('', 'sp-sidebar-rail');
    const arrow = element('i', 'ti ti-layout-sidebar-left-expand');
    arrow.setAttribute('aria-hidden', 'true');
    rail.append(arrow);
    rail.setAttribute('aria-controls', panel.id);
    panel.after(rail);
    const resize = width => {
      const value = Math.max(220, Math.min(480, width));
      panel.style.setProperty('--sp-sidebar-width', value + 'px');
      rail.setAttribute('aria-valuenow', String(value));
      return value;
    };
    let width = resize(sidebar.width === false ? 240 : Number(read(key + '.width')) || 240);
    const commitWidth = value => {
      width = resize(value);
      if (sidebar.width !== false) remember(key + '.width', String(width));
    };
    let drag;
    let moved = false;
    rail.addEventListener('pointerdown', event => {
      if (event.button !== 0 || !event.isPrimary || panel.classList.contains('d-none')) return;
      moved = false;
      drag = {x: event.clientX, start: panel.offsetWidth, id: event.pointerId};
      rail.setPointerCapture(event.pointerId);
    });
    rail.addEventListener('pointermove', event => {
      if (drag?.id !== event.pointerId) return;
      const delta = event.clientX - drag.x;
      if (!moved && Math.abs(delta) < 4) return;
      moved = true;
      resize(drag.start + delta);
    });
    rail.addEventListener('pointerup', event => {
      if (drag?.id !== event.pointerId) return;
      if (moved) commitWidth(panel.offsetWidth);
      drag = null;
    });
    rail.addEventListener('lostpointercapture', () => {
      if (drag) resize(width);
      drag = null;
    });
    rail.addEventListener('click', event => {
      if (!event.detail || panel.classList.contains('d-none')) trigger()?.click();
    });
    rail.addEventListener('dblclick', () => commitWidth(240));
    rail.addEventListener('keydown', event => {
      if (!['ArrowLeft', 'ArrowRight', 'Home'].includes(event.key)) return;
      event.preventDefault();
      if (panel.classList.contains('d-none')) trigger()?.click();
      commitWidth(event.key === 'Home' ? 240 : panel.offsetWidth + (event.key === 'ArrowLeft' ? -16 : 16));
    });
    return rail;
  }

  function savedSearchPanel(output) {
    const panel = document.querySelector('.saved-searches-panel.ticket');
    const tab = panel?.querySelector('#itemtype-filtered');
    const trigger = () => output.querySelector('.show-saved-searches[data-itemtype="Ticket"]');
    if (!tab || !trigger()) return;
    const wide = matchMedia('(min-width: 1200px)');
    const desktop = matchMedia('(min-width: 992px)');
    const key = storagePrefix + 'sidebar';
    const read = name => {
      try { return localStorage.getItem(name); } catch { return null; }
    };
    const remember = (name, value) => {
      try { localStorage.setItem(name, value); } catch { /* private browsing */ }
    };
    let preferred = sidebar.visibility === false ? null : read(key);
    let open;
    const rail = sidebarRail(panel, trigger, key, read, remember);
    const sync = () => {
      const toggle = trigger();
      if (!toggle) return;
      const label = savedFilters;
      rail.title = open ? t('Drag or use arrow keys to resize. Double-click or Home to reset.',
        'Breite mit Maus oder Pfeiltasten ändern. Doppelklick oder Pos1 zum Zurücksetzen.') : label;
      rail.setAttribute('aria-label', rail.title);
      rail.setAttribute('aria-expanded', String(open));
      if (open) {
        rail.setAttribute('role', 'separator');
        rail.setAttribute('aria-orientation', 'vertical');
        rail.setAttribute('aria-valuemin', '220');
        rail.setAttribute('aria-valuemax', '480');
        rail.setAttribute('aria-valuenow', String(panel.offsetWidth));
      } else {
        for (const attr of ['role', 'aria-orientation', 'aria-valuemin', 'aria-valuemax', 'aria-valuenow']) {
          rail.removeAttribute(attr);
        }
      }
      toggle.classList.add('sp-sidebar-toggle');
      toggle.setAttribute('aria-controls', panel.id);
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute('aria-label', label);
      toggle.dataset.bsOriginalTitle = label;
      if (toggle.title) toggle.title = label;
    };
    const layout = () => {
      const resizing = open !== undefined;
      open = desktop.matches && (preferred ? preferred === 'open' : wide.matches);
      panel.classList.toggle('pinned', desktop.matches);
      panel.classList.toggle('responsive-toggle', !open);
      panel.classList.toggle('d-none', !open);
      sync();
      // On resize GLPI's initial lazy load may have skipped the hidden tab.
      if (resizing && open && tab.querySelector('.spinner-border')) {
        window.jQuery?.(panel).find('a[data-bs-target="#itemtype-filtered"]').trigger('shown.bs.tab');
      }
    };
    panel.classList.add('sp-sidebar');
    sidebarHeader(panel);
    layout();
    wide.addEventListener('change', layout);
    desktop.addEventListener('change', layout);
    // GLPI owns both the toolbar toggle and the panel close button.
    new MutationObserver(() => {
      const visible = !panel.classList.contains('d-none');
      if (visible === open) return;
      open = visible;
      sync();
      if (!open) (desktop.matches ? rail : trigger())?.focus();
      else panel.querySelector('.close-saved-searches-panel')?.focus();
      if (!desktop.matches) return;
      preferred = open ? 'open' : 'closed';
      if (sidebar.visibility !== false) remember(key, preferred);
    }).observe(panel, {attributes: true, attributeFilter: ['class']});
    panel.addEventListener('keydown', event => {
      if (event.key === 'Escape' && open && !panel.querySelector('.dropdown-menu.show')) panel.querySelector('.close-saved-searches-panel')?.click();
    });
    const filter = panel.querySelector('.filter_savedsearch input');
    if (filter) {
      filter.placeholder = t('Find a filter', 'Filter finden');
      filter.setAttribute('aria-label', filter.placeholder);
      const revealMatches = () => {
        for (const section of panel.querySelectorAll('details.sp-search-group')) {
          section.open = Boolean(filter.value) || section.dataset.closed !== 'closed';
        }
      };
      filter.addEventListener('input', revealMatches);
      panel.querySelector('.clear-text')?.addEventListener('click', () => setTimeout(revealMatches, 0));
    }
    const footer = panel.querySelector('.card-footer');
    const other = panel.querySelector('#all-savedsearches');
    const updateList = () => {
      groupSearches(tab);
      if (!footer) return;
      const current = other?.classList.contains('active') ? other : tab;
      const hide = sidebar.filter === 'never' || (sidebar.filter !== 'always'
        && current.querySelectorAll('.savedsearches-item').length < 8);
      footer.classList.toggle('d-none', hide);
      if (filter?.value) {
        if (hide) filter.value = '';
        filter.dispatchEvent(new Event('input'));
        filter.dispatchEvent(new Event('keyup', {bubbles: true}));
      }
    };
    const observer = new MutationObserver(updateList);
    observer.observe(tab, {childList: true});
    if (other) observer.observe(other, {childList: true, attributes: true, attributeFilter: ['class']});
    updateList();
    return sync;
  }

  function labelNewTicket() {
    for (const link of document.querySelectorAll('a.btn-primary:has(> .ti-plus)')) {
      if (link.getAttribute('href') !== root + '/front/ticket.form.php') continue;
      const labels = link.querySelectorAll(':scope > span:is([aria-hidden=true], .visually-hidden)');
      if (!labels.length || [...labels].some(label => label.childElementCount)) continue;
      link.classList.add('sp-new');
      link.setAttribute('aria-label', t('New ticket', 'Neues Ticket'));
      link.setAttribute('data-bs-original-title', t('New ticket', 'Neues Ticket'));
      if (link.title) link.title = t('New ticket', 'Neues Ticket');
      labels.forEach(label => label.remove());
      link.append(element('strong', '', t('New ticket', 'Neues Ticket')));
    }
  }

  // Die action der aktuellen GLPI-Ergebniskarte enthält die angewandten Kriterien
  // und Sortierung, auch nach AJAX und bei einer URL ohne Suchparameter.
  function copyFlags(native, params) {
    for (const key of ['is_deleted', 'as_map', 'browse', 'unpublished']) {
      const flag = native.querySelector('input[type="hidden"][name="' + key + '"]');
      if (flag) params.set(key, flag.value);
    }
  }

  function copyView(native, params) {
    const view = new URL(native.action).searchParams;
    for (const [key, value] of view) {
      if (key.startsWith('criteria[')) {
        // (bestehende Ansicht inklusive ODER) UND (Betreff ODER Beschreibung)
        params.append(key.replace(/^criteria/, 'criteria[0][criteria]'), value);
      } else if (/^(sort|order|metacriteria)\[/.test(key)) {
        params.append(key, value);
      }
    }
    copyFlags(native, params);
    params.set('criteria[0][link]', 'AND');
  }

  // Kriterien identifizieren die Ansicht unabhängig von Sortierung und Seite.
  function criteriaKey(params) {
    const criteria = new URLSearchParams();
    for (const [key, value] of params) {
      if (/^(meta)?criteria\[/.test(key)) criteria.append(key, value);
    }
    criteria.sort();
    return criteria.toString();
  }

  function originalView(native) {
    const saved = native.querySelector('input[name="savedsearches_id"]')?.value;
    if (Number(saved) > 0) return {saved};
    const params = new URL(native.action).searchParams;
    copyFlags(native, params);
    params.set('reset', 'reset');
    return {query: params.toString()};
  }

  // Auch bei Direktlinks und nach GLPI-Aktualisierungen ohne passenden Tab-Speicher
  // die tatsächlich angewandte Schnellabfrage aus dem Ergebnisformular lesen.
  function appliedSearch(params) {
    const group = 'criteria[1][criteria]';
    const filtered = params.has(group + '[0][field]');
    if (!filtered && (params.get('criteria[0][field]') !== '12' || params.get('criteria[0][value]') !== 'all')) return;
    const first = filtered ? group + '[0]' : 'criteria[1]';
    const second = filtered ? group + '[1]' : 'criteria[2]';
    const term = params.get(first + '[value]');
    const field = params.get(first + '[field]');
    const id = field === '2' && params.get(first + '[searchtype]') === 'equals';
    const text = field === '1' && params.get(first + '[searchtype]') === 'contains'
      && params.get(second + '[field]') === '21' && params.get(second + '[link]') === 'OR'
      && params.get(second + '[value]') === term;
    if (!term || (!id && !text)) return;
    const base = new URLSearchParams({reset: 'reset'});
    for (const [key, value] of params) {
      if (filtered && key.startsWith('criteria[0][criteria][')) {
        base.append(key.replace('criteria[0][criteria]', 'criteria'), value);
      } else if (!key.startsWith('criteria[')) base.append(key, value);
    }
    if (!filtered) {
      base.set('criteria[0][link]', 'AND');
      base.set('criteria[0][field]', '12');
      base.set('criteria[0][searchtype]', 'equals');
      base.set('criteria[0][value]', 'all');
    }
    return {term, filtered, view: {query: base.toString()}};
  }

  function createTicketSearch(container) {
    const form = element('form', 'sp-query');
    form.role = 'search';
    const input = element('input', 'form-control form-control-sm');
    input.type = 'search';
    const storageKey = storagePrefix + 'search';
    const nativeForm = () => {
      const native = container.querySelector('.search-controls form.search-form-container[action]');
      if (!native) return;
      try {
        const url = new URL(native.action);
        if (url.origin === location.origin && url.pathname === location.pathname) return native;
      } catch { /* Leave an unrecognized form to GLPI. */ }
    };
    const canFilter = native => native && [...new URL(native.action).searchParams.keys()].some(key => key.startsWith('criteria[0]['));
    const clear = button(t('Reset', 'Zurücksetzen'), 'btn btn-sm btn-outline-secondary');
    clear.title = t('Clear search and filters and return to the initial view', 'Suchbegriff und Filter entfernen und zur Ausgangsansicht zurückkehren');
    let state;
    const sync = () => {
      const native = nativeForm();
      filter.disabled = !canFilter(native);
      if (!native) {
        state = null;
        delete form.dataset.active;
        clear.hidden = !input.value;
        return;
      }
      const params = new URL(native.action).searchParams;
      const key = criteriaKey(params);
      if (key && state?.key === key) return;
      if (state) input.value = '';
      state = null;
      try {
        const last = JSON.parse(sessionStorage.getItem(storageKey));
        if (key && last?.key === key && last.view && typeof last.term === 'string') state = last;
      } catch { /* Browser ohne Sitzungsspeicher */ }
      const applied = appliedSearch(params);
      if (!state && applied) state = {...applied, key};
      if (state) {
        input.value = state.term;
        form.dataset.active = (state.filtered ?? applied?.filtered) ? 'filter' : 'search';
      } else delete form.dataset.active;
      clear.hidden = !state && !input.value;
    };
    const reset = () => {
      input.value = '';
      if (!state) {
        clear.hidden = true;
        input.focus();
        return;
      }
      const {saved, query} = state.view;
      try { sessionStorage.removeItem(storageKey); } catch { /* optional */ }
      if (Number(saved) > 0) location.assign(root + '/front/savedsearch.php?action=load&id=' + Number(saved));
      else location.assign(root + '/front/ticket.php?' + query);
    };
    clear.addEventListener('click', reset);
    input.addEventListener('input', () => { clear.hidden = !state && !input.value; });
    input.addEventListener('search', () => {
      if (!input.value && state) reset();
    });
    input.placeholder = t('Ticket number or search term …', 'Ticketnummer oder Suchbegriff …');
    input.setAttribute('aria-label', t('Ticket number or search term', 'Ticketnummer oder Suchbegriff'));
    const submit = element('button', 'btn btn-sm btn-primary', t('Search', 'Suchen'));
    submit.title = t('Search all non-deleted tickets in active entities', 'Alle nicht gelöschten Tickets der aktiven Einheiten durchsuchen');
    const filter = element('button', 'btn btn-sm btn-outline-secondary', t('Filter', 'Filtern'));
    filter.type = 'submit';
    filter.title = t('Filter the current view across all pages', 'Nur die aktuelle Ansicht filtern, über alle Seiten');
    submit.type = 'submit';
    form.append(input, submit, filter, clear);
    form.addEventListener('submit', event => {
      event.preventDefault();
      const term = input.value.trim();
      if (!term) return reset();
      const native = nativeForm();
      const url = new URL(root + '/front/ticket.php', location.origin);
      const params = url.searchParams;
      params.set('reset', 'reset');
      const grouped = event.submitter === filter;
      if (grouped) {
        if (!canFilter(native)) {
          input.setCustomValidity(t('Cannot read the current view. Reload the list and try again.', 'Die aktuelle Ansicht konnte nicht gelesen werden. Bitte lade die Liste neu.'));
          input.reportValidity();
          input.setCustomValidity('');
          return;
        }
        copyView(native, params);
        params.set('criteria[1][link]', 'AND');
      } else {
        params.set('is_deleted', '0');
        params.set('sort[0]', '19');
        params.set('order[0]', 'DESC');
        params.set('criteria[0][link]', 'AND');
        params.set('criteria[0][field]', '12');
        params.set('criteria[0][searchtype]', 'equals');
        params.set('criteria[0][value]', 'all');
      }
      const criteria = /^#?\d+$/.test(term)
        ? [[2, 'equals', term.replace('#', '')]]
        : [[1, 'contains', term], [21, 'contains', term]];
      criteria.forEach(([field, searchtype, value], i) => {
        const prefix = grouped ? 'criteria[1][criteria][' + i + ']' : 'criteria[' + (i + 1) + ']';
        const values = {link: i === 1 ? 'OR' : 'AND', field, searchtype, value};
        for (const [key, val] of Object.entries(values)) params.set(prefix + '[' + key + ']', val);
      });
      if (native) {
        const view = state?.view || originalView(native);
        try {
          sessionStorage.setItem(storageKey, JSON.stringify({key: criteriaKey(params), term, view, filtered: grouped}));
        } catch { /* Suche bleibt auch ohne Sitzungsspeicher möglich. */ }
      }
      location.assign(url);
    });
    return {form, sync, get activeTerm() { return state?.term; }};
  }

  function reduceTools(controls) {
    const tools = controls.querySelector('.secondary-controls');
    if (!tools || !tools.children.length || tools.querySelector('.sp-more')
      || typeof window.bootstrap?.Dropdown?.getInstance !== 'function') return;
    // Unknown controls may rely on their original parent or keyboard handling.
    const known = [
      '.btn-group:has(.btn-check)', '.refresh-search', '.show_displaypreference_modal',
      'button[aria-pressed]:has(.ti-trash)', 'button[name="export"]', 'button[name="export"] + .dropdown-menu',
    ].join(', ');
    if (![...tools.children].every(child => child.matches(known))) return;
    const more = button(t('More', 'Weitere'), 'btn btn-sm btn-outline-secondary dropdown-toggle sp-more');
    more.dataset.bsToggle = 'dropdown';
    more.dataset.bsAutoClose = 'outside';
    more.dataset.bsPopperConfig = JSON.stringify({strategy: 'fixed'});
    more.setAttribute('aria-expanded', 'false');
    const menu = element('div', 'dropdown-menu dropdown-menu-end sp-tools');
    menu.setAttribute('aria-label', t('More ticket actions', 'Weitere Ticketaktionen'));
    // Originalelemente behalten, insbesondere die Ereignisse für Spalten und Export.
    menu.append(...tools.children);
    tools.classList.add('dropdown');
    tools.append(more, menu);
    const labels = [
      ['.refresh-search', t('Refresh', 'Aktualisieren')],
      ['.show_displaypreference_modal', t('Select columns', 'Spalten auswählen')],
      ['button:has(.ti-trash)', menu.querySelector('button[aria-pressed=true]:has(.ti-trash)') ? t('Leave trash', 'Papierkorb verlassen') : t('Show trash', 'Papierkorb anzeigen')],
      ['button[name="export"]', t('Export', 'Exportieren')],
    ];
    for (const [selector, label] of labels) {
      const control = menu.querySelector(selector);
      if (!control) continue;
      control.classList.remove('btn-icon', 'btn');
      control.classList.add('dropdown-item');
      control.append(element('span', '', label));
      if (control.name === 'export') control.dataset.bsDisplay = 'static';
    }
    for (const label of menu.querySelectorAll('.btn-group label')) {
      label.className = 'dropdown-item';
      label.querySelector('.visually-hidden')?.classList.remove('visually-hidden');
    }
    menu.addEventListener('click', event => {
      if (event.target.closest('button[name="export"], .btn-group')) return;
      window.bootstrap.Dropdown.getInstance(more)?.hide();
    });
    more.addEventListener('hidden.bs.dropdown', () => {
      const exportButton = menu.querySelector('button[name="export"]');
      if (exportButton) window.bootstrap.Dropdown.getInstance(exportButton)?.hide();
    });
  }

  function autoRefresh(output) {
    const interval = 15000;
    let lastChange = Date.now();
    let filtersDirty = false;
    const markDirty = event => {
      if (event.target.closest('.search-form-container')) filtersDirty = true;
    };
    output.addEventListener('change', markDirty);
    output.addEventListener('input', markDirty);
    const postpone = () => { lastChange = Date.now(); };
    output.addEventListener('input', postpone);
    output.addEventListener('click', postpone);
    document.addEventListener('visibilitychange', postpone);
    const timer = setInterval(() => {
      if (!output.isConnected) return clearInterval(timer);
      const $ = window.jQuery;
      if (typeof $ !== 'function' || $.active || filtersDirty || document.hidden || !navigator.onLine || Date.now() - lastChange < interval) return;
      if (document.querySelector('.modal.show, .dropdown-menu.show, .select2-container--open, .offcanvas.show')) return;
      if (output.querySelector('input:focus, textarea:focus, select:focus, .sp-query:focus-within, .massive_action_checkbox:checked, .search-form-container .collapse.show')) return;
      if (!output.querySelector('table.search-results')) return;
      // GLPI 12 schreibt sonst bei jeder Aktualisierung einen Browser-Verlaufseintrag.
      try {
        const controller = $(output).data('js_class');
        if (typeof controller?.getView !== 'function') return;
        const view = controller.getView();
        if (typeof view?.refreshResults !== 'function' || typeof view.push_history !== 'boolean') return;
        const history = view.push_history;
        try {
          view.push_history = false;
          postpone();
          view.refreshResults();
        } finally {
          view.push_history = history;
        }
      } catch {
        // Stop automatic retries; GLPI's manual refresh remains available.
        clearInterval(timer);
      }
    }, interval);
    return () => {
      filtersDirty = false;
      postpone();
    };
  }

  let entityApp;
  let entityFailed = false;
  function mountEntity(controls) {
    if (!context.multiple || entityFailed) return;
    const target = controls.querySelector('.primary-controls');
    const component = window.Vue?.components?.['EntitySelector/EntitySelector']?.component;
    if (!target || target.querySelector('.sp-entity-quick')) return;
    if (!component || typeof window.Vue?.createApp !== 'function') {
      target.classList.add('sp-entity-pending');
      return;
    }
    target.classList.remove('sp-entity-pending');
    const source = document.querySelector('[id^="entity-tree-dropdown-"] .entity-dropdown-toggle');
    const wrapper = element('div', 'dropdown sp-entity-quick me-1 me-xl-2');
    target.prepend(wrapper);
    try {
      entityApp?.unmount();
      entityApp = window.Vue.createApp(component, {
        current_entity: context.all ? context.entity : source?.title || context.entity,
        current_entity_short: context.entity,
      });
      entityApp.mount(wrapper);
    } catch {
      wrapper.remove();
      entityApp = null;
      entityFailed = true;
      return;
    }
    // Im Suchformular dürfen die Vue-Schaltflächen keine Ticketsuche absenden.
    wrapper.querySelectorAll('button').forEach(control => { control.type = 'button'; });
    wrapper.querySelector('input')?.setAttribute('form', 'sp-entity-only');
    wrapper.addEventListener('keydown', event => {
      if (event.key === 'Enter' && event.target.matches('input')) event.preventDefault();
    });
  }

  function updateResults(container) {
    const card = container.querySelector('.search-display-data > .search-card');
    if (!card) return;
    const controls = card.querySelector('.search-controls');
    if (controls) {
      reduceTools(controls);
      mountEntity(controls);
    }
    const table = card.querySelector('table.search-results');
    if (!table) return;
    for (const icon of table.querySelectorAll('td[data-searchopt-content-id="12"] .itilstatus')) {
      const badge = icon.closest('.text-nowrap');
      if (!badge) continue;
      badge.classList.add('sp-status');
    }
    const alert = table.querySelector('td[colspan] .alert-info .alert-description');
    if (!alert || (alert.childElementCount && !alert.querySelector('.sp-empty'))) return;
    if (!alert.querySelector('.sp-empty') && alert.textContent.trim() !== t('No results found', 'Keine Ergebnisse gefunden')) return;
    const hint = element('div', 'sp-empty', context.all || !context.multiple
        ? t('No matching tickets. Check the filters or choose a different list.', 'Keine passenden Tickets. Prüfe die Filter oder wähle eine andere Liste.')
        : t('No matching tickets in the selected entity.', 'Keine passenden Tickets in der gewählten Einheit.'));
    const selectAll = controls?.querySelector('.sp-entity-quick button:has(.ti-eye)');
    if (!context.all && selectAll) {
      const reset = button(t('Show all entities', 'Alle Einheiten anzeigen'), 'btn btn-sm ms-2');
      reset.addEventListener('click', () => selectAll.click());
      hint.append(reset);
    }
    alert.replaceChildren(hint);
  }

  function init() {
    labelNewTicket();
    if (location.pathname !== root + '/front/ticket.php') return;
    const container = document.querySelector('.search_page > [data-glpi-search-container]');
    const output = container?.querySelector('.search-display-data');
    if (!output) return;
    // GLPI ersetzt die Karte per AJAX. Das eigene Formular samt Eingabe behalten
    // und außerhalb des nativen Filterformulars in die Werkzeugleiste einsetzen.
    const syncSidebar = savedSearchPanel(output);
    const search = createTicketSearch(container);
    const resultsChanged = autoRefresh(output);
    const refresh = () => {
      resultsChanged();
      syncSidebar?.();
      const middle = output.querySelector('.search-controls > .middle-controls');
      if (middle && !middle.closest('form')) middle.before(search.form);
      else container.prepend(search.form);
      search.sync();
      const label = output.querySelector('.show-search-filters span');
      if (label && !label.childElementCount && search.activeTerm) {
        const filtered = search.form.dataset.active === 'filter';
        const name = label.textContent.trim();
        const prefix = filtered && name && !name.startsWith(t('Filtered by', 'Gefiltert nach')) ? name + ' · ' : '';
        label.textContent = prefix + (filtered ? 'Filter: ' : t('Search: ', 'Suche: ')) + search.activeTerm;
        label.title = label.textContent;
        label.classList.add('sp-active-term');
      }
      updateResults(container);
    };
    refresh();
    new MutationObserver(refresh).observe(output, {childList: true});
    // Vue kann auch nach DOMContentLoaded initialisiert werden.
    if (context.multiple && !entityFailed && !output.querySelector('.sp-entity-quick')) {
      const attach = () => {
        const controls = output.querySelector('.search-controls');
        if (controls && !entityApp && !entityFailed) mountEntity(controls);
        if (entityApp || entityFailed) clearInterval(retry);
      };
      const retry = setInterval(attach, 200);
      document.addEventListener('DOMContentLoaded', attach, {once: true});
      setTimeout(() => {
        clearInterval(retry);
        output.querySelector('.sp-entity-pending')?.classList.remove('sp-entity-pending');
      }, 10000);
    }
  }

  // Start as soon as the server-rendered result card exists.
  if (document.readyState === 'loading' && !document.querySelector('.search_page > [data-glpi-search-container] .search-display-data')) {
    document.addEventListener('DOMContentLoaded', init, {once: true});
  } else init();
})();
