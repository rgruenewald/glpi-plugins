// Standalone Playwright probe against the isolated release stack only.
const { chromium, expect } = require('@playwright/test');
const { ticket, search, article } = JSON.parse(process.env.SP_FIXTURE);
const mode = process.argv[2];
const baseURL = 'http://127.0.0.1:' + Number(process.env.RELEASE_HTTP_PORT);
const config = '/plugins/superpowers/front/config.php';

async function login(browser, user = 'glpi') {
  const page = await browser.newPage({ baseURL, viewport: { width: 1440, height: 900 } });
  page.setDefaultTimeout(7500);
  page.on('pageerror', error => console.error(error.message.slice(0, 160)));
  await page.goto('/');
  await page.fill('#login_name', user);
  await page.fill('#login_password', user);
  await page.click('[name=submit]');
  await expect(page.locator('#login_name')).toHaveCount(0);
  return page;
}

async function settings(page, enable) {
  const response = await page.goto(config);
  expect(response.status()).toBe(200);
  const form = page.locator('#superpowers-settings');
  await expect(form).toBeVisible();
  if (enable) {
    await expect(form.locator('input:checked')).toHaveCount(0);
    const denied = await page.request.post(config, {form: {navigation:'1'}, headers: {'Sec-Fetch-Site':'cross-site', Origin:'https://other.example.test'}});
    expect(denied.status()).toBe(403);
    await page.reload();
    await expect(form.locator('input:checked')).toHaveCount(0);
  }
  for (const section of ['navigation-options', 'workspace-options', 'profiles', 'search-settings', 'advanced']) {
    const details = form.locator('#sp-' + section);
    if (!await details.evaluate(node => node.open)) await details.locator(':scope > summary').click();
  }
  for (const key of ['navigation', 'overview', 'details', 'landing']) {
    await form.locator('[name=' + key + ']').setChecked(enable);
  }
  for (const key of ['navigation','workspace','knowledge','appearance']) {
    await form.locator('[name="modules[' + key + ']"]').setChecked(enable);
  }
  await form.locator('[name=logo]').selectOption(enable ? 'tickets' : 'default');
  await form.locator('label').filter({hasText:'Super-Admin'}).locator('[name="agent_profiles[]"]').setChecked(enable);
  const json = form.locator('#sp-searches');
  if (enable) {
    await json.fill('{');
    await expect(json).toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('[name=overview]')).toBeChecked();
    await json.fill('{}');
    await form.locator('#sp-add-group').click();
    await form.locator('#sp-label-0').fill('Sample team');
    await form.locator('#sp-picker-0').selectOption(String(search));
    await form.getByRole('button', { name: 'Assign', exact: true }).click();
    await expect(form.locator('[data-unsaved]')).toBeVisible();
    // Reject the whole transaction but keep the posted group and switches for correction.
    const notifications = form.locator('[name="modules[notifications]"]');
    await notifications.check();
    await form.locator('button[type=submit]').click();
    await expect(form.locator('#sp-error-notifications')).toBeVisible();
    await expect(form.locator('[name=overview]')).toBeChecked();
    await notifications.uncheck();
  }
  expect(JSON.parse(await json.inputValue()).groups).toEqual([{label:'Sample team', ids:[search]}]);
  await form.locator('button[type=submit]').click();
  await expect(form.locator('[data-unsaved]')).toBeHidden();
  await expect(form.locator('[name=navigation]')).toBeChecked({checked:enable});
  if (!enable) {
    await page.reload();
    await expect(form.locator('input:checked')).toHaveCount(0);
  }
}

async function off(page) {
  await page.goto('/front/ticket.php');
  await expect(page.locator('.search-controls')).toBeVisible();
  await expect(page.locator('script[src*="/superpowers/"],link[href*="/superpowers/"],.sp-query')).toHaveCount(0);
}

async function check(browser) {
  const page = await login(browser);
  if (mode === 'off') return off(page);
  if (mode === 'preferences') {
    await page.goto('/front/preference.php');
    await page.getByText('Ticket notifications', {exact:true}).first().click();
    const form = page.locator('form[action$="/superpowers/front/preferences.php"]');
    const root = form.locator('[name="prefs[0][notify_new]"]');
    await root.uncheck();
    await form.getByRole('button', {name:'Save preferences'}).click();
    const child = form.locator('tr').filter({hasText:'Sample team'});
    await expect(child).toContainText('Inherited from ');
    await expect(child.locator('[name$="[notify_new]"]')).not.toBeChecked();
    const reset = form.locator('tr:has([name="prefs[0][inherit]"]) [data-superpowers-reset]');
    await reset.click();
    await expect(reset).toHaveAccessibleName(/Undo reset/);
    await reset.click();
    await expect(form.locator('[name="prefs[0][inherit]"]')).toBeDisabled();
    await reset.click();
    await form.getByRole('button', {name:'Save preferences'}).click();
    await expect(root).toBeChecked();
    return;
  }
  const agent = mode === 'fallback' ? await login(browser) : null;
  if (agent) {
    await agent.goto('/front/ticket.php');
    await expect(agent.locator('a[href$="/superpowers/front/new.php"]').first()).toBeAttached();
  }
  if (mode === 'both' || mode === 'fallback') {
    await page.goto(config);
    await page.locator('[name="modules[mailer]"]').setChecked(mode === 'both');
    await page.locator('#superpowers-settings button[type=submit]').click();
    await expect(page.locator('[name="modules[mailer]"]')).toBeChecked({checked:mode === 'both'});
  }
  if (agent) {
    await agent.reload();
    await expect(agent.locator('a[href$="/superpowers/front/new.php"]')).toHaveCount(0);
    await expect(agent.locator('a[href$="/front/ticket.form.php"]').first()).toBeAttached();
  }
  if (mode === 'disable') {
    await page.goto(config);
    await page.locator('[name="modules[workspace]"]').uncheck();
    await page.locator('#superpowers-settings button[type=submit]').click();
    await page.goto('/front/ticket.php');
    await expect(page.locator('a.navbar-brand[href$="/front/ticket.php"]').first()).toBeAttached();
    await expect(page.locator('.sp-query')).toHaveCount(0);
    await settings(page, false);
    return off(page);
  }
  if (mode === 'on') {
    await off(page);
    const limited = await login(browser, 'tech');
    expect((await limited.goto(config)).status()).toBe(403);
    expect((await page.request.get('/plugins/superpowers/front/new.php')).status()).toBe(403);
    await settings(page, true);
    await page.goto('/front/central.php');
    await expect(page).toHaveURL(/front\/ticket\.php/);
    await expect(page.locator('a.navbar-brand[href$="/front/ticket.php"]').first()).toBeAttached();
    await expect(page.locator('.sp-navigation').first()).toBeAttached();
    const group = page.locator('details.sp-search-group').filter({hasText:'Sample team'});
    await expect(group).toHaveAttribute('open', '');
    await group.locator('summary').click();
    await expect(group).not.toHaveAttribute('open', '');
    await page.reload();
    await expect(group).toHaveCount(1);
    await expect(group).not.toHaveAttribute('open', '');
    await group.locator('summary').click();
    await expect(page.locator('.sp-entity-quick .entity-dropdown-toggle')).toBeVisible();
    const query = page.locator('.sp-query');
    for (const action of ['Search','Filter']) {
      await query.locator('input').fill('#' + ticket);
      await query.getByRole('button', {name:action, exact:true}).click();
      await expect(query).toHaveAttribute('data-active', action.toLowerCase());
      await expect(page.locator('table.search-results')).toContainText('Ticketmailer E2E');
      await query.getByRole('button', {name:'Reset'}).click();
      await expect(query.locator('input')).toHaveValue('');
    }
    await page.goto('/front/knowbaseitem.form.php?id=' + article);
    await expect(page.locator('[data-glpi-kb-content] h1')).toBeVisible();
    await expect(page.locator('[data-glpi-kb-subject]')).toBeHidden();
    const y = selector => page.locator(selector).evaluate(node => node.getBoundingClientRect().y);
    expect(await y('[data-testid=last-update]')).toBeGreaterThan(await y('[data-glpi-kb-content]'));
  }
  await page.goto('/front/ticket.form.php?id=' + ticket);
  const options = page.locator('.sp-options');
  await expect(options).toBeVisible();
  await options.locator('.dropdown-toggle').click();
  await expect(options.locator('.dropdown-item').first()).toBeVisible();
  const tabNames = await page.locator('#tabspanel [data-bs-toggle="tab"]').evaluateAll(links =>
    links.map(link => (link.getAttribute('aria-label') || link.textContent).trim().replace(/\s+/g, ' ')));
  for (const label of await options.locator('.dropdown-item').allTextContents()) expect(tabNames).toContain(label);
  await page.keyboard.press('Escape');
  await expect(page.locator('#itil-footer')).toBeVisible();
  if (mode === 'both') {
    await page.locator('.superpowers-action-reply').click();
    await expect(page.locator('#superpowers-dock')).toBeVisible();
  } else {
    await expect(page.locator('.superpowers-timeline-action')).toHaveCount(0);
    await expect(page.locator('#itil-footer button:visible').first()).toBeVisible();
    // Simulate a changed GLPI tab contract after an AJAX update.
    await page.locator('#tabspanel [data-bs-target^="#tab-Ticket_main-"]').first().evaluate(link => link.removeAttribute('data-bs-target'));
    await expect(options).toBeHidden();
    await expect(page.locator('#tabspanel')).toBeVisible();
    await expect(page.locator('#itil-footer')).toBeVisible();
  }
}

(async () => {
  const browser = await chromium.launch();
  try {
    await check(browser);
    console.log('Superpowers UI:', mode, 'OK');
  } finally { await browser.close(); }
})();
