const { test, expect } = require('@playwright/test');
const { compose, sql, mailURL } = require('./status-helpers');

// GLPI cron may send unrelated receiver alerts in the same disposable stack.
async function ticketMail(request, ticket) {
    const response = await request.get(mailURL + '/api/v1/search?query=' + encodeURIComponent('Unified' + ticket));
    expect(response.ok()).toBe(true);
    return (await response.json()).messages.map(mail => mail.ID).sort();
}

for (const mode of ['save', 'solve', 'send', 'invalid', 'waiting', 'image', 'denied']) {
    test('Unified ticket reply: ' + mode, async ({page, request}) => {
        const denied = mode === 'denied';
        const fixture = JSON.parse(compose('exec','-T','--user','www-data','glpi','php','/usr/local/bin/e2e-fixture.php', denied ? 'acl' : 'default'));
        const ticket = denied ? fixture.ownTicket : fixture.ticket;
        const duplicate = mode === 'solve' ? JSON.parse(compose('exec','-T','--user','www-data','glpi','php','/usr/local/bin/e2e-fixture.php')).ticket : null;
        if (duplicate) {
            sql('INSERT INTO glpi_tickets_tickets (tickets_id_1,tickets_id_2,link) VALUES (' + ticket + ',' + duplicate + ',2)');
            sql("UPDATE glpi_tickets_users SET alternative_email='duplicate@example.test',use_notification=1 WHERE type=1 AND tickets_id=" + duplicate);
        }
        const previous = sql("SELECT value FROM glpi_configs WHERE context='plugin:ticketmailer' AND name='unified_replies'");
        const setting = "WHERE context='plugin:ticketmailer' AND name='unified_replies'";
        const before = await ticketMail(request, ticket);
        const flags = "WHERE context='core' AND name IN ('use_notifications','notifications_mailing')";
        const original = sql('SELECT name,value FROM glpi_configs ' + flags).split('\n');
        sql("UPDATE glpi_tickets_users SET alternative_email='watcher@example.test',use_notification=1 WHERE type=1 AND tickets_id=" + ticket);
        sql('UPDATE glpi_configs SET value=1 ' + flags);
        sql("INSERT INTO glpi_configs (context,name,value) VALUES ('plugin:ticketmailer','unified_replies','1') ON DUPLICATE KEY UPDATE value='1'");
        try {
            await page.goto('/');
            await page.fill('#login_name', denied ? fixture.users.writer.login : 'glpi');
            await page.fill('#login_password', denied ? 'E2E-local-only-123!' : 'glpi');
            await page.click('[name=submit]');
            await page.goto('/front/ticket.form.php?id=' + ticket);
            await expect(page.locator('.ticketmailer-action-internal_note')).toBeVisible();
            await expect(page.locator('.ticketmailer-action-solution')).toHaveCount(0);
            await page.click('.ticketmailer-action-reply');
            const form = page.locator('form.ticketmailer-compose:visible');
            const to = form.getByRole('combobox', {name:'To', exact:true});
            await expect(to).toBeVisible();
            for (const clear of await form.locator('.ticketmailer-recipient-clear:visible').all()) await clear.click();
            const status = form.locator('.ticketmailer-status select');
            await expect(form.locator('[name=reply_action]')).toHaveValue('save');
            if (!denied) await expect(status).toHaveValue('');
            if (mode === 'save') {
                // Uncommitted text must prevent saving. Removing it restores the public action.
                await to.fill('recipient@example.test');
                await expect(form.locator('[name=reply_action]')).toHaveValue('send');
                await to.fill('');
                await expect(form.locator('[name=reply_action]')).toHaveValue('save');
                await expect(status).toHaveValue('');
            }
            if (mode === 'waiting') await status.selectOption('waiting');
            else if (!denied && mode !== 'save') await status.selectOption('solved');
            if (mode === 'invalid') {
                await to.fill('bad-address');
                await to.press('Enter');
                await expect(form.locator('[name=reply_action]')).toHaveValue('send');
            }
            if (mode === 'send') {
                await to.fill('recipient@example.test');
                await to.press('Enter');
                await expect(status).toHaveValue('solved');
                await expect(form.locator('[name=reply_action]')).toHaveValue('send');
            }
            const marker = 'Unified' + ticket;
            const editor = form.frameLocator('iframe[id^=ticketmailer-body-html]').locator('body');
            await editor.fill(marker);
            await editor.press('Space');
            if (mode === 'save' || denied) {
                await form.locator('input.ticketmailer-file').setInputFiles({name:'saved.txt',mimeType:'text/plain',buffer:Buffer.from(marker)});
                await expect(form.locator('input[name$="[stored]"]')).toHaveCount(1);
            }
            if (mode === 'image') {
                await form.locator('.ticketmailer-options summary').click();
                await form.locator('[name=new_conversation]').check();
                await form.locator('.ticketmailer-options summary').click();
                await page.route('**/front/send.php', route => {
                    const body = route.request().postDataBuffer().toString().replace(marker, marker + '<img src="data:image/png;base64,AAAA">');
                    return route.continue({postData:body});
                });
            }
            await Promise.all([page.waitForNavigation(), form.locator('button[type=submit]').click()]);
            expect(sql("SELECT COUNT(*) FROM glpi_queuednotifications WHERE itemtype='Ticket' AND items_id=" + ticket)).toBe('0');
            expect(sql('SELECT status FROM glpi_tickets WHERE id=' + ticket)).toBe(({save:'1',invalid:'1',image:'1',waiting:'4',denied:'1'})[mode] || '5');
            if (duplicate) {
                expect(sql('SELECT status FROM glpi_tickets WHERE id=' + duplicate)).toBe('5');
                expect(sql("SELECT COUNT(*) FROM glpi_queuednotifications WHERE itemtype='Ticket' AND items_id=" + duplicate)).toBe('0');
            }
            if (denied) {
                await expect(page.locator('.ticketmailer-errors')).toContainText('Save incomplete');
                await expect(page.locator('textarea[name=body_html]')).toHaveValue(new RegExp(marker));
                expect(sql("SELECT COUNT(*) FROM glpi_documents_items WHERE itemtype='Ticket' AND items_id=" + ticket)).toBe('0');
                expect(sql("SELECT COUNT(*) FROM glpi_itilfollowups WHERE itemtype='Ticket' AND items_id=" + ticket)).toBe('0');
                expect(await ticketMail(request, ticket)).toEqual(before);
                return;
            }
            if (mode === 'save') expect(sql("SELECT COUNT(*) FROM glpi_documents_items WHERE itemtype='Ticket' AND items_id=" + ticket)).toBe('1');
            if (mode === 'image') {
                await expect(form.locator('[name=new_conversation]')).toBeChecked();
                await expect(form.locator('[data-ticketmailer-subject-marker]')).toBeHidden();
            }
            if (mode === 'invalid' || mode === 'image') {
                await expect(page.locator('.ticketmailer-errors')).toContainText(mode === 'invalid' ? 'bad-address' : 'embedded images');
                expect(await ticketMail(request, ticket)).toEqual(before);
                expect(sql('SELECT COUNT(*) FROM glpi_itilsolutions WHERE items_id=' + ticket)).toBe('0');
                return;
            }
            const table = mode === 'save' || mode === 'waiting' ? 'glpi_itilfollowups' : 'glpi_itilsolutions';
            expect(sql('SELECT COUNT(*) FROM ' + table + " WHERE itemtype='Ticket' AND items_id=" + ticket + " AND content LIKE '%" + marker + "%'")).toBe('1');
            expect((await ticketMail(request, ticket)).length).toBe(before.length + Number(mode === 'send'));
            expect(sql('SELECT COUNT(*) FROM glpi_plugin_ticketmailer_logs WHERE tickets_id=' + ticket)).toBe(mode === 'send' ? '1' : '0');
        } finally {
            for (const row of original) {
                const [key, value] = row.split('\t');
                sql('UPDATE glpi_configs SET value=' + Number(value) + " WHERE context='core' AND name='" + key + "'");
            }
            sql((previous === '' ? 'DELETE FROM glpi_configs ' : 'UPDATE glpi_configs SET value=' + Number(previous) + ' ') + setting);
        }
    });
}
