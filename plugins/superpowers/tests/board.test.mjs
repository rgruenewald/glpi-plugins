// Isolated GLPI form and browser events; no server or npm dependencies.
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {runInNewContext} from 'node:vm';

const source = readFileSync(new URL('../public/js/overview.js', import.meta.url), 'utf8');

function render({lang = 'en', saved, storage, view, sidebar, user = 72, action = '/front/ticket.php?criteria[0][link]=AND&criteria[0][field]=12&criteria[0][value]=open&sort[0]=19&start=20'} = {}) {
  const origin = 'https://glpi.invalid';
  const location = {origin, pathname: '/front/ticket.php', assign(url) { this.target = new URL(url, origin); }};
  const native = {
    action: new URL(action, origin).href,
    querySelector(selector) {
      if (selector.includes('savedsearches_id')) return {value: saved};
      if (selector.includes('is_deleted')) return {value: '0'};
    },
  };
  let now = 0;
  let tick;
  const output = {isConnected: true, querySelector(selector) {
    if (selector.startsWith('.show-saved-searches')) return sidebar?.toggle;
    return selector === 'table.search-results';
  }, addEventListener() {}};
  const container = {
    querySelector(selector) {
      if (selector === '.search-display-data') return output;
      if (selector.includes('form.search-form-container') && action) return native;
    },
    prepend(form) { this.form = form; },
  };
  const document = {
    documentElement: {lang}, addEventListener() {}, querySelectorAll: () => [],
    querySelector(selector) {
      if (selector.startsWith('meta')) return {content: JSON.stringify({user})};
      if (selector.startsWith('.search_page')) return container;
      if (selector === '.saved-searches-panel.ticket') return sidebar?.panel;
    },
    createElement() {
      return {
        dataset: {}, setAttribute() {}, removeAttribute() {}, focus() {}, append(...children) { this.children = children; },
        addEventListener(type, handler) { this[type] = handler; },
      };
    },
  };
  runInNewContext(source, {
    document, location, window: {jQuery: () => ({data: () => ({getView: () => view})})}, URL, URLSearchParams,
    navigator: {onLine: true}, Date: {now: () => now},
    setInterval(callback) { tick = callback; }, clearInterval() { tick = null; },
    sessionStorage: storage, localStorage: storage, matchMedia: sidebar?.matchMedia,
    MutationObserver: class {
      constructor(callback) { this.callback = callback; }
      observe(target) { if (target === sidebar?.panel) target.changed = this.callback; }
    },
  });
  const form = container.form;
  const [input, search, filter, reset] = form.children;
  return {
    input, reset, location, search, filter,
    idle() { now += 15000; tick?.(); },
    submit(term, grouped = false) {
      input.value = term;
      form.submit({submitter: grouped ? filter : search, preventDefault() {}});
      return location.target.searchParams;
    },
  };
}

test('global ID search includes all statuses and excludes deleted tickets', () => {
  const page = render();
  assert.equal(page.search.textContent, 'Search');
  const params = page.submit('#456');
  assert.equal(params.get('criteria[0][value]'), 'all');
  assert.equal(params.get('criteria[1][field]'), '2');
  assert.equal(params.get('criteria[1][value]'), '456');
  assert.equal(params.get('is_deleted'), '0');
  assert.equal(params.has('start'), false);
});

test('filter preserves criteria and sort; reset works without storage', () => {
  const page = render({lang: 'de_DE'});
  assert.equal(page.search.textContent, 'Suchen');
  const params = page.submit('A & B', true);
  assert.equal(params.get('criteria[0][criteria][0][value]'), 'open');
  assert.equal(params.get('criteria[1][criteria][1][link]'), 'OR');
  assert.equal(params.get('criteria[1][criteria][1][field]'), '21');
  assert.equal(params.get('sort[0]'), '19');
  assert.equal(params.has('start'), false);
  const result = render({action: page.location.target});
  assert.equal(result.input.value, 'A & B');
  result.reset.click();
  assert.equal(result.location.target.searchParams.get('criteria[0][value]'), 'open');
});

test('empty input restores the original saved search', () => {
  const storage = new Map();
  storage.getItem = storage.get;
  storage.setItem = storage.set;
  storage.removeItem = storage.delete;
  const page = render({storage, saved: '67'});
  page.submit('example');
  const result = render({action: page.location.target, storage});
  result.submit(' ');
  assert.equal(result.location.target.pathname, '/front/savedsearch.php');
  assert.equal(result.location.target.searchParams.get('id'), '67');
  assert.equal(storage.size, 0);
});

test('missing or unrelated form disables filtering but still allows a global search', () => {
  for (const action of [null, '/front/user.php?criteria[0][field]=2', 'https://other.invalid/front/ticket.php?criteria[0][field]=2', '/front/ticket.php']) {
    const page = render({action});
    assert.equal(page.filter.disabled, true);
    assert.equal(page.submit('123').get('criteria[1][value]'), '123');
  }
});

test('idle refresh requires history support and restores it even on a GLPI error', () => {
  let attempts = 0;
  const view = {refreshResults() { attempts++; throw new Error('incompatible API'); }};
  const page = render({view});
  page.idle();
  assert.equal(attempts, 0);
  view.push_history = true;
  page.idle();
  page.idle();
  assert.equal(attempts, 1);
  assert.equal(view.push_history, true);
});

test('desktop sidebar remembers visibility and width per user, mobile opens separately', () => {
  const storage = new Map();
  storage.getItem = storage.get;
  storage.setItem = storage.set;
  function sidebar(width, user = 72) {
    const classes = new Set(['d-none']);
    const toggle = {dataset: {}, classList: {add() {}}, setAttribute(k, v) { this[k] = v; }, focus() {}};
    const panel = {
      id: 'panel', addEventListener() {}, after(rail) { this.rail = rail; },
      style: {setProperty(name, value) { panel.offsetWidth = parseInt(value, 10); }},
      querySelector: s => s === '#itemtype-filtered' ? {querySelector() {}} : null,
      classList: {
        add: name => classes.add(name), contains: name => classes.has(name),
        toggle: (name, value) => value ? classes.add(name) : classes.delete(name),
      },
    };
    const matchMedia = query => ({matches: width >= Number(query.match(/\d+/)[0]), addEventListener() {}});
    render({storage, user, sidebar: {panel, toggle, matchMedia}});
    assert.equal(toggle['aria-controls'], 'panel');
    assert.equal(classes.has('pinned'), width >= 992);
    return {
      get width() { return panel.offsetWidth; },
      key(key) { panel.rail.keydown({key, preventDefault() {}}); },
      drag(delta, cancel = false) {
        const rail = panel.rail;
        rail.setPointerCapture = () => {};
        const pointer = {button: 0, isPrimary: true, pointerId: 1, clientX: 300};
        rail.pointerdown(pointer);
        rail.pointermove({...pointer, clientX: 300 + delta});
        if (!cancel) rail.pointerup(pointer);
        rail.lostpointercapture();
      },
      reset() { panel.rail.dblclick(); },
      get open() { return toggle['aria-expanded'] === 'true'; },
      click() {
        panel.classList.toggle('d-none', this.open);
        panel.changed();
      },
    };
  }
  const wide = sidebar(1440);
  assert.ok(wide.open);
  wide.key('ArrowRight');
  assert.equal(sidebar(1440).width, 256);
  assert.equal(sidebar(1440, 73).width, 240);
  wide.key('Home');
  assert.equal(wide.width, 240);
  wide.drag(90);
  assert.equal(sidebar(1440).width, 330);
  wide.drag(100, true);
  assert.equal(wide.width, 330);
  wide.drag(200);
  assert.equal(wide.width, 480);
  wide.drag(-500);
  assert.equal(wide.width, 220);
  wide.reset();
  assert.equal(sidebar(1440).width, 240);
  wide.click();
  assert.ok(!wide.open);
  assert.ok(!sidebar(1440).open);
  assert.ok(sidebar(1440, 73).open);
  const medium = sidebar(1080);
  assert.ok(!medium.open);
  medium.click();
  assert.ok(sidebar(1080).open);
  assert.ok(!sidebar(1080, 73).open);
  const narrow = sidebar(390);
  assert.ok(!narrow.open);
  narrow.click();
  assert.ok(narrow.open);
  assert.ok(!sidebar(390).open);
  assert.ok(sidebar(1080).open);
});

const details = readFileSync(new URL('../public/js/details.js', import.meta.url), 'utf8');

test('missing tab panes or unknown actions leave native navigation and footer alone', () => {
  const main = {dataset: {bsToggle: 'tab', bsTarget: '#main'}, closest() {}, getAttribute: () => 'Ticket'};
  const other = {...main, dataset: {bsToggle: 'tab', bsTarget: '#missing'}};
  const content = {contains: pane => pane === main};
  const tabs = {parentElement: {querySelector: () => content}, querySelector: () => main, querySelectorAll: () => [main, other]};
  const document = {
    documentElement: {lang: 'en'}, getElementById: id => id === 'main' ? main : null,
    querySelector(selector) {
      if (selector === '#navigationheader') return {querySelector() {}};
      if (selector === '.card-tabs > #tabspanel') return tabs;
      assert.fail('Unexpected DOM access: ' + selector);
    },
    createElement() { assert.fail('Must not replace native tabs'); },
  };
  const window = {bootstrap: {Dropdown() {}, Tab() {}}};
  runInNewContext(details, {document, window});
  other.dataset = {};
  runInNewContext(details, {document, window});
});
