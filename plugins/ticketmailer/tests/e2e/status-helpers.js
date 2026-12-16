const { expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const compose = (...args) => execFileSync('docker', ['--context', process.env.TICKETMAILER_DOCKER_CONTEXT || 'rootless', 'compose', ...args], {cwd:path.resolve(__dirname,'../../../..'),encoding:'utf8'});
const sql = query => compose('exec','-T','db','mariadb','-uglpi','-pglpi','--batch','--skip-column-names','glpi','-e',query).trim();
const mailURL = process.env.TICKETMAILER_MAIL_URL || 'http://127.0.0.1:8025';
async function mailIDs(request) {
 const response=await request.get(mailURL+'/api/v1/messages?limit=10000');
 if (!response.ok()) throw new Error('Mailpit unavailable');
 return (await response.json()).messages.map(m=>m.ID).sort();
}
async function openDock(page, mode = 'email') {
  const action = mode === 'email' ? 'reply' : 'internal_note';
  await page.locator('.ticketmailer-action-' + action).click();
  const dock = page.locator('#ticketmailer-dock');
  await expect(dock).toBeVisible();
  await expect(dock.locator('[data-delivery-mode][value=' + mode + ']')).toBeChecked();
  await expect(dock.locator('[data-ticketmailer-panel=' + mode + ']')).toBeVisible();
  return dock;
}
module.exports={compose,sql,mailURL,mailIDs,openDock};
