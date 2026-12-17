const assert = require('node:assert/strict');
const { before, after, test } = require('node:test');
const { chromium } = require('playwright');

let browser;
before(async () => { browser = await chromium.launch(); });
after(async () => browser?.close());

async function open(t, html) {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    t.after(() => page.close());
    page.setDefaultTimeout(3000);
    await page.setContent('<main id="superpowers-settings">' + html + '</main>');
    await page.evaluate(() => {
        window.sent = [];
        window.fetch = async (_, { body }) => {
            window.sent.push(Object.fromEntries(body));
            return new Response(JSON.stringify({ saved: true }));
        };
    });
    for (const script of ['modules.js','autosave.js']) {
        await page.addScriptTag({path: require.resolve('../public/js/' + script)});
    }
    return page;
}
const canLeave = page => page.evaluate(() => window.dispatchEvent(new Event('beforeunload', { cancelable: true })));
const saved = page => page.waitForSelector('#sp-save-status.bg-success');

test('failed preferences block other entities until the failed row is saved', async t => {
    const page = await open(t, '<form data-autosave data-sp-preferences><table>' + [1,2].map(n =>
        '<tr><td><input type="checkbox" name="prefs['+n+'][notify]"></td></tr>').join('') + '</table></form>');
    await page.evaluate(() => {
        window.fetch = async (_, {body}) => {
            window.sent.push(Object.fromEntries(body));
            return new Response(JSON.stringify({saved: window.sent.length > 1, preferences:document.querySelector('form').outerHTML}));
        };
    });
    await page.locator('input').first().check();
    await page.waitForSelector('#sp-save-status.bg-danger');
    assert.equal(await page.locator('tr').last().evaluate(row => row.inert), true);
    await page.getByRole('button', {name:'Retry'}).click();
    await saved(page);
    assert.equal(await page.locator('tr').last().evaluate(row => row.inert), false);
    assert.deepEqual(await page.evaluate(() => window.sent.map(s => s['prefs[1][notify]'])), ['on', 'on']);
});

test('layout reload waits for failed saves to be retried', async t => {
    const page = await open(t, '<form data-autosave><input name="header_mode" type="checkbox"></form>');
    await page.evaluate(() => {
        const success = window.fetch;
        window.fetch = async () => {
            window.fetch = success;
            return new Response(JSON.stringify({ saved: false }));
        };
    });
    await page.check('[name=header_mode]');
    await page.waitForSelector('#sp-save-status.bg-danger');
    assert.equal(await canLeave(page), false);
    await Promise.all([page.waitForNavigation(), page.getByRole('button', {name:'Retry'}).click()]);
});

test('serializes global and entity edits and coalesces queued changes', async t => {
    const page = await open(t, '<form data-autosave><input name="waiting" type="checkbox"></form>' +
        '<form data-autosave><select name="creation[0]"><option>standard</option><option>exclusive</option></select></form>');
    await page.evaluate(() => {
        const send = window.fetch;
        window.fetch = (...args) => {
            const result = send(...args);
            return window.sent.length === 1 ? new Promise(resolve => { window.complete = () => resolve(result); }) : result;
        };
    });
    await page.check('input');
    await page.selectOption('select', 'exclusive');
    await page.selectOption('select', 'standard');
    assert.equal(await canLeave(page), false);
    assert.equal(await page.evaluate(() => window.sent.length), 1);
    await page.evaluate(() => window.complete());
    await saved(page);
    assert.deepEqual(await page.evaluate(() => window.sent), [
        {waiting:'on', inline_save:'1'}, {'creation[0]':'standard', inline_save:'1'},
    ]);
    assert.equal(await canLeave(page), true);
});

test('failed writes stay visible until a successful retry', async t => {
    const page = await open(t, '<form data-autosave><input type="checkbox" name="waiting"></form>');
    await page.evaluate(() => {
        const send = window.fetch;
        window.fetch = () => { window.fetch = send; return new Response('{"saved":false,"message":"Not saved"}'); };
    });
    await page.check('input');
    await page.getByText('Not saved').waitFor();
    assert.equal(await canLeave(page), false);
    await page.getByRole('button', {name:'Retry'}).click();
    await saved(page);
    assert.equal(await canLeave(page), true);
});

test('manual JSON is not sent by switches and profiles have independent form owners', async t => {
    const page = await open(t, '<form class="sp-detail" data-autosave><input name="overview" value="1" type="checkbox">' +
        '<section data-depends="overview"><input type="checkbox" name="profiles[]" value="7" form="details"></section>' +
        '<textarea id="sp-searches" name="searches">{}</textarea><button type="button" data-save-json hidden>Save</button></form>' +
        '<form data-autosave id="details" hidden><input type="hidden" name="feature" value="details"></form>');
    assert.equal(await page.isVisible('section'), false);
    await page.fill('textarea', '{"groups":[]}');
    await page.check('[name=overview]');
    await page.check('section input');
    assert.equal(await canLeave(page), false);
    await page.click('[data-save-json]');
    await saved(page);
    assert.deepEqual(await page.evaluate(() => window.sent), [
        {overview:'1', inline_save:'1'}, {'profiles[]':'7',feature:'details',inline_save:'1'},
        {overview:'1',searches:'{"groups":[]}',inline_save:'1'},
    ]);
});
