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

  function field(parent, control, label, id) {
    control.id = id;
    const caption = element('label', 'form-label', label);
    caption.htmlFor = id;
    parent.append(caption, control);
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
      if (focus) {
        render();
        document.getElementById(focus)?.focus();
      }
    }

    function load() {
      root.replaceChildren();
      try {
        data = parse(raw.value);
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
      if (data.landing) ids.add(data.landing);
      for (const id of owners.keys()) ids.add(id);
      const landing = element('select', 'form-select w-100 mb-3');
      landing.add(new Option(t('Ticket list', 'Ticketliste'), '0'));
      for (const id of ids) landing.add(new Option(name(id), id));
      landing.value = String(data.landing || 0);
      landing.addEventListener('change', () => {
        data.landing = Number(landing.value);
        sync('sp-landing');
      });
      field(root, landing, t('Start view', 'Startansicht'), 'sp-landing');

      function actions(row, list, index, label, focus, remove) {
        const controls = element('div', 'd-flex gap-1');
        function move(step, arrow, title) {
          const target = index + step;
          const control = button(arrow, () => {
            [list[index], list[target]] = [list[target], list[index]];
            sync(focus(target));
          });
          control.disabled = target < 0 || target >= list.length;
          control.title = title;
          control.setAttribute('aria-label', title + ': ' + label);
          controls.append(control);
        }
        move(-1, '↑', t('Move up', 'Nach oben'));
        move(1, '↓', t('Move down', 'Nach unten'));
        const drop = button('×', remove, 'btn btn-outline-danger');
        drop.title = t('Remove', 'Entfernen');
        drop.setAttribute('aria-label', drop.title + ': ' + label);
        controls.append(drop);
        row.append(controls);
      }

      groups.forEach((group, i) => {
        const block = element('fieldset', 'border rounded p-2 mb-2');
        const groupName = t('Group ', 'Gruppe ') + (i + 1);
        block.append(element('legend', 'fs-4 mb-2', groupName));
        const header = element('div', 'd-flex flex-wrap gap-2 align-items-end');
        const box = element('div', 'flex-fill');
        const label = element('textarea', 'form-control');
        label.rows = 1;
        label.value = group.label;
        field(box, label, t('Group name', 'Gruppenname'), 'sp-label-' + i);
        header.append(box);
        actions(header, groups, i, groupName, n => 'sp-label-' + n, () => {
          if (group.ids.length && !window.confirm(t('Remove group and its assignments?', 'Gruppe und ihre Zuordnungen entfernen?'))) return;
          groups.splice(i, 1);
          sync(groups.length ? 'sp-label-' + Math.min(i, groups.length - 1) : 'sp-add-group');
        });
        const hint = element('div', 'text-danger');
        function checkName() {
          hint.textContent = /[^\s\0]/.test(group.label) ? '' : t('Enter a group name.', 'Gruppennamen eingeben.');
          label.setCustomValidity(hint.textContent);
        }
        checkName();
        label.addEventListener('input', () => {
          group.label = label.value;
          checkName();
          sync();
        });
        block.append(header, hint);
        group.ids.forEach((id, j) => {
          const row = element('div', 'd-flex flex-wrap gap-2 align-items-center justify-content-between border-bottom py-2');
          row.id = 'sp-search-' + id;
          row.tabIndex = -1;
          row.append(element('span', 'text-break', name(id)));
          actions(row, group.ids, j, name(id), () => row.id, () => {
            group.ids.splice(j, 1);
            sync('sp-picker-' + i);
          });
          block.append(row);
        });
        const picker = element('select', 'form-select w-100');
        picker.add(new Option(t('Choose a search', 'Suche auswählen'), ''));
        for (const id of ids) {
          const owner = owners.get(id);
          if (owner === i) continue;
          const source = owner === undefined ? '' : t(' · Group ', ' · Gruppe ') + (owner + 1);
          picker.add(new Option(name(id) + source, id));
        }
        const add = button(t('Assign', 'Zuordnen'), () => {
          const id = Number(picker.value);
          const source = groups[owners.get(id)];
          if (source) source.ids.splice(source.ids.indexOf(id), 1);
          group.ids.push(id);
          sync('sp-picker-' + i);
        });
        const note = element('div', 'form-hint');
        function update() {
          const owner = owners.get(Number(picker.value));
          add.disabled = !picker.value;
          add.textContent = owner === undefined ? t('Assign', 'Zuordnen') : t('Move here', 'Hierher verschieben');
          picker.setCustomValidity(group.ids.length ? '' : t('Assign a search or remove this group.', 'Eine Suche zuordnen oder diese Gruppe entfernen.'));
          note.textContent = picker.validationMessage;
          if (owner !== undefined) note.textContent = t('Currently in group ', 'Derzeit in Gruppe ') + (owner + 1) + ': ' + groups[owner].label;
        }
        picker.addEventListener('change', update);
        update();
        const footer = element('div', 'mt-2');
        field(footer, picker, t('Saved search', 'Gespeicherte Suche'), 'sp-picker-' + i);
        footer.append(note, add);
        block.append(footer);
        root.append(block);
      });
      if (!ids.size) {
        root.append(element('p', 'form-hint', t('No shared ticket searches available.', 'Keine gemeinsamen Ticketsuchen verfügbar.')));
      }
      const create = button(t('Add group', 'Gruppe hinzufügen'), () => {
        data.groups = groups;
        groups.push({label: '', ids: []});
        sync('sp-label-' + (groups.length - 1));
      }, 'btn btn-outline-primary mb-2');
      create.id = 'sp-add-group';
      root.append(create);
    }

    raw.addEventListener('input', load);
    raw.form.addEventListener('reset', () => setTimeout(load));
    load();
    advanced.open = serverError || !raw.validity.valid;
    if (serverError) raw.setAttribute('aria-invalid', 'true');
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
