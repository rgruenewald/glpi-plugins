const { test, expect } = require('@playwright/test');
const { compose, sql } = require('./status-helpers');

const fixture = scenario => JSON.parse(compose('exec', '-T', '--user', 'www-data', 'glpi', 'php', '/usr/local/bin/e2e-fixture.php', scenario));
const mailURL = process.env.SUPERPOWERS_MAIL_URL || 'http://127.0.0.1:8025';

async function login(page, user, ticket, password = 'E2E-local-only-123!') {
  await page.goto('/');
  if (await page.isChecked('[name=login_remember]')) await page.uncheck('[name=login_remember]');
  await page.locator('#login_name').fill(user);
  await page.locator('#login_password').fill(password);
  await page.locator('[name=submit]').click();
  if (ticket) await page.goto('/front/ticket.form.php?id=' + ticket);
}

function policy(entity, profile, mode) {
  sql(`INSERT INTO glpi_configs(context,name,value) VALUES ('plugin:superpowers','creation_${entity}_${profile}','${mode}') ON DUPLICATE KEY UPDATE value=VALUES(value)`);
}

for (const assignment of ['manual', 'automatic']) {
  test('exclusive creation routes to composer with ' + assignment + ' assignment', async ({ page, request }) => {
    await verifyCreation(page, request, assignment);
  });
}

async function verifyCreation(page, request, assignment) {
  const data = fixture('status-required');
  const entity = data.entity;
  const { login: writer, profile } = data.users.writer;
  const template = Number(sql(`SELECT tickettemplates_id FROM glpi_profiles WHERE id=${profile}`));
  sql(`UPDATE glpi_profilerights SET rights=rights|4|8192 WHERE profiles_id=${profile} AND name='ticket'`);
  const assignee = sql("SELECT id FROM glpi_users WHERE name='tech'");
  expect(Number(assignee)).toBeGreaterThan(0);
  sql(`INSERT INTO glpi_useremails(users_id,email,is_default) SELECT ${assignee},'tech@e2e.test',1 WHERE NOT EXISTS (SELECT 1 FROM glpi_useremails WHERE users_id=${assignee})`);
  const updateNotification = sql("SELECT id FROM glpi_notifications WHERE itemtype='Ticket' AND event='update' ORDER BY id LIMIT 1");
  expect(updateNotification).not.toBe('');
  sql(`INSERT INTO glpi_tickettemplatepredefinedfields(tickettemplates_id,num,value) VALUES (${template},3,'6'),(${template},9,'3'),(${template},10,'5')`);
  sql(`INSERT INTO glpi_tickettemplatereadonlyfields(tickettemplates_id,num) VALUES (${template},10)`);
  sql(`INSERT INTO glpi_tickettemplatehiddenfields(tickettemplates_id,num) VALUES (${template},11)`);
  policy(entity, 0, 'exclusive');

  await login(page, writer, data.ownTicket);
  await page.goto('/front/ticket.php');
  await expect(page.locator('a[href*="/plugins/superpowers/front/new.php"]')).toHaveCount(2);
  await expect(page.locator('a[href*="/plugins/superpowers/front/new.php"]', { hasText: 'New email' })).toHaveCount(0);
  await expect(page.locator('a[href$="/front/ticket.form.php"]')).toHaveCount(0);
  const search = await (await page.request.get('/ajax/fuzzysearch.php')).json();
  expect(search.some(item => item.url?.endsWith('/superpowers/front/new.php') && /Create Ticket/i.test(item.title))).toBe(true);
  expect(search.some(item => /New email/i.test(item.title))).toBe(false);
  for (const context of ['_add_fromitem', '_promoted_fup_id', '_promoted_task_id']) {
    const response = await page.request.get('/front/ticket.form.php?' + context + '=1', { maxRedirects: 0 });
    expect(response.headers().location).toContain('/front/ticket.php');
  }
  await page.goto('/front/ticket.form.php?showglobalkanban=1');
  await expect(page).toHaveURL(/showglobalkanban=1/);
  await page.goto('/front/ticket.form.php');
  await expect(page).toHaveURL(/plugins\/superpowers\/front\/new.php/);

  const token = await page.locator('form.superpowers-compose [name=_glpi_csrf_token]').inputValue();
  const blockedSubject = 'Blocked native ' + Date.now();
  const blocked = await page.request.post('/front/ticket.form.php', { maxRedirects: 0, headers: { Referer: page.url() }, form: {
    add: '1', _glpi_csrf_token: token, entities_id: String(entity), name: blockedSubject, content: '.',
  } });
  expect(blocked.status()).toBe(302);
  expect(blocked.headers().location).toContain('/plugins/superpowers/front/new.php');
  for (const action of ['add_item', 'bulk_add_item']) {
    await page.reload();
    const csrf = await page.locator('form.superpowers-compose').getAttribute('data-ajax-csrf');
    const result = await page.request.post('/ajax/kanban.php', {
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Glpi-Csrf-Token': csrf },
      form: { action, itemtype: 'Ticket', _glpi_csrf_token: csrf, 'inputs[entities_id]': entity,
        'inputs[name]': blockedSubject, 'inputs[bulk_item_list]': blockedSubject, 'inputs[content]': '.' },
    });
    expect(result.status()).toBe(action === 'add_item' ? 400 : 200);
  }
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + blockedSubject + "'")).toBe('0');

  await page.goto('/plugins/superpowers/front/new.php');
  const details = page.locator('[data-ticket-details]');
  await expect(details).toHaveAttribute('open', '');
  await expect(details.locator('[name="details[requesttypes_id]"]')).toHaveValue('3');
  await expect(details.locator('[name="details[urgency]"]')).toHaveValue('5');
  await expect(details.locator('[name="details[urgency]"]')).toBeDisabled();
  await expect(details.locator('[name="details[priority]"]')).toHaveValue('4');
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
  if (assignment === 'manual') {
    sql(`DELETE FROM glpi_tickettemplatereadonlyfields WHERE tickettemplates_id=${template} AND num=10`);
    await page.reload();
    await change('[name="details[urgency]"]', '1');
    await expect(details.locator('[name="details[priority]"]')).toHaveValue('2');
    sql(`INSERT INTO glpi_tickettemplatereadonlyfields(tickettemplates_id,num) VALUES (${template},10)`);
    await page.reload();
  }
  const child = sql(`SELECT entities_id FROM glpi_tickets WHERE id=${data.childTicket}`);
  await page.selectOption('[name="details[locations_id]"]', String(data.location));
  await change('[name=sender_entity]', child);
  await expect(details.locator('[name="details[locations_id]"] option[value="' + data.location + '"]')).toHaveCount(0);
  sql(`INSERT INTO glpi_tickettemplatepredefinedfields(tickettemplates_id,num,value) VALUES (${template},83,'${data.location}')`);
  await change('[name=sender_entity]', String(entity));
  await expect(details.locator('[name="details[locations_id]"]')).toHaveValue(String(data.location));
  sql(`DELETE FROM glpi_tickettemplatepredefinedfields WHERE tickettemplates_id=${template} AND num=83`);
  await change('[name="details[itilcategories_id]"]', category);
  await expect(details.locator('[name="details[urgency]"]')).toHaveValue('5');
  const subject = 'Exclusive phone ' + Date.now();
  await page.getByRole('combobox', { name: 'To', exact: true }).fill('patient@example.test');
  await page.fill('[name=subject]', subject);
  await page.frameLocator('iframe[id^=superpowers-new-body]').locator('body').fill('Phone acknowledgement');
  await page.getByRole('button', { name: 'Create ticket and send', exact: true }).click();
  await expect(page.locator('.superpowers-errors')).toContainText('Required field');
  await expect(page).toHaveTitle(/Create ticket/i);
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + subject + "'")).toBe('0');

  await expect(details.locator('[name="details[locations_id]"]')).toBeFocused();
  await page.selectOption('[name="details[locations_id]"]', String(data.location));
  await change('[name="details[itilcategories_id]"]', otherCategory);
  await expect(details.locator('[name="details[locations_id]"]')).toHaveValue(String(data.location));
  await page.locator('form.superpowers-compose').evaluate(form => {
    form.addEventListener('formdata', e => e.formData.set('details[_users_id_assign]', '999999'), { once: true });
  });
  await page.getByRole('button', { name: 'Create ticket and send', exact: true }).click();
  await expect(page.locator('.superpowers-errors')).toContainText('Invalid ticket details');
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + subject + "'")).toBe('0');
  await expect(details.locator('[name="details[locations_id]"]')).toHaveValue(String(data.location));
  if (assignment === 'automatic') {
    sql(`UPDATE glpi_itilcategories SET users_id=${assignee} WHERE id=${otherCategory}`);
    compose('exec', '-T', '--user', 'www-data', 'glpi', 'php', '-r', String.raw`
      require '/var/www/html/vendor/autoload.php';
      (new Glpi\Kernel\Kernel())->boot();
      $_SESSION['glpicronuserrunning'] = 'e2e-fixtures';
      if (!(new Entity())->update(['id'=>${entity}, 'auto_assign_mode'=>Entity::AUTO_ASSIGN_CATEGORY_HARDWARE])) exit(1);
    `);
    await expect(details.locator('[name="details[_users_id_assign]"]')).toHaveValue('0');
  } else {
    await details.locator('[name="details[_users_id_assign]"]').selectOption(assignee);
  }
  const active = sql(`SELECT is_active FROM glpi_notifications WHERE id=${updateNotification}`);
  const flags = "context='core' AND name IN ('use_notifications','notifications_mailing')";
  const original = sql(`SELECT name,value FROM glpi_configs WHERE ${flags}`).split('\n');
  expect(original).toHaveLength(2);
  try {
    sql(`UPDATE glpi_configs SET value=1 WHERE ${flags}; UPDATE glpi_notifications SET is_active=1 WHERE id=${updateNotification}`);
    await page.getByRole('button', { name: 'Create ticket and send', exact: true }).click();
    await expect(page).toHaveURL(/ticket[.]form[.]php[?]id=/);
    const id = Number(new URL(page.url()).searchParams.get('id'));
    expect(sql(`SELECT CONCAT(urgency,'/',impact,'/',priority,'/',requesttypes_id,'/',locations_id) FROM glpi_tickets WHERE id=${id}`)).toBe('5/3/4/3/' + data.location);
    expect(sql(`SELECT CONCAT(status,'/',(SELECT COUNT(*) FROM glpi_tickets_users WHERE tickets_id=${id} AND type=2 AND users_id=${assignee})) FROM glpi_tickets WHERE id=${id}`)).toBe('2/1');
    expect(sql(`SELECT CONCAT(status,'/',timeline_status) FROM glpi_plugin_superpowers_logs WHERE tickets_id=${id} ORDER BY id DESC LIMIT 1`)).toBe('sent/recorded');
    const mails = await (await request.get(mailURL + '/api/v1/search?query=' + encodeURIComponent('subject:"' + subject + '"'))).json();
    expect(mails.messages).toHaveLength(1);
    expect(mails.messages[0].Subject).toContain('[GLPI #' + id + ']');
    expect(sql(`SELECT itilcategories_id FROM glpi_tickets WHERE id=${id}`)).toBe(otherCategory);
    expect(sql(`SELECT COUNT(*) FROM glpi_itilfollowups WHERE itemtype='Ticket' AND items_id=${id} AND is_private=0`)).toBe('1');
    expect(sql(`SELECT COUNT(*) FROM glpi_queuednotifications WHERE itemtype='Ticket' AND items_id=${id}`)).toBe('0');
    // Positive control: an ordinary update of this ticket must queue mail.
    compose('exec', '-T', '--user', 'www-data', 'glpi', 'php', '-r', String.raw`
      require '/var/www/html/vendor/autoload.php';
      (new Glpi\Kernel\Kernel())->boot();
      $_SESSION['glpicronuserrunning'] = 'e2e-fixtures';
      $_SESSION['glpiID'] = 2;
      if (!(new Ticket())->update(['id'=>${id}, 'name'=>'Native update control ${id}'])) exit(1);
    `);
    expect(Number(sql(`SELECT COUNT(*) FROM glpi_queuednotifications WHERE itemtype='Ticket' AND items_id=${id}`))).toBeGreaterThan(0);
    sql(`DELETE FROM glpi_queuednotifications WHERE itemtype='Ticket' AND items_id=${id}`);
  } finally {
    sql(`UPDATE glpi_notifications SET is_active=${active} WHERE id=${updateNotification}`);
    for (const row of original) {
      const [name, value] = row.split('\t');
      sql(`UPDATE glpi_configs SET value='${value}' WHERE context='core' AND name='${name}'`);
    }
  }

  policy(entity, profile, 'standard');
  await page.goto('/front/ticket.php');
  await expect(page.locator('a[href$="/front/ticket.form.php"]')).not.toHaveCount(0);
  await page.goto('/front/ticket.form.php');
  await expect(page).toHaveURL(/front\/ticket.form.php$/);
  await page.goto('/plugins/superpowers/front/new.php');
  const nativeToken = await page.locator('form.superpowers-compose [name=_glpi_csrf_token]').inputValue();
  await page.request.post('/front/ticket.form.php', { headers: { Referer: page.url() }, form: {
    add: '1', _glpi_csrf_token: nativeToken, entities_id: entity, name: blockedSubject, content: '.',
  } });
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + blockedSubject + "'")).toBe('1');
}

test('configuration form saves entity policy and profile override restores native creation', async ({ page }) => {
  const superProfile = sql("SELECT id FROM glpi_profiles WHERE name='Super-Admin'");
  const configURL = '/plugins/superpowers/front/config.form.php?entities_id=0';
  try {
    await login(page, 'glpi', null, 'glpi');
    await page.goto(configURL + '#creation');
    const form = page.locator('#creation-0');
    await expect(form).toBeVisible();
    await form.locator('[name="creation[0]"]').selectOption('exclusive');
    await expect(page.locator('#sp-save-status.bg-success')).toBeVisible();
    await expect.poll(() => sql("SELECT value FROM glpi_configs WHERE context='plugin:superpowers' AND name='creation_0_0'")).toBe('exclusive');
    await expect(page).toHaveURL(/#creation$/);
    await page.goto('/front/ticket.form.php');
    await expect(page).toHaveURL(/plugins\/superpowers\/front\/new.php/);
    await page.goto(configURL + '#creation');
    await form.locator('[name="creation[' + superProfile + ']"]').selectOption('standard');
    await expect(page.locator('#sp-save-status.bg-success')).toBeVisible();
    await expect.poll(() => sql("SELECT value FROM glpi_configs WHERE context='plugin:superpowers' AND name='creation_0_" + superProfile + "'")).toBe('standard');
    await page.goto('/front/ticket.php');
    await expect(page.locator('a[href$="/front/ticket.form.php"]')).not.toHaveCount(0);
    await page.goto('/front/ticket.form.php');
    await expect(page).toHaveURL(/front\/ticket.form.php$/);
  } finally {
    sql("DELETE FROM glpi_configs WHERE context='plugin:superpowers' AND name IN ('creation_0_0','creation_0_" + superProfile + "')");
  }
});

test('expired session cannot create a ticket through the native form', async ({ page }) => {
  const data = fixture('acl');
  const entity = data.entity;
  const { login: writer, profile } = data.users.writer;
  sql(`UPDATE glpi_profilerights SET rights=rights|4 WHERE profiles_id=${profile} AND name='ticket'`);
  policy(entity, 0, 'exclusive');
  await login(page, writer);
  await page.goto('/plugins/superpowers/front/new.php');
  const token = await page.locator('form.superpowers-compose [name=_glpi_csrf_token]').inputValue();
  const cookies = await page.context().cookies();
  const sid = cookies.find(cookie => cookie.name.startsWith('glpi_') && !cookie.name.endsWith('_rememberme')).value;
  expect(sid).toMatch(/^[a-f0-9]+$/);
  if (sql("SHOW TABLES LIKE 'glpi_users_sessions'")) {
    sql(`DELETE FROM glpi_users_sessions WHERE session_file='sess_${sid}'`);
  }
  compose('exec', 'glpi', 'rm', '-f', '/var/www/html/files/_sessions/sess_' + sid);
  const subject = 'Expired native ' + Date.now();
  const expired = await page.goto('/front/ticket.form.php');
  expect(expired.status()).toBe(200);
  await expect(page).toHaveTitle(/Access Denied/i);
  const post = await page.request.post('/front/ticket.form.php', { maxRedirects: 0, headers: { Referer: page.url() }, form: {
    add: '1', _glpi_csrf_token: token, entities_id: entity, name: subject, content: '.',
  } });
  expect(post.status()).toBe(302);
  expect(post.headers().location).toContain('error=3');
  const ajax = await page.request.get('/ajax/fuzzysearch.php', { maxRedirects: 0 });
  expect(ajax.status()).toBe(302);
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + subject + "'")).toBe('0');
  await page.goto('/');
  await expect(page.locator('#login_name')).toHaveCount(1);
});

test('native add cannot forge an exclusive target entity from a standard entity', async ({ page }) => {
  const data = fixture('acl');
  const entity = data.entity;
  const { login: writer, profile } = data.users.writer;
  sql(`UPDATE glpi_profilerights SET rights=rights|4 WHERE profiles_id=${profile} AND name='ticket'`);
  const child = sql(`SELECT entities_id FROM glpi_tickets WHERE id=${data.childTicket}`);
  policy(child, 0, 'exclusive');
  await login(page, writer);
  await page.goto('/plugins/superpowers/front/new.php');
  const token = await page.locator('form.superpowers-compose [name=_glpi_csrf_token]').inputValue();
  const subject = 'Forged target ' + Date.now();
  const response = await page.request.post('/front/ticket.form.php', { maxRedirects: 0, headers: { Referer: page.url() }, form: {
    add: '1', _glpi_csrf_token: token, entities_id: String(child), name: subject, content: '.', type: '1',
  } });
  expect(response.status()).toBe(302);
  expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + subject + "'")).toBe('0');
  await page.goto(response.headers().location || '/front/ticket.form.php');
  await expect(page.locator('body')).toContainText('Use Ticketmailer to create tickets');
});

test('SMTP outage during exclusive creation leaves one failed audit and no followup', async ({ page, request }) => {
  const data = fixture('acl');
  const entity = data.entity;
  const { login: writer, profile } = data.users.writer;
  sql(`UPDATE glpi_profilerights SET rights=rights|4 WHERE profiles_id=${profile} AND name='ticket'`);
  policy(entity, 0, 'exclusive');
  await login(page, writer);
  await page.goto('/plugins/superpowers/front/new.php');
  const subject = 'Outage exclusive ' + Date.now();
  await page.getByRole('combobox', { name: 'To', exact: true }).fill('patient@example.test');
  await page.fill('[name=subject]', subject);
  await page.frameLocator('iframe[id^=superpowers-new-body]').locator('body').fill('Outage acknowledgement');
  compose('stop', 'mailpit');
  try {
    await page.getByRole('button', { name: 'Create ticket and send', exact: true }).click();
    await expect(page).toHaveURL(/front\/log_entry.php\?id=/);
    const id = Number(sql("SELECT id FROM glpi_tickets WHERE name='" + subject + "'"));
    expect(id).toBeGreaterThan(0);
    expect(sql("SELECT COUNT(*) FROM glpi_tickets WHERE name='" + subject + "'")).toBe('1');
    expect(sql(`SELECT CONCAT(status,'/',timeline_status,'/',COALESCE(followups_id,0)) FROM glpi_plugin_superpowers_logs WHERE tickets_id=${id} ORDER BY id DESC LIMIT 1`)).toBe('failed/pending/0');
    expect(Number(sql(`SELECT CHAR_LENGTH(error_message) FROM glpi_plugin_superpowers_logs WHERE tickets_id=${id} ORDER BY id DESC LIMIT 1`))).toBeGreaterThan(0);
    expect(sql(`SELECT COUNT(*) FROM glpi_itilfollowups WHERE itemtype='Ticket' AND items_id=${id}`)).toBe('0');
    await expect(page.locator('.superpowers-error')).toContainText('Unable to send email.');
  } finally {
    compose('start', 'mailpit');
  }
  await expect.poll(async () => {
    try { return (await request.get(mailURL + '/api/v1/info')).ok(); } catch { return false; }
  }).toBe(true);
  const mails = await (await request.get(mailURL + '/api/v1/search?query=' + encodeURIComponent('subject:"' + subject + '"'))).json();
  expect(mails.messages).toHaveLength(0);
});