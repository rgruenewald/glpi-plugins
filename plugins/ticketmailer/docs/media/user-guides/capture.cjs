const { chromium } = require('playwright');
const { mkdtempSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { join } = require('node:path');

// Use an existing synthetic ticket in the documented local test stack.
const base = 'http://127.0.0.1:8080';
const ticket = process.env.TICKET_ID;

async function ready(page, mode) {
  await page.waitForFunction(mode => {
    const panel = document.querySelector('#ticketmailer-dock [data-ticketmailer-panel=' + mode + ']:not([hidden])');
    return panel?.getClientRects().length && [...panel.querySelectorAll('textarea')].some(field => {
      const editor = window.tinymce?.get(field.id);
      return editor?.initialized && editor.getElement() === field && editor.getBody()?.isConnected;
    });
  }, mode);
}

(async () => {
  if (!/^[1-9]\d*$/.test(ticket || '')) throw new Error('Set TICKET_ID to an existing synthetic ticket');
  const output = mkdtempSync(join(tmpdir(), 'ticketmailer-guide-'));
  console.log('Private capture output:', output);
  const browser = await chromium.launch();
  try {
    const viewport = { width: 1440, height: 1080 };
    const context = await browser.newContext({ viewport, recordVideo: { dir: output, size: viewport } });
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    await page.goto(base);
    await page.locator('#login_name').fill(process.env.GLPI_USER || 'glpi');
    await page.locator('#login_password').fill(process.env.GLPI_PASSWORD || 'glpi');
    await page.locator('[name=submit]').click();
    await page.locator('#login_name').waitFor({ state: 'hidden' });
    await page.goto(base + '/front/ticket.form.php?id=' + ticket);
    const lang = /^de/i.test(await page.locator('html').getAttribute('lang') || '') ? 'de' : 'en';
    const german = lang === 'de';
    await page.locator('.ticketmailer-action-reply').click();
    const dock = page.locator('#ticketmailer-dock');
    await ready(page, 'email');
    const form = dock.locator('.ticketmailer-compose');
    await form.locator('input[id$=recipients_to-input]').fill('customer@example.test');
    await form.locator('input[id$=recipients_cc-input]').fill('support@example.test');
    await form.locator('[name=subject]').fill(german ? 'Ihr Ersatzgerät ist abholbereit' : 'Your replacement device is ready');
    const editor = form.frameLocator('iframe.tox-edit-area__iframe').locator('body');
    const body = german
      ? 'Guten Tag Alex, Ihr Ersatzgerät ist eingerichtet und abholbereit. Antworten Sie auf diese E-Mail, wenn Sie Hilfe bei der Übergabe benötigen.'
      : 'Hello Alex, your replacement device is set up and ready for collection. Please reply to this email if you need help arranging the handover.';
    await editor.fill(body);
    await dock.screenshot({ path: join(output, 'compose-' + lang + '.png') });
    console.log('clip-start', await page.evaluate(() => performance.now()));
    await page.waitForTimeout(1000); // Keep each mode readable in the raw video.
    await dock.locator('[data-delivery-mode][value=internal_note]').check();
    await ready(page, 'internal_note');
    await dock.screenshot({ path: join(output, 'internal-note-' + lang + '.png') });
    await page.waitForTimeout(1000);
    await dock.locator('[data-delivery-mode][value=email]').check();
    await ready(page, 'email');
    if ((await editor.textContent()).trim() !== body) throw new Error('Email draft not retained');
    await page.waitForTimeout(1000);
    await dock.locator('.ticketmailer-dock-header > .btn-close').click();
    await dock.waitFor({ state: 'detached' });
    await page.goto(base + '/plugins/ticketmailer/front/new.php');
    await page.locator('[name=subject]').fill(german ? 'Wartungstermin abstimmen' : 'Arrange a maintenance appointment');
    await page.screenshot({ path: join(output, 'new-email-' + lang + '.png'), fullPage: true });
    await context.close();
    console.log('Captured', lang, 'dock and new email for ticket', ticket, 'without submitting either form');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
