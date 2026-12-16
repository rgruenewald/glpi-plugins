// node --test plugins/superpowers/tests/search-groups.test.mjs (Playwright Chromium, no GLPI server)
import {test, before, after} from 'node:test';
import assert from 'node:assert/strict';
import {fileURLToPath} from 'node:url';
import {chromium} from 'playwright';

let browser;
before(async () => { browser = await chromium.launch(); });
after(async () => { await browser?.close(); });

async function editor(t, initial = '{}') {
  const page = await browser.newPage({viewport: {width: 390, height: 844}});
  t.after(() => page.close());
  page.setDefaultTimeout(2000);
  await page.setContent(`<form id="superpowers-settings">
    <div id="sp-group-editor" data-searches='{"5":"A <img>","9":"B"}'></div>
    <details open id="sp-advanced"><summary>JSON</summary><textarea name="searches" id="sp-searches"></textarea></details>
  </form>`);
  const raw = page.locator('#sp-searches');
  await raw.fill(initial);
  await page.addScriptTag({path: fileURLToPath(new URL('../public/js/search-groups.js', import.meta.url))});
  return {page, raw, data: async () => JSON.parse(await raw.inputValue()),
    valid: () => page.locator('form').evaluate(form => form.checkValidity())};
}

test('add, name, reorder and move without dropping unknown IDs or empty source groups', async t => {
  const {page, raw, data, valid} = await editor(t, '{"landing":99,"groups":[{"label":"First","ids":[42,5]}]}');
  const click = name => page.getByRole('button', {name, exact: true}).click();
  assert.equal(await raw.isVisible(), false);
  assert.equal(await page.getByLabel('Start view').inputValue(), '99');
  assert.equal(await page.locator('img').count(), 0);
  await click('Move up: A <img> (#5)');
  assert.deepEqual((await data()).groups[0].ids, [5, 42]);
  await click('Add group');
  assert.equal(await valid(), false);
  await page.keyboard.type('Second');
  await page.locator('#sp-picker-1').selectOption('5');
  assert.deepEqual((await data()).groups[0].ids, [5, 42]);
  await click('Move here');
  assert.equal(await valid(), true);
  await click('Move up: Group 2');
  assert.deepEqual(await data(), {landing:99, groups:[{label:'Second',ids:[5]}, {label:'First',ids:[42]}]});
  await page.locator('#sp-picker-0').selectOption('42');
  await click('Move here');
  assert.equal(await valid(), false);
  await click('Remove: Group 2');
  await click('Remove: #42');
  await page.getByLabel('Start view').selectOption('9');
  assert.deepEqual(await data(), {landing:9, groups:[{label:'Second',ids:[5]}]});
  assert.equal(await valid(), true);
});

test('invalid advanced text remains intact and blocks stale visual edits until fixed', async t => {
  const {page, raw, valid} = await editor(t, '{');
  assert.equal(await raw.isVisible(), true);
  for (const value of ['{', '[]', '{"landing":1.0}', '{"landing":1,"landing":2}', '{"extra":1}',
    '{"groups":[{"label":"One","ids":[2,2]}]}', '{"groups":[{"label":"One","ids":[-1]}]}']) {
    await raw.fill(value);
    assert.equal(await valid(), false);
    assert.equal(await raw.inputValue(), value);
    assert.equal(await page.locator('#sp-group-editor button').count(), 0);
    assert.ok(await page.locator('#sp-searches-error').textContent());
  }
  const fixed = ' { "groups" : [{"label":"A: 1.0","ids":[9]}] } ';
  await raw.fill(fixed);
  assert.equal(await valid(), true);
  assert.equal(await raw.inputValue(), fixed);
  assert.equal(await page.getByLabel('Group name').inputValue(), 'A: 1.0');
  await page.getByLabel('Group name').fill('   ');
  assert.equal(await valid(), false);
  await page.getByLabel('Group name').fill('s');
  assert.equal(await valid(), true);
  await page.getByLabel('Group name').fill('ä'.repeat(6100));
  assert.equal(await valid(), false);
  assert.match(await raw.inputValue(), /ä{6100}/);
});
