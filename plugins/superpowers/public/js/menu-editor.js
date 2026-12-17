(() => {
  'use strict';
  const t = (en, de) => /^de(?:[-_]|$)/i.test(document.documentElement.lang) ? de : en;
  function node(tag, name, text) {
    const n = document.createElement(tag);
    n.className = name;
    if (text) n.textContent = text;
    if (tag === 'button') n.type = 'button';
    return n;
  }
  function init(editor, entries) {
    const input = editor.querySelector('[name=menu_items]');
    const ids = input.value ? input.value.split(',') : [];
    const canvas = editor.querySelector('[data-menu-canvas]');
    const bar = node('div', 'sp-menu-bar');
    const pins = node('div', 'sp-pins');
    const add = node('button', 'sp-add-pin', '+');
    const title = t('Add menu item', 'Menüpunkt hinzufügen');
    add.setAttribute('aria-label', title);
    add.title = title;
    const all = node('button', 'sp-all-links');
    all.title = t('GLPI menu', 'GLPI-Menü');
    all.setAttribute('aria-label', all.title);
    all.append(node('i', 'ti ti-apps'));
    const action = node('span', 'sp-ticket-action', t('+ New ticket', '+ Neues Ticket'));
    const secondary = node('div', 'sp-menu-secondary', t('Home   /   Helpdesk   /   Tickets', 'Startseite   /   Helpdesk   /   Tickets'));
    const status = node('span', 'visually-hidden');
    status.setAttribute('role', 'status');
    bar.append(node('b', '', 'GLPI'), pins, all, action, node('i', 'ti ti-search'), node('i', 'ti ti-user-circle'));
    const panel = node('div', 'sp-menu-picker');
    panel.hidden = true;
    const search = node('input', 'form-control');
    search.type = 'search';
    search.placeholder = t('Search menu …', 'Menü durchsuchen …');
    search.setAttribute('aria-label', title);
    const close = node('button', 'btn btn-sm', t('Close', 'Schließen'));
    const list = node('div', 'sp-menu-list');
    panel.append(search, close, list);
    canvas.append(bar, secondary, panel, status);
    function density() {
      secondary.hidden = editor.querySelector('[value=compact]').checked;
      if (secondary.hidden) bar.insertBefore(action, bar.querySelector('.ti-search'));
      else secondary.append(action);
    }
    editor.querySelectorAll('[name=header_mode]').forEach(radio => radio.addEventListener('change', density));
    density();
    let full = false;
    function choices() {
      list.replaceChildren();
      const filter = search.value.toLocaleLowerCase().trim();
      for (const [id, entry] of entries) {
        if ((!full && ids.includes(id)) || !(entry.section + ' ' + entry.label).toLocaleLowerCase().includes(filter)) continue;
        const item = node(full ? 'a' : 'button', 'sp-menu-choice');
        item.dataset.key = id;
        item.append(node('small', 'text-secondary', entry.section), node('i', entry.icon || 'ti ti-link'), document.createTextNode(entry.label));
        if (full) {
          item.href = entry.link.href;
          item.target = '_blank';
          item.rel = 'noopener';
        } else item.onclick = () => {
          ids.push(id);
          search.value = '';
          commit();
          search.focus();
        };
        list.append(item);
      }
      if (!list.childElementCount) list.textContent = t('No more matches', 'Keine weiteren Treffer');
    }
    function picker(trigger) {
      if (!panel.hidden && trigger === (full ? all : add)) trigger = null;
      const previous = full ? all : add;
      panel.hidden = !trigger;
      add.setAttribute('aria-expanded', String(trigger === add));
      all.setAttribute('aria-expanded', String(trigger === all));
      if (!trigger) return previous.focus();
      full = trigger === all;
      search.value = '';
      choices();
      search.focus();
    }
    add.onclick = () => picker(add);
    all.onclick = () => picker(all);
    close.onclick = () => picker(null);
    search.oninput = choices;
    panel.onkeydown = e => {
      if (e.key === 'Escape') { e.preventDefault(); picker(null); }
      if (e.target === search && e.key === 'Enter') { e.preventDefault(); list.querySelector('button')?.click(); }
    };
    function commit() {
      input.value = ids.join(',');
      render();
      if (!panel.hidden) choices();
      input.dispatchEvent(new Event('change', {bubbles:true}));
      status.textContent = ids.map(id => entries.get(id)?.label).filter(Boolean).join(', ');
    }
    function move(from, to) {
      if (to < 0 || from === to || to >= ids.length) return;
      ids.splice(to, 0, ids.splice(from, 1)[0]);
      commit();
      pins.children[to].firstChild.focus();
    }
    function render() {
      pins.replaceChildren();
      for (const [i, id] of ids.entries()) {
        const entry = entries.get(id);
        const chip = node('span', 'sp-pin');
        chip.dataset.key = id;
        if (!entry) {
          chip.textContent = t('Unavailable', 'Nicht verfügbar');
          pins.append(chip);
          continue;
        }
        const grip = node('button', 'sp-pin-grip');
        grip.title = entry.label + ' · ' + t('Move: Alt + arrow keys', 'Verschieben: Alt + Pfeiltasten');
        grip.setAttribute('aria-keyshortcuts', 'Alt+ArrowLeft Alt+ArrowRight');
        grip.append(node('i', 'ti ti-grip-vertical'), node('i', entry.icon || 'ti ti-link'), document.createTextNode(entry.label));
        grip.onkeydown = e => {
          if (!e.altKey || !['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
          e.preventDefault();
          move(i, i + (e.key === 'ArrowRight' ? 1 : -1));
        };
        let target, preview, origin;
        function stopDrag() {
          preview?.remove();
          chip.classList.remove('sp-moving');
          target?.classList.remove('sp-drop');
          target = preview = origin = null;
        }
        grip.onpointerdown = e => {
          if (!e.isPrimary || e.button !== 0) return;
          grip.setPointerCapture(e.pointerId);
          origin = {x: e.clientX, y: e.clientY, rect: chip.getBoundingClientRect()};
        };
        grip.onpointermove = e => {
          if (!origin || !grip.hasPointerCapture(e.pointerId)) return;
          const dx = e.clientX - origin.x, dy = e.clientY - origin.y;
          if (!preview) {
            if (Math.hypot(dx, dy) < 3) return;
            preview = node('div', 'sp-menu-bar sp-drag-preview');
            preview.inert = true;
            preview.setAttribute('aria-hidden', 'true');
            preview.style.width = origin.rect.width + 'px';
            preview.append(chip.cloneNode(true));
            document.body.append(preview);
            chip.classList.add('sp-moving');
          }
          preview.style.transform = 'translate(' + (origin.rect.left + dx) + 'px,' + (origin.rect.top + dy) + 'px)';
          target?.classList.remove('sp-drop');
          target = document.elementFromPoint(e.clientX, e.clientY)?.closest('.sp-pin');
          if (target !== chip) target?.classList.add('sp-drop');
        };
        grip.onlostpointercapture = grip.onpointercancel = stopDrag;
        grip.onpointerup = e => {
          if (!grip.hasPointerCapture(e.pointerId)) return;
          const to = target ? ids.indexOf(target.dataset.key) : -1;
          stopDrag();
          move(i, to);
        };
        const remove = node('button', 'sp-remove-pin', '×');
        remove.setAttribute('aria-label', t('Remove ', 'Entfernen: ') + entry.label);
        remove.onclick = () => {
          ids.splice(i, 1);
          commit();
          add.focus();
        };
        chip.append(grip, remove);
        pins.append(chip);
      }
      pins.append(add);
    }
    render();
    input.disabled = false;
  }
  document.addEventListener('sp-menu-ready', event => init(event.target, event.detail), {once:true});
})();
