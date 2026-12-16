const { test, expect } = require('@playwright/test');
const { compose } = require('./status-helpers');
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
test('both modes share one prefetch; a private note validates on switching to email', async ({page}) => {
  await login(page);
  const modes = [];
  let validations = 0;
  page.on('request', request => {
    const url = new URL(request.url());
    if (url.pathname.endsWith('/plugins/superpowers/front/compose.php')) modes.push(url.searchParams.get('initial_mode'));
    if (url.pathname.endsWith('/plugins/superpowers/ajax/validate_recipients.php')) validations++;
  });
  await Promise.all([
    page.waitForEvent('requestfinished', isWorkspaceRequest),
    page.goto('/front/ticket.form.php?id=' + ticket),
  ]);
  await expect(page.locator('[data-superpowers-entry]')).toHaveCount(1);
  // Observe the entire idle deadline (2s) and recipient debounce (200ms).
  await page.waitForTimeout(2500);
  const editors = await page.locator('[data-superpowers-entry] .tox-tinymce, [data-superpowers-entry] iframe.tox-edit-area__iframe').count();
  const noteForms = await page.locator('[data-superpowers-entry] [data-superpowers-panel=internal_note] form').count();
  expect({modes, validations, editors, noteForms}).toEqual({modes: [null], validations: 0, editors: 0, noteForms: 0});
  await page.locator('.superpowers-action-internal_note').click();
  const dock = page.locator('#superpowers-dock');
  await expect(dock.locator('[data-delivery-mode][value=internal_note]')).toBeChecked();
  await page.waitForTimeout(400);
  expect(modes).toEqual([null]);
  expect(validations).toBe(0);
  await dock.locator('[data-delivery-mode][value=email]').check();
  await expect.poll(() => validations).toBe(1);
  await page.waitForTimeout(400);
  expect(validations).toBe(1);
});

function isWorkspaceRequest(request) {
  const url = new URL(request.url());
  return url.pathname.endsWith('/plugins/superpowers/front/compose.php')
    && !url.searchParams.has('initial_mode');
}
for (const viewport of [{width:1440,height:1000},{width:390,height:844}]) {
  test('prepares without opening, retains drafts and editor size ' + viewport.width, async ({page}) => {
    await page.setViewportSize(viewport);
    await login(page);
    const errors = [];
    const requests = [];
    page.on('pageerror', e => errors.push(e.message));
    page.on('request', request => { if (isWorkspaceRequest(request)) requests.push(request); });
    const preload = () => Promise.all([
      page.waitForEvent('requestfinished', isWorkspaceRequest),
      page.goto('/front/ticket.form.php?id=' + ticket),
    ]);
    await preload();
    await expect(page.locator('.superpowers-dock')).toHaveCount(0);
    await expect(page.locator('[data-superpowers-entry]')).toBeHidden();
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
    const url = page.url();
    const reply = page.locator('.superpowers-action-reply');
    await reply.click();
    const dock = page.locator('#superpowers-dock');
    await expect(dock).toBeVisible();
    await expect(page.locator('.modal.show')).toHaveCount(0);
    await expect(dock.locator('.tox-tinymce').first()).toBeVisible();
    const box = await dock.locator('.tox-tinymce').first().boundingBox();
    expect(box.width).toBeGreaterThan(200);
    await dock.locator('[name=subject]').fill('Synthetic retained preload draft');
    await page.evaluate(() => {
      const form=document.querySelector('#superpowers-dock .superpowers-compose');
      tinymce.get(form.dataset.editorId).setContent('<p>Synthetic email draft</p>');
    });
    for(let i=0;i<5;i++) {
      await dock.locator('[data-delivery-mode][value=internal_note]').check();
      await expect(dock.locator('[data-superpowers-panel=internal_note] form')).toBeVisible();
      await dock.locator('[data-delivery-mode][value=email]').check();
      await dock.locator('[name=subject]').focus();
      await page.keyboard.press('Escape');
      await expect(dock).toBeHidden();
      await page.locator('.superpowers-action-reply').click();
    }
    await expect(dock.locator('[name=subject]')).toHaveValue('Synthetic retained preload draft');
    expect(await page.evaluate(() => {
      const form=document.querySelector('#superpowers-dock .superpowers-compose');
      return tinymce.get(form.dataset.editorId).getContent();
    })).toContain('Synthetic email draft');
    expect(page.url()).toBe(url);
    expect(requests).toHaveLength(1);
    expect(errors).toEqual([]);
    // A ticket navigation must not reuse the previous ticket's draft.
    await preload();
    await expect(page.locator('.superpowers-dock')).toHaveCount(0);
    await reply.click();
    await expect(dock.locator('[name=subject]')).not.toHaveValue('Synthetic retained preload draft');
    expect(requests).toHaveLength(2);
  });
}
test('early click shares the in-flight preload', async ({ page }) => {
  let requests = 0;
  let release;
  const held = new Promise(resolve => { release = resolve; });
  await page.route('**/plugins/superpowers/front/compose.php*', async route => {
    if (isWorkspaceRequest(route.request())) {
      requests++;
      await held;
    }
    await route.continue();
  });
  await login(page);
  try {
    await Promise.all([
      page.waitForRequest(isWorkspaceRequest),
      page.goto('/front/ticket.form.php?id=' + ticket),
    ]);
    await page.locator('.superpowers-action-reply').click();
    await expect(page.locator('#superpowers-dock .spinner-border')).toBeVisible();
  } finally {
    release();
  }
  await expect(page.locator('#superpowers-dock .superpowers-compose')).toBeVisible();
  expect(requests).toBe(1);
});

test('normal dock entry retries a failed prefetch', async ({page}) => {
  let requests = 0;
  let release;
  const held = new Promise(resolve => { release = resolve; });
  // Routing changes Chromium's cache behavior. Set it before the first navigation.
  await page.route('**/plugins/superpowers/front/compose.php*', async route => {
    if (!isWorkspaceRequest(route.request())) return route.continue();
    requests++;
    if (requests === 1) return route.abort('failed');
    await held;
    await route.continue();
  });
  await login(page);
  try {
    const [failedPrefetch] = await Promise.all([
      page.waitForEvent('requestfailed', isWorkspaceRequest),
      page.goto('/front/ticket.form.php?id=' + ticket, { waitUntil: 'domcontentloaded' }),
    ]);
    expect(failedPrefetch.failure()?.errorText).toBe('net::ERR_FAILED');
    // Let jQuery finish processing the failed XHR before triggering its retry.
    await page.waitForFunction(() => window.jQuery?.active === 0);
    expect(requests).toBe(1);
    await page.locator('.superpowers-action-reply').click();
    await expect.poll(() => requests).toBe(2);
    // Double click while loading must not start another request.
    await page.evaluate(() => document.querySelector('.superpowers-action-reply').click());
    expect(requests).toBe(2);
  } finally {
    release();
  }
  await expect(page.locator('#superpowers-dock .superpowers-compose')).toBeVisible();
  await expect(page.locator('.modal.show')).toHaveCount(0);
  expect(requests).toBe(2);
});

test('closing a loading dock retry keeps one reachable email draft', async ({page}) => {
  const first = Promise.withResolvers();
  const retry = Promise.withResolvers();
  let requests = 0;
  await page.route('**/plugins/superpowers/front/compose.php*', async route => {
    if (!isWorkspaceRequest(route.request())) return route.continue();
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
  const reply = page.locator('.superpowers-action-reply');
  const dock = page.locator('#superpowers-dock');
  try {
    await reply.click();
    await expect(dock.locator('.spinner-border')).toBeVisible();
    const failed = page.waitForEvent('requestfailed', isWorkspaceRequest);
    first.resolve();
    expect((await failed).failure()?.errorText).toBe('net::ERR_FAILED');
    await expect(dock).toBeVisible();
    await expect.poll(() => requests).toBe(2);
    await expect(dock.locator('.superpowers-compose')).toHaveCount(0);
    await dock.locator('.superpowers-dock-header .btn-close').click();
    await expect(dock).toBeHidden();
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
    await reply.click();
  } finally {
    first.resolve();
    retry.resolve();
  }
  const visibleForm = dock.locator('.superpowers-compose');
  await expect(visibleForm).toBeVisible();
  const editorId = await visibleForm.getAttribute('data-editor-id');
  const forms = page.locator('.superpowers-dock .superpowers-compose');
  await expect(forms).toHaveCount(1);
  await expect(page.locator('[id="' + editorId + '"]')).toHaveCount(1);
  await expect(page.locator('[id="' + editorId + '_ifr"]')).toHaveCount(1);
  await expect(dock).toHaveCount(1);

  const subject = dock.locator('[name=subject]');
  const body = dock.frameLocator('[id="' + editorId + '_ifr"]').locator('body');
  await subject.fill('Synthetic dock retry subject');
  await body.fill('Synthetic dock retry body');
  await subject.press('Escape');
  await expect(dock).toBeHidden();
  await expect(page.locator('.modal-backdrop')).toHaveCount(0);
  await reply.click();
  await expect(dock).toBeVisible();
  await expect(subject).toHaveValue('Synthetic dock retry subject');
  await expect(body).toHaveText('Synthetic dock retry body');
  await expect(forms).toHaveCount(1);
  expect(requests).toBe(2);
  expect(page.url()).toBe(url);
});

for (const entry of ['closed dock', 'open dock']) {
 test('AJAX replacement tears down the ' + entry, async ({page}) => {
  await login(page);
  await page.goto('/front/ticket.form.php?id=' + ticket);
  await page.locator('.superpowers-action-reply').click();
  const container = page.locator('#superpowers-dock');
  const form = container.locator('.superpowers-compose');
  await expect(container.locator('iframe.tox-edit-area__iframe').first()).toBeVisible();
  const editorId = await form.getAttribute('data-editor-id');
  if (entry === 'closed dock') {
    await container.locator('.btn-close').click();
    await expect(page.locator('.superpowers-dock')).toBeHidden();
  } else {
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
  }
  await page.evaluate(() => {
    document.querySelector('[data-superpowers-entry]').remove();
    $(document).trigger('ajaxComplete');
  });
  await expect(page.locator('[data-superpowers-entry]')).toHaveCount(0);
  await expect(page.locator('.superpowers-dock')).toHaveCount(0);
  await expect(page.locator('.modal-backdrop')).toHaveCount(0);
  await expect(page.locator('body')).not.toHaveClass(/modal-open/);
  expect(await page.evaluate(id => Boolean(tinymce.get(id)), editorId)).toBe(false);
 });
}
