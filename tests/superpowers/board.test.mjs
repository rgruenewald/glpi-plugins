// Isolated GLPI form and browser events; no server or npm dependencies.
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {runInNewContext} from 'node:vm';

const source = readFileSync(new URL('../../plugins/superpowers/public/js/overview.js', import.meta.url), 'utf8');

function render({lang = 'en', saved, storage, action = '/front/ticket.php?criteria[0][link]=AND&criteria[0][field]=12&criteria[0][value]=open&sort[0]=19&start=20'} = {}) {
  const origin = 'https://glpi.invalid';
  const location = {origin, pathname: '/front/ticket.php', assign(url) { this.target = new URL(url, origin); }};
  const native = {
    action: new URL(action, origin).href,
    querySelector(selector) {
      if (selector.includes('savedsearches_id')) return {value: saved};
      if (selector.includes('is_deleted')) return {value: '0'};
    },
  };
  const output = {querySelector() {}, addEventListener() {}};
  const container = {
    querySelector(selector) { return selector === '.search-display-data' ? output : native; },
    prepend(form) { this.form = form; },
  };
  const document = {
    documentElement: {lang}, addEventListener() {}, querySelectorAll: () => [],
    querySelector(selector) {
      if (selector.startsWith('meta')) return {content: JSON.stringify({user: 72})};
      if (selector.startsWith('.search_page')) return container;
    },
    createElement() {
      return {
        dataset: {}, setAttribute() {}, append(...children) { this.children = children; },
        addEventListener(type, handler) { this[type] = handler; },
      };
    },
  };
  runInNewContext(source, {
    document, location, window: {}, URL, URLSearchParams, setInterval() {},
    sessionStorage: storage, MutationObserver: class { observe() {} },
  });
  const form = container.form;
  const [input, search, filter, reset] = form.children;
  return {
    input, reset, location, search,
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
