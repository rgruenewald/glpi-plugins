const assert = require('node:assert/strict');
const { test } = require('node:test');
const { chromium } = require('playwright');

test('menu edits use available native entries, retain missing keys and keep the original menu reachable', async t => {
    const browser = await chromium.launch();
    t.after(() => browser.close());
    const page = await browser.newPage({ viewport: {width: 1280, height: 800} });
    page.setDefaultTimeout(2500);
    await page.route('http://example.test/**', route => route.fulfill({ contentType:'text/html', body:
        '<meta name="sp-shortcuts" content="tickets,knowledge"><div class="topbar" style="width:340px">' +
        '<ul class="navbar-nav" id="menu_example"><li><span class="dropdown-header">Assets</span>' +
        '<a class="dropdown-item" href="/glpi/front/ticket.php">Tickets</a>' +
        '<a class="dropdown-item" href="/glpi/front/computer.php">Computers</a>' +
        '<a class="dropdown-item" href="/glpi/plugins/example/front/list.php">Plugin assets</a></li></ul></div>' +
        '<form><div id="sp-menu-editor"><input type="hidden" disabled name="menu_items" value="tickets,knowledge">' +
        '<input type="radio" name="header_mode" value="compact" checked><div data-menu-canvas></div></div></form>' }));
    await page.goto('http://example.test/glpi/front/ticket.php');
    await page.evaluate(() => { window.bootstrap = { Dropdown: {} }; window.CFG_GLPI = { root_doc: '/glpi' }; });
    await page.addStyleTag({content: '.navbar-nav{display:flex;margin:0;padding:0;list-style:none} .nav-link{padding:10px}'});
    await page.addStyleTag({path:require.resolve('../public/css/navigation.css')});
    for (const script of ['menu-editor', 'navigation']) {
        await page.addScriptTag({path:require.resolve('../public/js/' + script + '.js')});
    }
    const fallback = page.locator('.sp-navigation button');
    assert.equal(await fallback.innerText(), '');
    assert.equal(await fallback.getAttribute('aria-label'), 'GLPI menu');
    assert.equal(await page.locator('.sp-pins .sp-pin:last-of-type + .sp-add-pin').count(), 1);
    await page.click('.sp-add-pin');
    assert.equal(await page.locator('.sp-menu-choice[data-key=tickets]').count(), 0);
    assert.equal(await page.locator('.sp-navigation a').count(), 1);
    await page.fill('input[type=search]', 'Computers');
    await page.click('.sp-menu-choice');
    const input = page.locator('[name=menu_items]');
    const computer = (await input.inputValue()).split(',')[2];
    assert.match(computer, /^m[0-9a-f]{16}$/);
    await page.fill('input[type=search]', 'Plugin assets');
    await page.click('.sp-menu-choice');
    const grip = page.locator('.sp-pin-grip').last();
    const box = await grip.boundingBox();
    await page.mouse.move(box.x + 5, box.y + 5);
    await page.mouse.down();
    await page.mouse.move(box.x + 45, box.y - 20);
    const ghost = page.locator('.sp-drag-preview');
    assert.ok(await ghost.isVisible());
    assert.match(await ghost.innerText(), /Plugin assets/);
    const start = await ghost.boundingBox();
    await page.mouse.move(box.x + 75, box.y - 20);
    assert.equal((await ghost.boundingBox()).x - start.x, 30);
    await page.mouse.up();
    assert.equal(await ghost.count(), 0);
    await grip.press('Alt+ArrowLeft');
    const ids = (await input.inputValue()).split(',');
    assert.deepEqual(ids.slice(0, 2), ['tickets', 'knowledge']);
    assert.equal(ids[3], computer);
    await input.evaluate(n => n.form.dispatchEvent(new CustomEvent('sp-menu-saved', {detail:n.value})));
    assert.equal(await page.locator('.sp-navigation a').count(), 3);
    await page.click('.sp-navigation button');
    assert.equal(await page.locator('#menu_example').isVisible(), true);
    await page.click('.sp-back button');
    assert.equal(await page.locator('#menu_example').isVisible(), false);
    assert.equal(await page.locator('#menu_example a').count(), 3);
    await page.locator('.sp-remove-pin').last().click();
    assert.equal((await input.inputValue()).includes(computer), false);
});
