const { test, expect } = require('@playwright/test');
const { compose, openDock } = require('./status-helpers');
let ticket;
test.beforeEach(() => {
  ticket = JSON.parse(compose('exec', '-T', '--user', 'www-data', 'glpi', 'php', '/usr/local/bin/e2e-fixture.php', 'basic')).ticket;
});

for (const width of [1920, 1440, 390]) {
  test('email menus and internal note keep controls aligned at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 1000 });
    await page.goto('/');
    await page.locator('#login_name').fill('glpi');
    await page.locator('#login_password').fill('glpi');
    await page.locator('[name=submit]').click();
    await page.goto('/front/ticket.form.php?id=' + ticket);
    const dock = await openDock(page);
    const email = dock.locator('.ticketmailer-mail-row--followup-meta');
    const note = dock.locator('.ticketmailer-note-options > .row');
    async function checkGrid(row, fields, columns) {
      const bounds = await row.boundingBox();
      const boxes = [];
      for (const field of fields) {
        await expect(field).toBeVisible();
        const box = await field.boundingBox();
        expect(box.x).toBeGreaterThanOrEqual(bounds.x - 1);
        expect(box.x + box.width).toBeLessThanOrEqual(bounds.x + bounds.width + 1);
        if (boxes.length % columns) {
          const left = boxes.at(-1);
          expect(Math.abs(box.y + box.height / 2 - left.y - left.height / 2)).toBeLessThan(2);
          expect(box.x).toBeGreaterThanOrEqual(left.x + left.width - 1);
        }
        if (boxes.length >= columns) {
          const above = boxes[boxes.length - columns];
          expect(box.y).toBeGreaterThanOrEqual(above.y + above.height - 1);
          expect(Math.abs(box.x + box.width - above.x - above.width)).toBeLessThan(2);
        }
        boxes.push(box);
      }
    }
    for (let cycle = 0; cycle < 2; cycle++) {
      await dock.locator('[data-delivery-mode][value=email]').check();
      await dock.locator('.ticketmailer-tools summary').click();
      await expect(email).toBeVisible();
      const templates = email.locator('.ticketmailer-mail-field');
      await expect(templates).toHaveCount(2);
      // Each template needs 17rem in the dropdown, independent of the viewport.
      const mailColumns = await email.evaluate(row => {
        const css = getComputedStyle(row);
        const available = row.clientWidth - parseFloat(css.paddingLeft) - parseFloat(css.paddingRight);
        return available >= 34 * parseFloat(getComputedStyle(document.documentElement).fontSize) + parseFloat(css.columnGap) ? 2 : 1;
      });
      if (width === 390) expect(mailColumns).toBe(1);
      await checkGrid(email, await templates.all(), mailColumns);
      await expect(dock.locator('[data-ticketmailer-email-knowledge]')).toBeVisible();
      await dock.locator('.ticketmailer-options > summary').click();
      await expect(email).toBeHidden();
      await expect(dock.locator('.ticketmailer-options .select2-container').first()).toBeVisible();
      await dock.locator('[data-delivery-mode][value=internal_note]').check();
      await expect(note.locator('.ticketmailer-note-template')).toBeVisible();
      const compact = await dock.evaluate(el => el.clientWidth < 44 * parseFloat(getComputedStyle(document.documentElement).fontSize));
      // In a narrow desktop dock the native source precedes the appended solution template.
      const order = compact && width > 640
        ? ['template', 'source', 'solution-template', 'knowledge']
        : ['template', 'solution-template', 'source', 'knowledge'];
      await checkGrid(note, order.map(cls => note.locator('.ticketmailer-note-' + cls)), compact ? 2 : 4);
    }
  });
}
