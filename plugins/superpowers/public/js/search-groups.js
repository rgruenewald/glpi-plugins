(() => {
  'use strict';

  const german = /^de(?:[-_]|$)/i.test(document.documentElement.lang);
  const t = (en, de) => german ? de : en;

  function element(tag, classes, text = '') {
    const node = document.createElement(tag);
    node.className = classes;
    node.textContent = text;
    return node;
  }

  function button(label, action, classes = 'btn btn-outline-secondary') {
    const node = element('button', classes, label);
    node.type = 'button';
    node.addEventListener('click', action);
    return node;
  }

  // Keep the text authoritative. Never rebuild a partial or ambiguous configuration.
  function parse(raw) {
    let data;
    try {
      data = JSON.parse(raw);
    } catch {
      throw new Error(t('Invalid JSON. Check quotes, commas and brackets.', 'Ungültiges JSON. Anführungszeichen, Kommas und Klammern prüfen.'));
    }
    if (!data || typeof data !== 'object' || Array.isArray(data)
        || Object.keys(data).some(key => !['landing', 'groups'].includes(key))
        || ('groups' in data && !Array.isArray(data.groups))) {
      throw new Error(t('Use an object with optional landing and groups fields.', 'Ein Objekt mit den optionalen Feldern landing und groups verwenden.'));
    }
    // JSON.parse collapses duplicate keys and PHP rejects floating-point IDs (even 1.0).
    let keys = 0;
    for (const [token] of raw.matchAll(/"(?:[^"\\]|\\.)*"\s*:?|-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?/g)) {
      if (token.endsWith(':')) keys++;
      if (!token.startsWith('"') && /[.eE]/.test(token)) {
        throw new Error(t('Use integer IDs without decimals or exponents.', 'Ganze IDs ohne Nachkommastellen oder Exponenten verwenden.'));
      }
    }
    if ('landing' in data && (!Number.isSafeInteger(data.landing) || data.landing < 0)) {
      throw new Error(t('Set landing to 0 or a positive search ID.', 'Für landing 0 oder eine positive Such-ID angeben.'));
    }
    const seen = new Set();
    for (const [index, group] of (data.groups || []).entries()) {
      if (typeof group?.label !== 'string' || /[\uD800-\uDFFF]/u.test(group.label)
          || !Array.isArray(group.ids) || Object.keys(group).length !== 2) {
        throw new Error(t('Expected label (text) and ids (list) in group ', 'Erwartet: label (Text) und ids (Liste) in Gruppe ') + (index + 1));
      }
      for (const id of group.ids) {
        if (!Number.isSafeInteger(id) || id < 1) {
          throw new Error(t('Use positive integer IDs in group ', 'Positive ganzzahlige IDs verwenden in Gruppe ') + (index + 1));
        }
        if (seen.has(id)) throw new Error(t('Assign each search only once: #', 'Jede Suche nur einmal zuordnen: #') + id);
        seen.add(id);
      }
    }
    if (keys !== Object.keys(data).length + 2 * (data.groups?.length || 0)) {
      throw new Error(t('Remove duplicate JSON keys.', 'Doppelte JSON-Schlüssel entfernen.'));
    }
    return data;
  }

  function init() {
    const root = document.getElementById('sp-group-editor');
    const raw = document.getElementById('sp-searches');
    const advanced = document.getElementById('sp-advanced');
    if (!root || !raw || !advanced) return;
    const searches = JSON.parse(root.dataset.searches);
    const name = id => searches[id] ? searches[id] + ' (#' + id + ')' : '#' + id;
    const error = element('div', 'text-danger mt-1');
    error.id = 'sp-searches-error';
    error.setAttribute('role', 'alert');
    raw.setAttribute('aria-errormessage', error.id);
    raw.after(error);
    const section = root.closest('details');
    const serverError = raw.getAttribute('aria-invalid') === 'true';
    function reveal() {
      if (section) section.open = true;
    }
    root.addEventListener('invalid', reveal, true);
    raw.addEventListener('invalid', () => {
      reveal();
      advanced.open = true;
    });
    let data;
    const demo = document.getElementById('sp-sidebar-demo');
    function updateDemo(event) {
      if (!demo) return;
      const fields = raw.form.elements;
      demo.classList.toggle('sp-dense', fields.sidebar_compact.checked);
      demo.classList.toggle('sp-no-totals', !fields.sidebar_counts.checked);
      const panel = demo.querySelector('.sp-sidebar-window');
      const wide = fields.sidebar_width.checked;
      panel.classList.toggle('sp-remember', wide);
      if (event?.target === fields.sidebar_width && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
        panel.getAnimations().forEach(animation => animation.cancel());
        panel.animate([{width:'72%'}, {width:'100%',offset:.4}, {width:'100%',offset:.65}, {width:wide ? '100%' : '72%'}], {duration:1550});
      }
      const mode = fields.sidebar_filter.value;
      demo.querySelector('[data-filter-sample]').hidden = mode === 'never' || (mode === 'auto' && Object.keys(searches).length < 8);
      const memory = [];
      if (fields.sidebar_width.checked) memory.push(t('width', 'Breite'));
      if (fields.sidebar_visibility.checked) memory.push(t('open or closed state', 'geöffneter Zustand'));
      demo.querySelector('[data-memory]').textContent = t('Example counts. ', 'Beispielzahlen. ')
        + (memory.length ? t('Remembered: ', 'Gespeichert: ') + memory.join(', ') : t('No layout saved.', 'Keine Speicherung der Ansicht.'));
    }
    if (demo) {
      raw.form.addEventListener('change', updateDemo);
      updateDemo();
    }

    function validate(message = '') {
      // Textarea newlines are submitted as CRLF; WorkspaceSettings limits bytes, not characters.
      if (!message && new TextEncoder().encode(raw.value.replace(/\n/g, '\r\n')).length > 12000) {
        message = t('Shorten the JSON to 12,000 bytes or less.', 'JSON auf höchstens 12.000 Byte kürzen.');
      }
      error.textContent = message;
      raw.setCustomValidity(message);
      raw.setAttribute('aria-invalid', String(Boolean(message)));
      if (message) {
        reveal();
        advanced.open = true;
      }
    }

    function sync(focus) {
      raw.value = JSON.stringify(data);
      validate();
      raw.dispatchEvent(new Event('change', {bubbles:true}));
      if (focus) {
        render();
        document.getElementById(focus)?.focus();
        raw.dispatchEvent(new Event('sp-group-commit', {bubbles:true}));
      }
    }

    // Preserve stored assignments outside the current administrator's scope.
    const unavailable = new Map();
    const legacyLabels = new Set();
    let originalLanding = 0;
    function checkAssignments(config, initial) {
      if (initial) originalLanding = config.landing ?? 0;
      if ('landing' in config && config.landing !== originalLanding) {
        throw new Error(t('Change the start view under Start page.', 'Die Startansicht unter „Startseite“ ändern.'));
      }
      const remaining = new Set(unavailable.keys());
      for (const [index, group] of (config.groups || []).entries()) {
        if (initial) legacyLabels.add(group.label);
        if (!/[^\0\s]/.test(group.label) || (/[\r\n\v\f\u0085\u2028\u2029]/.test(group.label) && !legacyLabels.has(group.label))) {
          throw new Error(t('Enter a single-line name for group ', 'Einzeiligen Namen eingeben für Gruppe ') + (index + 1));
        }
        if (!group.ids.length) throw new Error(t('Add a filter to group ', 'Mindestens einen Filter hinzufügen zu Gruppe ') + (index + 1));
        for (const id of group.ids) {
          if (Object.hasOwn(searches, id)) continue;
          if (initial) unavailable.set(id, group.label);
          if (unavailable.get(id) !== group.label) {
            throw new Error(t('Ticket filter not available for this group: #', 'Ticketfilter für diese Gruppe nicht verfügbar: #') + id);
          }
          remaining.delete(id);
        }
      }
      if (remaining.size) throw new Error(t('Keep unavailable filter in its original group: #', 'Nicht verfügbaren Filter in seiner Gruppe belassen: #') + remaining.values().next().value);
    }

    function load(initial = false) {
      root.replaceChildren();
      document.getElementById('sp-group-preview')?.replaceChildren();
      try {
        data = parse(raw.value);
        checkAssignments(data, initial === true);
      } catch (problem) {
        validate(problem.message);
        return;
      }
      validate();
      render();
    }

    function render() {
      root.replaceChildren();
      const groups = data.groups || [];
      const owners = new Map();
      groups.forEach((group, i) => group.ids.forEach(id => owners.set(id, i)));
      const ids = new Set(Object.keys(searches).map(Number).filter(id => Number.isSafeInteger(id) && id > 0));
      const preview = document.getElementById('sp-group-preview');
      preview?.replaceChildren();
      function sample(title, items) {
        if (!preview) return;
        const heading = element('div', 'fw-semibold mb-1', title);
        preview.append(heading);
        for (const id of items) {
          const item = element('div', 'ps-3 mb-2', searches[id] || '#' + id);
          if (demo) item.append(element('em', '', String(1 + id % 17)));
          if (!preview.querySelector('.sp-example')) item.classList.add('sp-example');
          preview.append(item);
        }
        return heading;
      }
      let drag;
      const targets = new Map();
      function draggable(node, item) {
        // Touch browsers do not reliably emit native HTML drop events.
        if (node.classList.contains('sp-grip')) {
          let hovered;
          function clear() {
            hovered?.classList.remove('border-primary');
            hovered = null;
          }
          node.addEventListener('pointerdown', event => {
            if (event.pointerType === 'touch' && event.isPrimary) node.setPointerCapture(event.pointerId);
          });
          node.addEventListener('pointermove', event => {
            if (!node.hasPointerCapture(event.pointerId)) return;
            clear();
            if (event.clientY < 70 || event.clientY > innerHeight - 80) {
              window.scrollBy(0, event.clientY < 70 ? -16 : 16);
            }
            const hit = document.elementFromPoint(event.clientX, event.clientY);
            hovered = hit?.closest(item.kind === 'group' ? 'fieldset.sp-branch' : '.sp-leaf, .sp-branch');
            hovered?.classList.add('border-primary');
          });
          node.addEventListener('pointerup', event => {
            if (node.hasPointerCapture(event.pointerId)) targets.get(hovered)?.[item.kind]?.(item.value);
            clear();
          });
          node.addEventListener('lostpointercapture', clear);
        }
        node.draggable = true;
        node.addEventListener('dragstart', event => {
          drag = item;
          event.dataTransfer.setData('text/plain', node.id);
          event.dataTransfer.effectAllowed = 'move';
        });
        node.addEventListener('dragend', () => { drag = null; });
      }
      function target(node, kind, place) {
        if (!targets.has(node)) targets.set(node, {});
        targets.get(node)[kind] = place;
        node.addEventListener('dragover', event => {
          if (drag?.kind !== kind) return;
          event.preventDefault();
          event.stopPropagation();
          node.classList.add('border-primary');
        });
        node.addEventListener('dragleave', () => node.classList.remove('border-primary'));
        node.addEventListener('drop', event => {
          if (drag?.kind !== kind) return;
          event.preventDefault();
          event.stopPropagation();
          node.classList.remove('border-primary');
          place(drag.value);
          drag = null;
        });
      }
      function assign(id, group, index) {
        const source = groups[owners.get(id)];
        if (source) source.ids.splice(source.ids.indexOf(id), 1);
        group?.ids.splice(index ?? group.ids.length, 0, id);
        sync('sp-search-' + id);
      }

      function action(symbol, title, run) {
        const control = button(symbol, run, 'sp-tree-action');
        control.title = title;
        control.setAttribute('aria-label', title);
        return control;
      }
      function grip(item, label, list, index, focus) {
        const node = element('span', 'sp-grip', '⠿');
        node.tabIndex = 0;
        node.title = t('Drag or use Alt + Up/Down', 'Ziehen oder Alt + ↑/↓') + ': ' + label;
        node.setAttribute('aria-label', node.title);
        node.addEventListener('keydown', event => {
          if (!event.altKey || !['ArrowUp','ArrowDown'].includes(event.key)) return;
          event.preventDefault();
          const to = index + (event.key === 'ArrowUp' ? -1 : 1);
          if (to < 0 || to >= list.length) return;
          [list[index], list[to]] = [list[to], list[index]];
          sync(focus(to));
        });
        draggable(node, item);
        return node;
      }
      const toolbar = element('div', 'sp-tree-heading');
      const create = action('+', t('Add group', 'Gruppe hinzufügen'), () => {
        data.groups = groups;
        groups.push({label:'', ids:[]});
        sync('sp-label-' + (groups.length - 1));
      });
      create.id = 'sp-add-group';
      create.disabled = !ids.size;
      toolbar.append(element('strong', '', t('Search filters', 'Suchfilter')), create);
      root.append(toolbar);
      groups.forEach((group, i) => {
        const block = element('fieldset', 'sp-branch');
        const groupName = t('Group ', 'Gruppe ') + (i + 1);
        const heading = sample(group.label || groupName, group.ids);
        const header = element('div', 'sp-tree-heading');
        const handle = grip({kind:'group', value:i}, groupName, groups, i, n => 'sp-handle-' + n);
        handle.id = 'sp-handle-' + i;
        target(block, 'group', source => {
          groups.splice(i, 0, ...groups.splice(source, 1));
          sync('sp-handle-' + i);
        });
        target(block, 'search', id => assign(id, group));
        const label = element('input', 'form-control');
        label.type = 'text';
        label.addEventListener('keydown', event => {
          if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            label.blur();
          }
        });
        label.id = 'sp-label-' + i;
        label.placeholder = t('Group name', 'Gruppenname');
        label.setAttribute('aria-label', label.placeholder);
        label.value = group.label;
        const plus = action('+', t('Add filter', 'Filter hinzufügen') + ': ' + groupName, () => {
          footer.hidden = !footer.hidden;
          plus.setAttribute('aria-expanded', String(!footer.hidden));
          if (!footer.hidden) picker.focus();
        });
        plus.id = 'sp-plus-' + i;
        const remove = t('Remove', 'Entfernen') + ': ';
        const drop = action('×', remove + groupName, () => {
          if (group.ids.length && !window.confirm(t('Remove group and its assignments?', 'Gruppe und ihre Zuordnungen entfernen?'))) return;
          groups.splice(i, 1);
          sync(groups.length ? 'sp-label-' + Math.min(i, groups.length - 1) : 'sp-add-group');
        });
        header.append(handle, element('i','ti ti-folder'), label, plus, drop);
        const hint = element('div', 'text-danger');
        function checkName() {
          hint.textContent = /[^\s\0]/.test(group.label) ? '' : t('Enter a group name.', 'Gruppennamen eingeben.');
          label.setCustomValidity(hint.textContent);
        }
        checkName();
        label.addEventListener('input', () => {
          group.label = label.value;
          if (heading) heading.textContent = group.label || groupName;
          checkName();
          sync();
        });
        label.addEventListener('change', () => raw.dispatchEvent(new Event('sp-group-commit', {bubbles:true})));
        block.append(header, hint);
        group.ids.forEach((id, j) => {
          const row = element('div', 'sp-leaf');
          row.id = 'sp-search-' + id;
          row.tabIndex = -1;
          const item = {kind:'search', value:id};
          const handle = grip(item, name(id), group.ids, j, () => 'sp-grip-' + id);
          handle.id = 'sp-grip-' + id;
          const title = element('span', 'text-break', name(id));
          if (ids.has(id)) draggable(title, item);
          else {
            handle.draggable = false;
            handle.style.pointerEvents = 'none';
          }
          target(row, 'search', source => assign(source, group, j));
          row.append(handle, title, action('×', remove + name(id), () => {
            group.ids.splice(j, 1);
            sync('sp-plus-' + i);
          }));
          block.append(row);
        });
        const picker = element('select', 'form-select w-100');
        picker.add(new Option(t('Choose a search', 'Suche auswählen'), ''));
        for (const id of ids) {
          const owner = owners.get(id);
          if (owner === i) continue;
          const source = owner === undefined ? '' : ' · ' + (groups[owner].label || t('Group ', 'Gruppe ') + (owner + 1));
          picker.add(new Option(name(id) + source, id));
        }
        picker.id = 'sp-picker-' + i;
        picker.setAttribute('aria-label', t('Choose a search', 'Suche auswählen') + ': ' + groupName);
        picker.options[0].disabled = true;
        picker.required = !group.ids.length;
        picker.addEventListener('change', () => {
          if (picker.value) assign(Number(picker.value), group);
        });
        plus.disabled = picker.options.length === 1;
        const footer = element('div', 'sp-assignment');
        footer.hidden = Boolean(group.ids.length);
        plus.setAttribute('aria-expanded', String(!footer.hidden));
        picker.addEventListener('invalid', () => {
          footer.hidden = false;
          plus.setAttribute('aria-expanded', 'true');
        });
        footer.append(picker);
        block.append(footer);
        root.append(block);

      });
      const other = t('Other searches', 'Weitere Suchen');
      const available = [...ids].filter(id => !owners.has(id));
      if (available.length) sample(other, available);
      if (demo && !preview.childElementCount) {
        preview.append(element('div', 'fw-semibold', 'Service Desk'));
        for (const text of [t('Open tickets', 'Offene Tickets'), t('Assigned to me', 'Mir zugewiesen')]) {
          const row = element('div', 'ps-3', text);
          row.append(element('em', '', String(preview.childElementCount * 4)));
          preview.append(row);
        }
      }
      if (preview && !preview.childElementCount) {
        preview.append(element('p', 'text-secondary mb-0', t('Save a shared ticket search in GLPI to group it here.', 'Speichern Sie in GLPI eine gemeinsame Ticketsuche, um sie hier zu gruppieren.')));
      }
      const list = element('div', 'sp-branch');
      list.append(element('h4', 'mb-2', other));
      target(list, 'search', id => assign(id, null));
      for (const id of available) {
        const row = element('div', 'd-flex gap-2 flex-wrap align-items-center mb-2');
        row.id = 'sp-search-' + id;
        row.tabIndex = -1;
        const handle = element('span', 'sp-grip', '⠿');
        const title = element('span', 'text-break', name(id));
        draggable(handle, {kind:'search', value:id});
        draggable(title, {kind:'search', value:id});
        row.append(handle, title);
        list.append(row);
      }
      if (available.length) root.append(list);
      if (!ids.size) root.append(element('p', 'form-hint', t('No shared ticket searches available.', 'Keine gemeinsamen Ticketsuchen verfügbar.')));
    }

    raw.addEventListener('input', load);
    raw.form.addEventListener('reset', () => setTimeout(load));
    load(!serverError);
    advanced.open = serverError || !raw.validity.valid;
    if (serverError) raw.setAttribute('aria-invalid', 'true');
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
