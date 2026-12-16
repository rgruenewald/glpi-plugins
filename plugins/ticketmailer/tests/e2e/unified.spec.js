const { test, expect } = require('@playwright/test');
const { compose, sql, mailURL } = require('./status-helpers');

// GLPI cron may send unrelated receiver alerts in the same disposable stack.
async function ticketMail(request, ticket) {
    const response = await request.get(mailURL + '/api/v1/search?query=' + encodeURIComponent('Unified' + ticket));
    expect(response.ok()).toBe(true);
    return (await response.json()).messages.map(mail => mail.ID).sort();
}

for (const mode of ['empty', 'stale-save', 'solve', 'send', 'invalid', 'waiting', 'image', 'denied']) {
    test('Unified ticket reply: ' + mode, async ({page, request}) => {
        const denied = mode === 'denied';
        const fixture = JSON.parse(compose('exec','-T','--user','www-data','glpi','php','/usr/local/bin/e2e-fixture.php', denied ? 'acl' : 'default'));
        const ticket = denied ? fixture.ownTicket : fixture.ticket;
        const duplicate = mode === 'send' ? JSON.parse(compose('exec','-T','--user','www-data','glpi','php','/usr/local/bin/e2e-fixture.php')).ticket : null;
        if (duplicate) {
            sql('INSERT INTO glpi_tickets_tickets (tickets_id_1,tickets_id_2,link) VALUES (' + ticket + ',' + duplicate + ',2)');
            sql("UPDATE glpi_tickets_users SET alternative_email='duplicate@example.test',use_notification=1 WHERE type=1 AND tickets_id=" + duplicate);
        }
        const before = await ticketMail(request, ticket);
        const flags = "WHERE context='core' AND name IN ('use_notifications','notifications_mailing')";
        const original = sql('SELECT name,value FROM glpi_configs ' + flags).split('\n');
        sql("UPDATE glpi_tickets_users SET alternative_email='watcher@example.test',use_notification=1 WHERE type=1 AND tickets_id=" + ticket);
        sql('UPDATE glpi_configs SET value=1 ' + flags);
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
            await expect(form.locator('[name=reply_action]')).toHaveCount(0);
            if (mode === 'waiting') await status.selectOption('waiting');
            if (['solve', 'send', 'invalid'].includes(mode)) await status.selectOption('solved');
            if (['invalid', 'send', 'stale-save'].includes(mode)) {
                await to.fill(mode === 'invalid' ? 'bad-address' : 'recipient@example.test');
                await to.press('Enter');
                if (mode !== 'stale-save') await expect(status).toHaveValue('solved');
            }
            const marker = 'Unified' + ticket;
            const editor = form.frameLocator('iframe[id^=ticketmailer-body-html]').locator('body');
            await editor.fill(marker);
            await editor.press('Space');
            if (mode === 'empty' || denied) {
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
            if (mode === 'empty') {
                await form.locator('button[type=submit]').click();
                await expect(form.locator('[data-missing-recipient]')).toBeVisible();
                await expect(editor).toContainText(marker);
                await expect(form.locator('button[type=submit]')).toBeEnabled();
            } else if (['send', 'invalid'].includes(mode)) {
                await Promise.all([page.waitForNavigation(), form.locator('button[type=submit]').click()]);
            } else {
                // Submit without the client-side recipient check to exercise server enforcement.
                const response = page.waitForResponse(r => r.url().endsWith('/front/send.php'));
                await form.evaluate((node, stale) => {
                    tinymce.triggerSave();
                    if (stale) node.insertAdjacentHTML('beforeend', '<input name="reply_action" value="save">');
                    HTMLFormElement.prototype.submit.call(node);
                }, mode === 'stale-save');
                if (mode === 'stale-save') expect((await response).status()).toBe(400);
                else await response;
            }
            expect(sql("SELECT COUNT(*) FROM glpi_queuednotifications WHERE itemtype='Ticket' AND items_id=" + ticket)).toBe('0');
            const sent = mode === 'send';
            expect(sql('SELECT status FROM glpi_tickets WHERE id=' + ticket)).toBe(sent ? '5' : '1');
            if (duplicate) {
                expect(sql('SELECT status FROM glpi_tickets WHERE id=' + duplicate)).toBe('5');
                expect(sql("SELECT COUNT(*) FROM glpi_queuednotifications WHERE itemtype='Ticket' AND items_id=" + duplicate)).toBe('0');
            }
            if (!sent && !['empty', 'stale-save'].includes(mode)) {
                await expect(page.locator('.ticketmailer-errors')).toContainText(mode === 'invalid' ? 'bad-address' : 'At least one recipient');
                await expect(page.locator('textarea[name=body_html]')).toHaveValue(new RegExp(marker));
                if (mode === 'image') await expect(page.locator('[name=new_conversation]')).toBeChecked();
            }
            for (const table of ['glpi_itilfollowups', 'glpi_itilsolutions']) {
                expect(sql('SELECT COUNT(*) FROM ' + table + " WHERE itemtype='Ticket' AND items_id=" + ticket + " AND content LIKE '%" + marker + "%'" )).toBe(sent ? '1' : '0');
            }
            if (!sent) expect(sql("SELECT COUNT(*) FROM glpi_documents_items WHERE itemtype='Ticket' AND items_id=" + ticket)).toBe('0');
            expect((await ticketMail(request, ticket)).length).toBe(before.length + Number(sent));
            expect(sql('SELECT COUNT(*) FROM glpi_plugin_ticketmailer_logs WHERE tickets_id=' + ticket)).toBe(sent ? '1' : '0');
        } finally {
            for (const row of original) {
                const [key, value] = row.split('\t');
                sql('UPDATE glpi_configs SET value=' + Number(value) + " WHERE context='core' AND name='" + key + "'");
            }
        }
    });
}
