const { test, expect } = require('@playwright/test');
const { compose, sql } = require('./status-helpers');

const fixture = scenario => JSON.parse(compose('exec', '-T', '--user', 'www-data', 'glpi', 'php', '/usr/local/bin/e2e-fixture.php', scenario));
const mailURL = process.env.TICKETMAILER_MAIL_URL || 'http://127.0.0.1:8025';

async function login(page, user, ticket) {
  await page.goto('/');
  await page.locator('#login_name').fill(user);
  await page.locator('#login_password').fill('E2E-local-only-123!');
  await page.locator('[name=submit]').click();
  await page.goto('/front/ticket.form.php?id=' + ticket);
}

function policy(entity, profile, mode) {
  sql(`INSERT INTO glpi_configs(context,name,value) VALUES ('plugin:ticketmailer','creation_${entity}_${profile}','${mode}') ON DUPLICATE KEY UPDATE value=VALUES(value)`);
}

test('exclusive creation routes to composer, enforces templates, and standard override restores native', async ({ page, request }) => {
  const data = fixture('status-required');
  const entity = data.entity;
  const { login: writer, profile } = data.users.writer;
  const template = Number(sql(`SELECT tickettemplates_id FROM glpi_profiles WHERE id=${profile}`));
  sql(`UPDATE glpi_profilerights SET rights=rights|4 WHERE profiles_id=${profile} AND name='ticket'`);
  sql(`INSERT INTO glpi_tickettemplatepredefinedfields(tickettemplates_id,num,value) VALUES (${template},9,'3'),(${template},10,'5')`);
  sql(`INSERT INTO glpi_tickettemplatereadonlyfields(tickettemplates_id,num) VALUES (${template},10)`);
  sql(`INSERT INTO glpi_tickettemplatehiddenfields(tickettemplates_id,num) VALUES (${template},11)`);
  policy(entity, 0, 'exclusive');

  await login(page, writer, data.ownTicket);
  await page.goto('/front/ticket.php');
  await expect(page.locator('a[href*="/plugins/ticketmailer/front/new.php"]')).toHaveCount(2);
  await expect(page.locator('a[href*="/plugins/ticketmailer/front/new.php"]', { hasText: 'New email' })).toHaveCount(0);
  await expect(page.locator('a[href$="/front/ticket.form.php"]')).toHaveCount(0);
  const search = await (await page.request.get('/ajax/fuzzysearch.php')).json();
  expect(search.some(item => item.url?.endsWith('/ticketmailer/front/new.php') && /Create Ticket/i.test(item.title))).toBe(true);
  expect(search.some(item => /New email/i.test(item.title))).toBe(false);
  for (const context of ['_add_fromitem', '_promoted_fup_id', '_promoted_task_id']) {
    const response = await page.request.get('/front/ticket.form.php?' + context + '=1', { maxRedirects: 0 });
    expect(response.headers().location).toContain('/front/ticket.php');
  }
  await page.goto('/front/ticket.form.php?showglobalkanban=1');
  await expect(page).toHaveURL(/showglobalkanban=1/);
  await page.goto('/front/ticket.form.php');
  await expect(page).toHaveURL(/plugins\/ticketmailer\/front\/new.php/);

  const token = await page.locator('form.ticketmailer-compose [name=_glpi_csrf_token]').inputValue();
  const blockedSubject = 'Blocked native ' + Date.now();
  const blocked = await page.request.post('/front/ticket.form.php', { maxRedirects: 0, headers: { Referer: page.url() }, form: {
    add: '1', _glpi_csrf_token: token, entities_id: String(entity), name: blockedSubject, content: '.',
  } });
  expect(blocked.status()).toBe(302);
  expect(blocked.headers().location).toContain('/plugins/ticketmailer/front/new.php');
  for (const action of ['add_item', 'bulk_add_item']) {
    await page.reload();
    const csrf = await page.locator('form.ticketmailer-compose').getAttribute('data-ajax-csrf');
    const result = await page.request.post('/ajax/kanban.php', {
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Glpi-Csrf-Token': csrf },
      form: { action, itemtype: 'Ticket', _glpi_csrf_token: csrf, 'inputs[entities_id]': entity,
        'inputs[name]': blockedSubject, 'inputs[bulk_item_list]': blockedSubject, 'inputs[content]': '.' },
    });
    expect(result.status()).toBe(action === 'add_item' ? 400 : 200);
  }
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + blockedSubject + "'")).toBe('0');

  await page.goto('/plugins/ticketmailer/front/new.php');
  const details = page.locator('[data-ticket-details]');
  await expect(details).toHaveAttribute('open', '');
  await expect(details.locator('[name="details[requesttypes_id]"]')).toHaveValue('3');
  await expect(details.locator('[name="details[urgency]"]')).toHaveValue('5');
  await expect(details.locator('[name="details[urgency]"]')).toBeDisabled();
  await expect(details.locator('[name="details[impact]"]')).toHaveCount(0);
  await expect(details.locator('[name="details[locations_id]"]')).toHaveValue('0');

  const category = sql(`INSERT INTO glpi_itilcategories (entities_id,name,completename,tickettemplates_id_incident)
    VALUES (${entity},'Phone','Phone',${template}); SELECT LAST_INSERT_ID()`);
  const otherCategory = sql(`INSERT INTO glpi_itilcategories (entities_id,name,completename,tickettemplates_id_incident)
    VALUES (${entity},'Phone two','Phone two',${template}); SELECT LAST_INSERT_ID()`);
  await page.reload();
  async function change(selector, value) {
    const refresh = page.waitForResponse(r => r.url().endsWith('/ajax/ticket_details.php'));
    await page.selectOption(selector, value);
    expect((await refresh).status()).toBe(200);
    await expect(page.locator('[name=sender_entity]')).toBeEnabled();
  }
  const child = sql(`SELECT entities_id FROM glpi_tickets WHERE id=${data.childTicket}`);
  await change('[name=sender_entity]', child);
  await expect(details.locator('[name="details[locations_id]"] option[value="' + data.location + '"]')).toHaveCount(0);
  await change('[name=sender_entity]', String(entity));
  await change('[name="details[itilcategories_id]"]', category);
  await expect(details.locator('[name="details[urgency]"]')).toHaveValue('5');
  const subject = 'Exclusive phone ' + Date.now();
  await page.getByRole('combobox', { name: 'To', exact: true }).fill('patient@example.test');
  await page.fill('[name=subject]', subject);
  await page.frameLocator('iframe[id^=ticketmailer-new-body]').locator('body').fill('Phone acknowledgement');
  await page.getByRole('button', { name: 'Create ticket and send', exact: true }).click();
  await expect(page.locator('.ticketmailer-errors')).toContainText('Required field');
  await expect(page).toHaveTitle(/Create ticket/i);
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + subject + "'")).toBe('0');

  await expect(details.locator('[name="details[locations_id]"]')).toBeFocused();
  await page.selectOption('[name="details[locations_id]"]', String(data.location));
  await change('[name="details[itilcategories_id]"]', otherCategory);
  await expect(details.locator('[name="details[locations_id]"]')).toHaveValue(String(data.location));
  await page.locator('form.ticketmailer-compose').evaluate(form => {
    form.addEventListener('formdata', e => e.formData.set('details[_users_id_assign]', '2'), { once: true });
  });
  await page.getByRole('button', { name: 'Create ticket and send', exact: true }).click();
  await expect(page.locator('.ticketmailer-errors')).toContainText('Invalid ticket details');
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + subject + "'")).toBe('0');
  await expect(details.locator('[name="details[locations_id]"]')).toHaveValue(String(data.location));
  await page.getByRole('button', { name: 'Create ticket and send', exact: true }).click();
  await expect(page).toHaveURL(/ticket[.]form[.]php[?]id=/);
  const id = Number(new URL(page.url()).searchParams.get('id'));
  expect(sql(`SELECT CONCAT(urgency,'/',impact,'/',priority,'/',requesttypes_id,'/',locations_id) FROM glpi_tickets WHERE id=${id}`)).toBe('5/3/4/3/' + data.location);
  expect(sql(`SELECT CONCAT(status,'/',timeline_status) FROM glpi_plugin_ticketmailer_logs WHERE tickets_id=${id} ORDER BY id DESC LIMIT 1`)).toBe('sent/recorded');
  const mails = await (await request.get(mailURL + '/api/v1/search?query=' + encodeURIComponent('subject:"' + subject + '"'))).json();
  expect(mails.messages).toHaveLength(1);
  expect(mails.messages[0].Subject).toContain('[GLPI #' + id + ']');
  expect(sql(`SELECT itilcategories_id FROM glpi_tickets WHERE id=${id}`)).toBe(otherCategory);
  expect(sql(`SELECT COUNT(*) FROM glpi_itilfollowups WHERE itemtype='Ticket' AND items_id=${id} AND is_private=0`)).toBe('1');
  expect(sql(`SELECT COUNT(*) FROM glpi_queuednotifications WHERE itemtype='Ticket' AND items_id=${id}`)).toBe('0');

  policy(entity, profile, 'standard');
  await page.goto('/front/ticket.php');
  await expect(page.locator('a[href$="/front/ticket.form.php"]')).not.toHaveCount(0);
  await page.goto('/front/ticket.form.php');
  await expect(page).toHaveURL(/front\/ticket.form.php$/);
  await page.goto('/plugins/ticketmailer/front/new.php');
  const nativeToken = await page.locator('form.ticketmailer-compose [name=_glpi_csrf_token]').inputValue();
  await page.request.post('/front/ticket.form.php', { headers: { Referer: page.url() }, form: {
    add: '1', _glpi_csrf_token: nativeToken, entities_id: entity, name: blockedSubject, content: '.',
  } });
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + blockedSubject + "'")).toBe('1');
});