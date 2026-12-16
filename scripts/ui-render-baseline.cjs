#!/usr/bin/env node
// Run with PLAYWRIGHT_MODULE pointing to an installed playwright package.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = process.env.BASE_URL || 'http://127.0.0.1:8080';
const ticket = Number(process.env.TICKET_ID || 137);
const runs = Number(process.env.SAMPLES || 10);

async function measure(page, control, mode) {
  // Start at the actual click, not at the start of Playwright's actionability checks.
  await control.evaluate((element, mode) => {
    element.addEventListener('click', () => {
      const start = performance.now();
      window.superpowersMeasurement = new Promise((resolve) => {
        function check() {
          const panel = document.querySelector('#superpowers-dock [data-superpowers-initialized] '
            + '[data-superpowers-panel=' + mode + ']:not([hidden])');
          const ready = panel?.getClientRects().length && [...panel.querySelectorAll('textarea')].some((field) => {
            const editor = window.tinymce?.get(field.id);
            return editor?.initialized && editor.getElement() === field && editor.getBody()?.isConnected;
          });
          if (ready) return requestAnimationFrame(() => requestAnimationFrame(() => resolve(performance.now() - start)));
          if (performance.now() - start > 10000) return resolve(null);
          requestAnimationFrame(check);
        }
        requestAnimationFrame(check);
      });
    }, { capture: true, once: true });
  }, mode);
  await control.click();
  const elapsed = await page.evaluate(() => window.superpowersMeasurement);
  if (!Number.isFinite(elapsed)) throw new Error('Dock editor readiness timeout: ' + mode);
  return elapsed;
}

function summarize(values) {
  const sorted = [...values].sort((a, b) => a - b);
  return {
    samples_ms: values.map(n => +n.toFixed(1)),
    median_ms: +sorted[Math.floor(sorted.length / 2)].toFixed(1),
    p95_ms: +sorted[Math.ceil(sorted.length * .95) - 1].toFixed(1)
  };
}

(async () => {
  const browser = await chromium.launch({ headless: true });
  const result = { base, ticket, samples: runs, browser: browser.version(), host: 'dock', measurements: [] };
  try {
    for (const viewport of [{ width: 1440, height: 1000 }, { width: 390, height: 844 }]) {
      const page = await browser.newPage({ viewport });
      page.setDefaultTimeout(5000);
      await page.goto(base);
      await page.locator('#login_name').fill(process.env.GLPI_USER || 'glpi');
      await page.locator('#login_password').fill(process.env.GLPI_PASSWORD || 'glpi');
      await page.locator('[name=submit]').click();
      await page.locator('#login_name').waitFor({ state: 'hidden' });
      await page.goto(base + '/front/ticket.form.php?id=' + ticket);
      await page.waitForLoadState('networkidle');
      const reply = page.locator('.superpowers-action-reply');
      const dock = page.locator('#superpowers-dock');
      const close = dock.locator('.superpowers-dock-header > .btn-close')
        .or(page.locator('.superpowers-dock-switch > .btn-close')).filter({ visible: true });
      const samples = {};
      const record = (name, value) => (samples[name] ||= []).push(value);
      for (let i = 0; i < runs; i++) {
        record(i === 0 ? 'first_open_editor' : 'reopen_editor', await measure(page, reply, 'email'));
        record('internal_note', await measure(page, dock.locator('[data-delivery-mode][value=internal_note]'), 'internal_note'));
        record('email_mode', await measure(page, dock.locator('[data-delivery-mode][value=email]'), 'email'));
        await close.click();
        await dock.waitFor({ state: 'detached' });
      }
      result.measurements.push({ viewport, actions: Object.fromEntries(Object.entries(samples).map(([key, values]) => [key, summarize(values)])) });
      await page.close();
    }
    console.log(JSON.stringify(result, null, 2));
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
