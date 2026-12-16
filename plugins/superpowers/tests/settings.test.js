const assert = require('node:assert/strict');
const { before, after, test } = require('node:test');
const { chromium } = require('playwright');

let browser;
before(async () => { browser = await chromium.launch(); });
after(async () => browser?.close());

async function open(t, html, script) {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    t.after(() => page.close());
    page.setDefaultTimeout(2500);
    await page.setContent(html);
    await page.addScriptTag({ path: require.resolve('../public/js/' + script) });
    return page;
}

const footer = '<button type="submit">Save</button><span data-unsaved hidden>Changed</span><span data-result></span>';
const mailer = `<div id="superpowers-settings" data-error="Not confirmed">
    <form><input type="checkbox" name="waiting">${footer}</form>
    <form id="creation-2"><select name="creation[0]"><option>standard</option><option>exclusive</option></select>${footer}</form>
    <form><select name="notificationtemplates_id"><option>0</option><option>10</option></select>${footer}</form>
</div>`;
const canLeave = page => page.evaluate(() => window.dispatchEvent(new Event('beforeunload', { cancelable: true })));

test('creation changes, reverts and Select2 edits without native events guard navigation', async t => {
    const page = await open(t, mailer, 'settings.js');
    const mode = page.locator('#creation-2 select');
    assert.equal(await canLeave(page), true);
    await mode.selectOption('exclusive');
    assert.equal(await canLeave(page), false);
    await mode.selectOption('standard');
    assert.equal(await canLeave(page), true);
    await page.locator('select').last().evaluate(field => { field.value = '10'; });
    assert.equal(await canLeave(page), false);
    await page.evaluate(() => window.dispatchEvent(new Event('pageshow')));
    assert.equal(await page.locator('[data-unsaved]:visible').count(), 1);
});

test('saving preserves other sections and only acknowledges confirmed values', async t => {
    const page = await open(t, mailer, 'settings.js');
    await page.evaluate(() => {
        window.fetch = async (_, { body }) => {
            window.sent = Object.fromEntries(body);
            return new Response(JSON.stringify({ saved: true, message: 'Saved' }));
        };
    });
    await page.locator('select').last().evaluate(field => { field.value = '10'; });
    await page.check('[name=waiting]');
    await page.locator('button').first().click();
    await page.getByText('Saved', { exact: true }).waitFor();
    assert.deepEqual(await page.evaluate(() => window.sent), { waiting: 'on', inline_save: '1' });
    assert.equal(await page.locator('select').last().inputValue(), '10');
    assert.equal(await canLeave(page), false);
    await page.locator('select').last().selectOption('0');
    assert.equal(await canLeave(page), true);
    await page.uncheck('[name=waiting]');
    await page.locator('#creation-2 select').selectOption('exclusive');
    await page.evaluate(() => { window.fetch = async () => new Response('Error', { status: 500 }); });
    await page.locator('button').first().click();
    await page.getByText('Not confirmed').waitFor();
    assert.equal(await page.locator('[data-unsaved]:visible').count(), 2);
    assert.equal(await canLeave(page), false);
});

test('incomplete views, agent scope, landing and blocked notifications stay distinct', async t => {
    const page = await open(t, `<form id="superpowers-settings">
        <input type="hidden" name="complete"><input name="logo" value="default">
        <input type="checkbox" name="modules[workspace]" checked><small data-scope="workspace"></small><span></span>
        <input type="checkbox" name="overview"><input type="checkbox" name="details" checked>
        <input type="checkbox" name="modules[navigation]" checked><small data-scope="navigation"></small><span></span>
        <input type="checkbox" name="landing"><input type="checkbox" name="navigation" checked>
        <input type="checkbox" name="modules[notifications]" checked><small data-scope="notifications"></small><span></span>
        <div data-conflict></div><div id="sp-group-editor"></div><span data-unsaved hidden></span>
        <a href="#sp-profiles">Profiles</a><details id="sp-profiles"><summary>Agents</summary>
        <label><input type="checkbox" name="agent_profiles[]">Support</label></details></form>`, 'modules.js');
    const state = key => page.locator('[data-scope=' + key + '] + span').textContent();
    assert.equal(await state('workspace'), 'Incomplete');
    assert.equal(await state('notifications'), 'Blocked');
    await page.check('[name=overview]');
    assert.equal(await state('workspace'), 'Incomplete');
    await page.click('a');
    assert.equal(await page.evaluate(() => document.activeElement.tagName), 'SUMMARY');
    await page.getByLabel('Support').check();
    assert.equal(await state('workspace'), 'Active');
    assert.equal(await page.locator('[data-scope=navigation]').textContent(), 'Shortcuts · Support');
    await page.check('[name=landing]');
    assert.equal(await page.locator('[data-scope=navigation]').textContent(), 'Shortcuts · Tickets at sign-in · Support');
    await page.uncheck('[name="modules[notifications]"]');
    assert.equal(await state('notifications'), 'Off');
    assert.equal(await page.locator('[data-conflict]').isVisible(), false);
});
