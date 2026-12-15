const { test, expect } = require('@playwright/test');
const { compose, useComposeModalFallback } = require('./status-helpers');
let ticket;
test.beforeEach(() => {
  ticket = JSON.parse(compose('exec', '-T', '--user', 'www-data', 'glpi', 'php', '/usr/local/bin/e2e-fixture.php', 'basic')).ticket;
});

for (const width of [1440, 390]) {
  test('email menus and internal note keep controls aligned at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 1000 });
    await page.goto('/');
    await page.locator('#login_name').fill('glpi');
    await page.locator('#login_password').fill('glpi');
    await page.locator('[name=submit]').click();
    await page.goto('/front/ticket.form.php?id=' + ticket);
    await useComposeModalFallback(page);
    await page.locator('.ticketmailer-action-reply').click();
    const modal = page.locator('[data-ticketmailer-compose-modal][id$=_email]');
    const email = modal.locator('.ticketmailer-mail-row--followup-meta');
    const note = modal.locator('.ticketmailer-note-options > .row');
    async function geometry(toolbar, selector) {
      return toolbar.evaluate((row, selector) => {
        const parent = row.getBoundingClientRect();
        return [...row.querySelectorAll(selector)].filter(el => el.getBoundingClientRect().width).map(el => {
          const box = el.getBoundingClientRect();
          return { x: box.x - parent.x, y: box.y - parent.y, width: box.width, height: box.height };
        });
      }, selector);
    }
    for (let cycle = 0; cycle < 2; cycle++) {
      await modal.locator('[data-delivery-mode][value=email]').check();
      await modal.locator('.ticketmailer-tools summary').click();
      await expect(email).toBeVisible();
      const mailBoxes = await geometry(email, '.ticketmailer-mail-field');
      expect(mailBoxes).toHaveLength(2);
      await expect(modal.locator('[data-ticketmailer-email-knowledge]')).toBeVisible();
      await modal.locator('.ticketmailer-options > summary').click();
      await expect(email).toBeHidden();
      await expect(modal.locator('.ticketmailer-options .select2-container').first()).toBeVisible();
      await modal.locator('[data-delivery-mode][value=internal_note]').check();
      await expect(note.locator('.ticketmailer-note-template')).toBeVisible();
      // Native fields use a different DOM order; compare semantic order.
      const noteBoxes = [];
      for (const cls of ['template', 'solution-template', 'source', 'knowledge']) {
        noteBoxes.push((await geometry(note, '.ticketmailer-note-' + cls))[0]);
      }
      for (const boxes of [mailBoxes, noteBoxes]) {
        for (const [i, box] of boxes.entries()) {
          expect(box.width).toBeGreaterThan(0);
          expect(box.height).toBeGreaterThan(0);
          if (!i) continue;
          const previous = boxes[i - 1];
          if (width > 640) {
            expect(Math.abs(box.y - previous.y)).toBeLessThan(2);
            expect(box.x).toBeGreaterThanOrEqual(previous.x + previous.width - 1);
          } else {
            expect(box.y).toBeGreaterThanOrEqual(previous.y + previous.height - 1);
            // The native knowledge button aligns to the right of the source field.
            expect(Math.abs(box.x + box.width - previous.x - previous.width)).toBeLessThan(2);
          }
        }
      }
    }
  });
}
