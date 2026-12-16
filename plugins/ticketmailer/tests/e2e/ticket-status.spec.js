const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { mailIDs, openDock } = require('./status-helpers');
let capturedMail;
test.beforeEach(async ({request}) => { capturedMail = await mailIDs(request); });
test.afterEach(async ({request}, info) => {
 if (/stale|forged|UPDATE alone|profile lifecycle/.test(info.title)) expect(await mailIDs(request)).toEqual(capturedMail);
});
const compose = (...args) => execFileSync('docker', ['--context', process.env.TICKETMAILER_DOCKER_CONTEXT || 'rootless', 'compose', ...args], { cwd: path.resolve(__dirname, '../../../..'), encoding: 'utf8' });
const sql = query => compose('exec', '-T', 'db', 'mariadb', '-uglpi', '-pglpi', '--batch', '--skip-column-names', 'glpi', '-e', query).trim();
async function fixture(page, status) {
 const f = JSON.parse(compose('exec', '-T', '--user', 'www-data', 'glpi', 'php', '/usr/local/bin/e2e-fixture.php'));
 sql('UPDATE glpi_tickets SET status=' + status + ' WHERE id=' + f.ticket);
 await page.goto('/');
 await page.locator('#login_name').fill('glpi');
 await page.locator('#login_password').fill('glpi');
 await page.locator('[name=submit]').click();
 await page.goto('/front/ticket.form.php?id=' + f.ticket);
 return f;
}
async function preserveStatus(panel,status) {
 const picker=panel.locator('.ticketmailer-status select');
 if(status===5) {
  await expect(picker).toHaveCount(0);
  return;
 }
 if(status===4) await expect(picker.locator('option[value=waiting]')).toHaveCount(0);
 await picker.selectOption('');
 await expect(picker).toHaveValue('');
}
async function fillNote(panel) {
 await panel.frameLocator('iframe').locator('body').fill('Synthetic private status '+Date.now());
 await panel.frameLocator('iframe').locator('body').press('Space');
}
async function fillEmail(dock, subject) {
 const form=dock.locator('form.ticketmailer-compose');
 const to=form.getByRole('combobox',{name:'To',exact:true});
 const clear = to.locator('..').locator('.ticketmailer-recipient-clear');
 if (await clear.isVisible()) await clear.click();
 await to.fill('status@example.test'); await to.press('Enter');
 await form.locator('[name=subject]').fill(subject);
 await form.frameLocator('iframe[id^=ticketmailer-body-html]').locator('body').fill('Synthetic status test');
 return form;
}
for (const status of [1,4,5]) {
 test('email without status action preserves status ' + status, async ({page}) => {
  const f=await fixture(page,status);
  if(status===5) {
   await expect(page.locator('.ticketmailer-action-internal_note')).toBeVisible();
   await expect(page.locator('.ticketmailer-action-solution')).toHaveCount(0);
   await page.screenshot({path: path.join(process.env.TICKETMAILER_E2E_REPORT_DIR || 'test-results', 'status-solved-actions.png')});
  }
  const dock=await openDock(page);
  if(status===5) await expect(dock.locator('.alert[role=status]')).toContainText('This ticket is solved or closed.');
  if(status!==1) await expect(dock.locator('[name=set_waiting]')).toHaveCount(0);
  if(status===5) await expect(dock.locator('[name=set_solved]')).toHaveCount(0);
  const form=await fillEmail(dock,'Status preserve '+Date.now());
  await form.locator('input[type=file].ticketmailer-file').setInputFiles({name:'status.txt',mimeType:'text/plain',buffer:Buffer.from('Keep status '+status)});
  await expect(form.locator('input[name$="[stored]"]')).toHaveCount(1);
  await preserveStatus(form,status);
  await form.getByRole('button',{name:'Send email',exact:true}).click();
  await expect(page).toHaveURL(new RegExp('/front/ticket[.]form[.]php[?]id='+f.ticket));
  await expect.poll(()=>sql('SELECT timeline_status FROM glpi_plugin_ticketmailer_logs WHERE tickets_id='+f.ticket)).toBe('recorded');
  expect(sql('SELECT status FROM glpi_tickets WHERE id='+f.ticket)).toBe(String(status));
  expect(sql('SELECT COUNT(*) FROM glpi_documents_items WHERE itemtype="Ticket" AND items_id='+f.ticket)).toBe('1');
 });
 test('private note without status action preserves status ' + status, async ({page}) => {
  const f=await fixture(page,status); const dock=await openDock(page,'internal_note');
  const panel=dock.locator('[data-ticketmailer-panel=internal_note]');
  await expect(panel).toBeVisible();
  if(status!==1) await expect(panel.locator('[name=pending]')).toHaveCount(0);
  if(status===5) await expect(panel.locator('[name=_ticketmailer_set_solved]')).toHaveCount(0);
  await preserveStatus(panel,status);
  await fillNote(panel);
  await panel.locator('button[name=add]').click();
  await expect(page).toHaveURL(new RegExp('/front/ticket[.]form[.]php[?]id='+f.ticket));
  expect(sql('SELECT status FROM glpi_tickets WHERE id='+f.ticket)).toBe(String(status));
  await expect.poll(()=>sql('SELECT is_private FROM glpi_itilfollowups WHERE items_id='+f.ticket+' AND itemtype="Ticket" ORDER BY id DESC LIMIT 1')).toBe('1');
  expect(sql('SELECT status FROM glpi_tickets WHERE id='+f.ticket)).toBe(String(status));
 });
}
test('switching timeline actions preserves independent status choices in one dock', async ({page})=>{
 await fixture(page,1);
 const dock=await openDock(page);
 const mail=dock.locator('[data-ticketmailer-panel=email] .ticketmailer-status select');
 const note=dock.locator('[data-ticketmailer-panel=internal_note] .ticketmailer-status select');
 await mail.selectOption('solved');
 await dock.locator('[data-ticketmailer-dock-cancel]').click();
 await openDock(page,'internal_note');
 await expect(note).not.toHaveValue('solved');
 await note.selectOption('waiting');
 await dock.locator('.ticketmailer-note-cancel').click();
 await openDock(page);
 await expect(mail).toHaveValue('solved');
 await dock.locator('[data-delivery-mode][value=internal_note]').check();
 await expect(note).toHaveValue('waiting');
});
test('stale email is rejected before audit and SMTP', async ({page})=>{
 const f=await fixture(page,1); const dock=await openDock(page); const form=await fillEmail(dock,'Stale '+Date.now());
 sql('UPDATE glpi_tickets SET status=5 WHERE id='+f.ticket);
 await form.getByRole('button',{name:'Send email',exact:true}).click();
 await expect(page.locator('body')).toContainText('The ticket status has changed.');
 expect(sql('SELECT COUNT(*) FROM glpi_plugin_ticketmailer_logs WHERE tickets_id='+f.ticket)).toBe('0');
 expect(sql('SELECT status FROM glpi_tickets WHERE id='+f.ticket)).toBe('5');
});

for (const mode of ['email','internal_note']) {
 for (const target of [4,5]) {
  test(mode+' explicitly changes open ticket to '+target, async ({page})=>{
   const f=await fixture(page,1); const dock=await openDock(page,mode);
   if(mode==='email') {
    const form=await fillEmail(dock,'Explicit status '+Date.now());
    await form.locator('.ticketmailer-status select').selectOption(target===4?'waiting':'solved');
    await expect(form.locator('[name=set_waiting]')).toBeChecked({checked:target===4});
    await expect(form.locator('[name=set_solved]')).toBeChecked({checked:target===5});
    await form.getByRole('button',{name:'Send email',exact:true}).click();
    await expect.poll(()=>sql('SELECT COUNT(*) FROM glpi_plugin_ticketmailer_logs WHERE status="sent" AND tickets_id='+f.ticket)).toBe('1');
   } else {
    const panel=dock.locator('[data-ticketmailer-panel=internal_note]'); await fillNote(panel);
    await panel.locator('.ticketmailer-status select').selectOption(target===4?'waiting':'solved');
    await expect(panel.locator('input[type=checkbox][name=pending]')).toBeChecked({checked:target===4});
    await expect(panel.locator('[name=_ticketmailer_set_solved]')).toBeChecked({checked:target===5});
    await panel.locator('button[name=add]').click();
    await expect.poll(()=>sql('SELECT is_private FROM glpi_itilfollowups WHERE itemtype="Ticket" AND items_id='+f.ticket)).toBe('1');
    expect(sql('SELECT COUNT(*) FROM glpi_plugin_ticketmailer_logs WHERE tickets_id='+f.ticket)).toBe('0');
   }
   await expect.poll(()=>sql('SELECT status FROM glpi_tickets WHERE id='+f.ticket)).toBe(String(target));
  });
 }
}
test('forged waiting action on solved ticket sends nothing',async ({page})=>{
 const f=await fixture(page,5); const dock=await openDock(page);
 const token=await dock.locator('form.ticketmailer-compose [name=_glpi_csrf_token]').inputValue();
 const response=await page.request.post('/plugins/ticketmailer/front/send.php',{form:{
  reply_token:await dock.locator('[name=reply_token]').inputValue(),
  _glpi_csrf_token:token,tickets_id:String(f.ticket),expected_status:'5',delivery_mode:'email',
  recipients_to:'status@example.test',subject:'Forbidden status',body_html:'<p>Forbidden status</p>',set_waiting:'1'
 }});
 expect(await response.text()).toContain('GLPI does not allow the selected ticket status change.');
 expect(sql('SELECT COUNT(*) FROM glpi_plugin_ticketmailer_logs WHERE tickets_id='+f.ticket)).toBe('0');
 expect(sql('SELECT status FROM glpi_tickets WHERE id='+f.ticket)).toBe('5');
});
test('stale native note is rejected without a followup',async ({page})=>{
 const f=await fixture(page,1); const dock=await openDock(page,'internal_note');
 const panel=dock.locator('[data-ticketmailer-panel=internal_note]'); await fillNote(panel);
 sql('UPDATE glpi_tickets SET status=5 WHERE id='+f.ticket);
 await panel.locator('button[name=add]').click();
 await expect(page.locator('body')).toContainText('The ticket status has changed.');
 expect(sql('SELECT COUNT(*) FROM glpi_itilfollowups WHERE itemtype="Ticket" AND items_id='+f.ticket)).toBe('0');
 expect(sql('SELECT status FROM glpi_tickets WHERE id='+f.ticket)).toBe('5');
});
