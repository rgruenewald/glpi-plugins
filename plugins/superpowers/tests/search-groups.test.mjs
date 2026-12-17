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
  assert.equal(await page.getByLabel('Start view').count(), 0);
  assert.equal(await page.locator('img').count(), 0);
  assert.equal(await page.getByRole('button', {name:/Move up|Move down/}).count(), 0);
  await page.locator('#sp-grip-5').press('Alt+ArrowUp');
  assert.deepEqual((await data()).groups[0].ids, [5, 42]);
  await click('Add group');
  assert.equal(await valid(), false);
  await page.keyboard.type('Second');
  await page.keyboard.press('Enter');
  assert.equal(await page.locator('#sp-label-1').getAttribute('type'), 'text');
  await page.locator('#sp-picker-1').selectOption('5');
  assert.deepEqual((await data()).groups[0].ids, [42]);
  assert.equal(await page.locator('#sp-picker-1').isVisible(), false);
  assert.equal(await valid(), true);
  await page.locator('#sp-handle-1').dragTo(page.locator('#sp-handle-0'));
  assert.deepEqual(await data(), {landing:99, groups:[{label:'Second',ids:[5]}, {label:'First',ids:[42]}]});
  await click('Add filter: Group 1');
  assert.ok(await page.locator('#sp-picker-0').isVisible());
  await page.locator('#sp-search-9 .sp-grip').dragTo(page.locator('#sp-handle-0'));
  assert.deepEqual((await data()).groups[0].ids,[5,9]);
  assert.equal(await page.locator('div.sp-branch').count(), 0);
  await page.locator('#sp-grip-9').dragTo(page.locator('#sp-search-5'));
  assert.deepEqual((await data()).groups[0].ids,[9,5]);
  await page.locator('#sp-handle-0').dragTo(page.locator('#sp-handle-1'));
  assert.deepEqual(await data(), {landing:99,groups:[{label:'First',ids:[42]},{label:'Second',ids:[9,5]}]});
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
  for (const value of ['{"groups":[{"label":"Missing","ids":[99999]}]}', '{"groups":[{"label":"Empty","ids":[]}]}', '{"groups":[{"label":"  ","ids":[5]}]}']) {
    await raw.fill(value);
    assert.equal(await valid(), false);
    assert.equal(await raw.getAttribute('aria-invalid'), 'true');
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
