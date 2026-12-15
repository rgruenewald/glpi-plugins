const { test, expect } = require('@playwright/test');
const { compose, useComposeModalFallback } = require('./status-helpers');
let ticket;
test.beforeEach(() => {
  ticket = JSON.parse(compose('exec', '-T', '--user', 'www-data', 'glpi', 'php', '/usr/local/bin/e2e-fixture.php', 'basic')).ticket;
});
async function login(page) {
  await page.goto('/');
  await page.locator('#login_name').fill('glpi');
  await page.locator('#login_password').fill('glpi');
  await page.locator('[name=submit]').click();
  await expect(page.locator('#login_name')).toHaveCount(0);
}
test('only email prefetches; a private note validates on switching to email', async ({page}) => {
  await login(page);
  const modes = [];
  let validations = 0;
  page.on('request', request => {
    const url = new URL(request.url());
    if (url.pathname.endsWith('/plugins/ticketmailer/front/compose.php')) modes.push(url.searchParams.get('initial_mode'));
    if (url.pathname.endsWith('/plugins/ticketmailer/ajax/validate_recipients.php')) validations++;
  });
  await Promise.all([
    page.waitForEvent('requestfinished', isEmailCompose),
    page.goto('/front/ticket.form.php?id=' + ticket),
  ]);
  await expect(page.locator('[data-ticketmailer-compose-modal]')).toHaveCount(3);
  // Observe the entire idle deadline (2s) and recipient debounce (200ms).
  await page.waitForTimeout(2500);
  const editors = await page.locator('[data-ticketmailer-compose-modal] .tox-tinymce, [data-ticketmailer-compose-modal] iframe.tox-edit-area__iframe').count();
  const noteForms = await page.locator('[data-ticketmailer-compose-modal] [data-ticketmailer-panel=internal_note] form').count();
  expect({modes, validations, editors, noteForms}).toEqual({modes: ['email'], validations: 0, editors: 0, noteForms: 0});
  await page.locator('.ticketmailer-action-dropdown .dropdown-toggle').click();
  await page.locator('.ticketmailer-action-internal_note').click();
  const modal = page.locator('.modal.show');
  await expect(modal.locator('[data-delivery-mode][value=internal_note]')).toBeChecked();
  await page.waitForTimeout(400);
  expect(modes).toEqual(['email', 'internal_note']);
  expect(validations).toBe(0);
  await modal.locator('[data-delivery-mode][value=email]').check();
  await expect.poll(() => validations).toBe(1);
  await page.waitForTimeout(400);
  expect(validations).toBe(1);
});

function isEmailCompose(request) {
  const url = new URL(request.url());
  return url.pathname.endsWith('/plugins/ticketmailer/front/compose.php')
    && url.searchParams.get('initial_mode') === 'email';
}
for (const viewport of [{width:1440,height:1000},{width:390,height:844}]) {
  test('prepares without opening, retains drafts and editor size ' + viewport.width, async ({page}) => {
    await page.setViewportSize(viewport);
    await login(page);
    const errors = [];
    const requests = [];
    page.on('pageerror', e => errors.push(e.message));
    page.on('request', request => { if (isEmailCompose(request)) requests.push(request); });
    const preload = () => Promise.all([
      page.waitForEvent('requestfinished', isEmailCompose),
      page.goto('/front/ticket.form.php?id=' + ticket),
    ]);
    await preload();
    await expect(page.locator('.ticketmailer-dock')).toHaveCount(0);
    await expect(page.locator('[data-ticketmailer-compose-modal][id$=_email]')).toBeHidden();
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
    const url = page.url();
    const reply = page.locator('.ticketmailer-action-reply');
    await reply.click();
    const dock = page.locator('#ticketmailer-dock');
    await expect(dock).toBeVisible();
    await expect(page.locator('.modal.show')).toHaveCount(0);
    await expect(dock.locator('.tox-tinymce').first()).toBeVisible();
    const box = await dock.locator('.tox-tinymce').first().boundingBox();
    expect(box.width).toBeGreaterThan(200);
    await dock.locator('[name=subject]').fill('Synthetic retained preload draft');
    await page.evaluate(() => {
      const form=document.querySelector('#ticketmailer-dock .ticketmailer-compose');
      tinymce.get(form.dataset.editorId).setContent('<p>Synthetic email draft</p>');
    });
    for(let i=0;i<5;i++) {
      await dock.locator('[data-delivery-mode][value=internal_note]').check();
      await expect(dock.locator('[data-ticketmailer-panel=internal_note] form')).toBeVisible();
      await dock.locator('[data-delivery-mode][value=email]').check();
      await dock.locator('[name=subject]').focus();
      await page.keyboard.press('Escape');
      await expect(dock).toBeHidden();
      await page.locator('.ticketmailer-action-reply').click();
    }
    await expect(dock.locator('[name=subject]')).toHaveValue('Synthetic retained preload draft');
    expect(await page.evaluate(() => {
      const form=document.querySelector('#ticketmailer-dock .ticketmailer-compose');
      return tinymce.get(form.dataset.editorId).getContent();
    })).toContain('Synthetic email draft');
    expect(page.url()).toBe(url);
    expect(requests).toHaveLength(1);
    expect(errors).toEqual([]);
    // A ticket navigation must not reuse the previous ticket's draft.
    await preload();
    await expect(page.locator('.ticketmailer-dock')).toHaveCount(0);
    await reply.click();
    await expect(dock.locator('[name=subject]')).not.toHaveValue('Synthetic retained preload draft');
    expect(requests).toHaveLength(2);
  });
}
test('early click shares the in-flight preload', async ({ page }) => {
  let requests = 0;
  let release;
  const held = new Promise(resolve => { release = resolve; });
  await page.route('**/plugins/ticketmailer/front/compose.php*', async route => {
    if (isEmailCompose(route.request())) {
      requests++;
      await held;
    }
    await route.continue();
  });
  await login(page);
  try {
    await Promise.all([
      page.waitForRequest(isEmailCompose),
      page.goto('/front/ticket.form.php?id=' + ticket),
    ]);
    await page.locator('.ticketmailer-action-reply').click();
    await expect(page.locator('#ticketmailer-dock .spinner-border')).toBeVisible();
  } finally {
    release();
  }
  await expect(page.locator('#ticketmailer-dock .ticketmailer-compose')).toBeVisible();
  expect(requests).toBe(1);
});

test('normal dock entry retries a failed prefetch', async ({page}) => {
  let requests = 0;
  let release;
  const held = new Promise(resolve => { release = resolve; });
  // Routing changes Chromium's cache behavior. Set it before the first navigation.
  await page.route('**/plugins/ticketmailer/front/compose.php*', async route => {
    if (!isEmailCompose(route.request())) return route.continue();
    requests++;
    if (requests === 1) return route.abort('failed');
    await held;
    await route.continue();
  });
  await login(page);
  try {
    const [failedPrefetch] = await Promise.all([
      page.waitForEvent('requestfailed', isEmailCompose),
      page.goto('/front/ticket.form.php?id=' + ticket, { waitUntil: 'domcontentloaded' }),
    ]);
    expect(failedPrefetch.failure()?.errorText).toBe('net::ERR_FAILED');
    // Let jQuery finish processing the failed XHR before triggering its retry.
    await page.waitForFunction(() => window.jQuery?.active === 0);
    expect(requests).toBe(1);
    await page.locator('.ticketmailer-action-reply').click();
    await expect.poll(() => requests).toBe(2);
    // Double click while loading must not start another request.
    await page.evaluate(() => document.querySelector('.ticketmailer-action-reply').click());
    expect(requests).toBe(2);
  } finally {
    release();
  }
  await expect(page.locator('#ticketmailer-dock .ticketmailer-compose')).toBeVisible();
  await expect(page.locator('.modal.show')).toHaveCount(0);
  expect(requests).toBe(2);
});

test('closing a loading modal retry keeps one reachable email draft', async ({page}) => {
  const first = Promise.withResolvers();
  const retry = Promise.withResolvers();
  let requests = 0;
  await page.route('**/plugins/ticketmailer/front/compose.php*', async route => {
    if (!isEmailCompose(route.request())) return route.continue();
    if (++requests === 1) {
      await first.promise;
      return route.abort('failed');
    }
    await retry.promise;
    await route.continue();
  });
  await page.setViewportSize({width: 1440, height: 1000});
  await login(page);
  await page.goto('/front/ticket.form.php?id=' + ticket);
  const url = page.url();
  const reply = page.locator('.ticketmailer-action-reply');
  const modal = page.locator('[data-ticketmailer-compose-modal][id$=_email]');
  const dock = page.locator('#ticketmailer-dock');
  try {
    await reply.click();
    await expect(dock.locator('.spinner-border')).toBeVisible();
    const failed = page.waitForEvent('requestfailed', isEmailCompose);
    first.resolve();
    expect((await failed).failure()?.errorText).toBe('net::ERR_FAILED');
    await expect(modal).toBeVisible();
    await expect.poll(() => requests).toBe(2);
    await expect(modal.locator('.ticketmailer-compose')).toHaveCount(0);
    await modal.locator('.modal-header .btn-close').click();
    await expect(modal).toBeHidden();
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
    await reply.click();
  } finally {
    first.resolve();
    retry.resolve();
  }
  // Whichever host reopened, wait for the real response to mount before counting.
  const visibleForm = page.locator('.modal.show .ticketmailer-compose, #ticketmailer-dock .ticketmailer-compose');
  await expect(visibleForm).toBeVisible();
  const editorId = await visibleForm.getAttribute('data-editor-id');
  const forms = page.locator(
    '[data-ticketmailer-compose-modal][id$=_email] .ticketmailer-compose, .ticketmailer-dock .ticketmailer-compose',
  );
  await expect(forms).toHaveCount(1);
  await expect(page.locator('[id="' + editorId + '"]')).toHaveCount(1);
  await expect(page.locator('[id="' + editorId + '_ifr"]')).toHaveCount(1);
  await expect(dock).toHaveCount(0);

  const subject = modal.locator('[name=subject]');
  const body = modal.frameLocator('[id="' + editorId + '_ifr"]').locator('body');
  await subject.fill('Synthetic modal retry subject');
  await body.fill('Synthetic modal retry body');
  await subject.press('Escape');
  await expect(modal).toBeHidden();
  await expect(page.locator('.modal-backdrop')).toHaveCount(0);
  await reply.click();
  await expect(modal).toBeVisible();
  await expect(subject).toHaveValue('Synthetic modal retry subject');
  await expect(body).toHaveText('Synthetic modal retry body');
  await expect(forms).toHaveCount(1);
  expect(requests).toBe(2);
  expect(page.url()).toBe(url);
});

for (const entry of ['closed dock', 'open modal']) {
 test('AJAX replacement tears down the ' + entry, async ({page}) => {
  await login(page);
  await page.goto('/front/ticket.form.php?id=' + ticket);
  if (entry === 'open modal') await useComposeModalFallback(page);
  await page.locator('.ticketmailer-action-reply').click();
  const container = page.locator(entry === 'open modal' ? '.modal.show' : '#ticketmailer-dock');
  const form = container.locator('.ticketmailer-compose');
  await expect(container.locator('iframe.tox-edit-area__iframe').first()).toBeVisible();
  const editorId = await form.getAttribute('data-editor-id');
  if (entry === 'closed dock') {
    await container.locator('.btn-close').click();
    await expect(page.locator('.ticketmailer-dock')).toBeHidden();
  } else {
    await expect(page.locator('.modal-backdrop')).toHaveCount(1);
  }
  await page.evaluate(() => {
    const walker=document.createTreeWalker(document.body, NodeFilter.SHOW_COMMENT);
    while(walker.nextNode()) {
      if(walker.currentNode.textContent==='ticketmailer compose owner') {
        walker.currentNode.remove();break;
      }
    }
    $(document).trigger('ajaxComplete');
  });
  await expect(page.locator('[data-ticketmailer-compose-modal][id$=_email]')).toHaveCount(0);
  await expect(page.locator('.ticketmailer-dock')).toHaveCount(0);
  await expect(page.locator('.modal-backdrop')).toHaveCount(0);
  await expect(page.locator('body')).not.toHaveClass(/modal-open/);
  expect(await page.evaluate(id => Boolean(tinymce.get(id)), editorId)).toBe(false);
 });
}
