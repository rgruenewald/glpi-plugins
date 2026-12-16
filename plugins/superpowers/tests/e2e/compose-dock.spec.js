const { test, expect } = require('@playwright/test');
const { compose, sql } = require('./status-helpers');
let ticket;

test.beforeAll(() => {
  // Reuse a known synthetic ticket when checking an already running dev stack.
  if (process.env.SUPERPOWERS_DOCK_TICKET_ID) {
    ticket = Number(process.env.SUPERPOWERS_DOCK_TICKET_ID);
    return;
  }
  const fixture = JSON.parse(compose('exec', '-T', '--user', 'www-data', 'glpi', 'php', '/usr/local/bin/e2e-fixture.php', 'history'));
  ticket = fixture.ticket;
  // A long enough synthetic history to exercise independent scrolling.
  const rows = Array.from({ length: 14 }, (_, index) => "('Ticket'," + ticket + ",NOW(),2,'E2E_DOCK_HISTORY_" + index + "',0,NOW(),NOW(),1)").join(', ');
  sql('INSERT INTO glpi_itilfollowups (itemtype, items_id, date, users_id, content, is_private, date_creation, date_mod, timeline_position) VALUES ' + rows);
});

async function login(page) {
  await page.goto('/');
  await page.locator('#login_name').fill('glpi');
  await page.locator('#login_password').fill('glpi');
  await page.locator('[name=submit]').click();
  await expect(page.locator('#login_name')).toHaveCount(0);
}

async function openTicket(page) {
  await page.goto('/front/ticket.form.php?id=' + ticket);
  await expect(page.locator('#itil-object-container .itil-left-side')).toBeVisible();
  await expect(page.locator('.superpowers-action-reply')).toBeVisible();
}

test('new email describes ticket roles and protects changes on cancel', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  await page.goto('/plugins/superpowers/front/new.php');
  const form = page.locator('form.superpowers-compose');
  await expect(form.locator('[name=sender_entity]')).toHaveAccessibleDescription(/ticket entity and signature/);
  await expect(form.getByRole('combobox', { name: 'To', exact: true })).toHaveAccessibleDescription(/requesters/);
  for (const field of ['cc', 'bcc']) await form.locator('[data-show-recipient=' + field + ']').click();
  await expect(form.getByRole('combobox', { name: 'CC', exact: true })).toHaveAccessibleDescription(/observers/);
  await expect(form.getByRole('combobox', { name: 'BCC', exact: true })).toHaveAccessibleDescription(/not added.*visible to everyone/);
  const cancel = form.getByRole('link', { name: 'Cancel' });
  await form.locator('[name=subject]').fill('Keep this message');
  for (const leave of [false, true]) {
    const dialog = page.waitForEvent('dialog');
    const clicked = cancel.click({ noWaitAfter: true });
    const prompt = await dialog;
    await (leave ? prompt.accept() : prompt.dismiss());
    await clicked;
    expect(prompt.type()).toBe('beforeunload');
    if (!leave) await expect(form.locator('[name=subject]')).toHaveValue('Keep this message');
  }
  await expect(page).toHaveURL(/\/front\/ticket\.php/);
});

test('private text stays separate and discard requires confirmation even after hiding', async ({ page }) => {
  await login(page);
  await openTicket(page);
  const reply = page.locator('.superpowers-action-reply');
  const dock = page.locator('#superpowers-dock');
  await reply.click();
  const mail = dock.locator('[data-superpowers-panel=email]').frameLocator('iframe').first().locator('body');
  const note = dock.locator('[data-superpowers-panel=internal_note]').frameLocator('iframe').first().locator('body');
  const discard = dock.locator('[data-discard]:visible');
  await dock.locator('[value=internal_note]').check();
  await note.fill('Private draft only');
  await note.press('Space');
  await dock.locator('[data-delivery-mode][value=email]').check();
  await expect(mail).not.toContainText('Private draft only');
  await dock.locator('[data-superpowers-dock-cancel]').click();
  await reply.click();
  for (const accept of [false, true]) {
    const dialog = page.waitForEvent('dialog');
    const clicked = discard.click();
    const confirm = await dialog;
    await (accept ? confirm.accept() : confirm.dismiss());
    await clicked;
    expect(confirm.type()).toBe('confirm');
    expect(confirm.message()).toBe(accept
      ? 'Discard changes to both the email and the internal note?'
      : 'Discard unsaved changes in this editor?');
    if (!accept) {
      await dock.locator('[name=subject]').fill('Edited reply');
      await dock.locator('[value=internal_note]').check();
      await expect(note).toContainText('Private draft only');
      await dock.locator('[data-delivery-mode][value=email]').check();
    }
  }
  await expect(dock).toHaveCount(0);
  await reply.click();
  await dock.locator('[value=internal_note]').check();
  await expect(note).not.toContainText('Private draft only');
});

test('dock separator preserves input focus and remembers the split for this tab', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page);
  await openTicket(page);
  const reply = page.locator('.superpowers-action-reply');
  await reply.click();
  const split = page.locator('.superpowers-dock-splitter');
  const subject = page.locator('#superpowers-dock [name=subject]');
  const timeline = page.locator('.superpowers-dock-open > .itil-timeline');
  await subject.focus();
  await expect(split).toHaveRole('separator');
  await expect(split).toHaveAttribute('aria-valuenow', '40');
  const initial = await timeline.boundingBox();
  const box = await split.boundingBox();
  const x = box.x + box.width / 2;
  const y = box.y + box.height / 2;
  await page.mouse.move(x, y);
  await page.mouse.down();
  await page.mouse.move(x + 100, y);
  await page.mouse.up();
  await expect(subject).toBeFocused();
  expect((await timeline.boundingBox()).width).toBeCloseTo(initial.width + 100, 0);
  const dragged = await split.getAttribute('aria-valuenow');
  await page.reload();
  await reply.click();
  await expect(split).toHaveAttribute('aria-valuenow', dragged);
  await split.press('ArrowLeft');
  await expect(split).toHaveAttribute('aria-valuenow', String(Number(dragged) - 1));
  for (const [key, limit] of [['Home', 'min'], ['End', 'max']]) {
    await split.press(key);
    await expect(split).toHaveAttribute('aria-valuenow', await split.getAttribute('aria-value' + limit));
    const widths = await timeline.evaluate((pane) => {
      const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
      return [pane.getBoundingClientRect().width / rem, document.querySelector('#superpowers-dock').getBoundingClientRect().width / rem];
    });
    expect(widths[0]).toBeGreaterThanOrEqual(20);
    expect(widths[1]).toBeGreaterThanOrEqual(30);
  }
  await split.dblclick();
  await expect(split).toHaveAttribute('aria-valuenow', '40');
  expect((await timeline.boundingBox()).width).toBeCloseTo(initial.width, 0);
  await page.setViewportSize({ width: 390, height: 844 });
  await expect(split).toBeHidden();
  await expect(page.locator('.superpowers-dock-switch')).toBeVisible();
});

test('desktop dock opens beside the timeline with independent scrolling', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page);
  await openTicket(page);
  await page.locator('.superpowers-action-reply').click();
  const dock = page.locator('#superpowers-dock');
  await expect(dock.locator('.superpowers-compose')).toBeVisible();
  // The entry stays non-modal: no dialog, no scroll lock, no backdrop.
  await expect(page.locator('.modal.show')).toHaveCount(0);
  expect(await page.evaluate(() => document.body.classList.contains('modal-open'))).toBe(false);
  await expect(page.locator('.superpowers-dock-switch')).toBeHidden();

  const geometry = await page.evaluate(() => {
    const box = (element) => {
      const rect = element.getBoundingClientRect();
      return { x: rect.x, y: rect.y, width: rect.width, height: rect.height };
    };
    const dock = document.querySelector('#superpowers-dock');
    const history = document.querySelector('#itil-object-container .itil-left-side > .itil-timeline');
    return {
      dock: box(dock),
      history: box(history),
      dockOverflow: getComputedStyle(dock.querySelector('.superpowers-dock-body')).overflowY,
      historyOverflow: getComputedStyle(history).overflowY,
    };
  });
  expect(geometry.history.x + geometry.history.width).toBeLessThanOrEqual(geometry.dock.x + 1);
  expect(Math.abs(geometry.history.y - geometry.dock.y)).toBeLessThanOrEqual(2);
  expect(Math.abs(geometry.history.height - geometry.dock.height)).toBeLessThanOrEqual(2);
  expect(geometry.history.width / (geometry.history.width + geometry.dock.width)).toBeCloseTo(0.4, 2);
  expect(geometry.dockOverflow).toBe('auto');
  expect(geometry.historyOverflow).toBe('auto');

  await expect(dock.locator('[name=include_history]')).not.toBeChecked();
  await dock.locator('[name=include_history]').check();
  await dock.locator('[data-history-preview] summary').click();
  await expect(dock.locator('[data-history-preview] [role=status]')).toContainText('E2E_DOCK_HISTORY_');
  await expect(dock.locator('[data-history-preview] [role=status]')).not.toContainText('E2E_PRIVATE_CONTEXT');
  await dock.locator('[name=include_history]').uncheck();
  await expect(dock.locator('[data-history-preview]')).toBeHidden();
  // A shorter desktop viewport makes the compact draft scroll independently.
  await page.setViewportSize({ width: 1440, height: 650 });
  await dock.locator('.superpowers-dock-body').evaluate(el => { el.scrollTop = 0; });
  const scroll = await page.evaluate(() => {
    const history = document.querySelector('#itil-object-container .itil-left-side > .itil-timeline');
    const body = document.querySelector('#superpowers-dock .superpowers-dock-body');
    const scrollable = history.scrollHeight > history.clientHeight && body.scrollHeight > body.clientHeight;
    history.scrollTop = 90;
    const historyAfter = history.scrollTop;
    const bodyAfter = body.scrollTop;
    body.scrollTop = 130;
    return { scrollable, historyAfter, bodyAfter, bodySet: body.scrollTop, historyUnchanged: history.scrollTop };
  });
  expect(scroll.scrollable).toBe(true);
  expect(scroll.historyAfter).toBeGreaterThan(0);
  expect(scroll.bodyAfter).toBe(0);
  expect(scroll.bodySet).toBeGreaterThan(0);
  expect(scroll.historyUnchanged).toBe(scroll.historyAfter);

  await dock.locator('.superpowers-dock-header .btn-close').click();
  await expect(dock).toHaveCount(0);
  await expect(page.locator('.superpowers-action-reply')).toBeVisible();
});

test('desktop dock fills the available viewport height and restores the ticket list link', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1294 });
  await login(page);
  await openTicket(page);
  const listLink = page.locator('#navigationheader a:has(> .ti-list-search)');
  const title = page.locator('#navigationheader .navigationheader-title');
  const history = page.locator('.superpowers-dock-open > .itil-timeline');
  const dock = page.locator('#superpowers-dock');
  const draft = dock.locator('.superpowers-dock-body');
  const send = dock.locator('.superpowers-actions button[type=submit]');
  await expect(listLink).toBeVisible();
  await page.locator('.superpowers-action-reply').click();
  await expect(dock.locator('.superpowers-compose')).toBeVisible();

  for (const height of [1294, 520, 900]) {
    await page.setViewportSize({ width: 1440, height });
    await expect.poll(async () => {
      const { y, height: paneHeight } = await dock.boundingBox();
      return Math.round(height - y - paneHeight);
    }).toBe(24);
    const [left, right] = await Promise.all([history.boundingBox(), dock.boundingBox()]);
    expect(left.y + left.height).toBeCloseTo(right.y + right.height, 0);
    await expect(listLink).toBeHidden();
    await expect(title).toContainText('(' + ticket + ')');
    await expect(title).toBeInViewport();
    await expect(title.locator('.itilstatus')).toBeInViewport();
    await draft.evaluate((element) => { element.scrollTop = element.scrollHeight; });
    await expect(send).toBeInViewport({ ratio: 1 });
  }
  await page.keyboard.press('Escape');
  await expect(dock).toHaveCount(0);
  await expect(listLink).toBeVisible();
});

for (const widths of [[560, 920, 1280], [1280, 992, 640, 1280]]) {
  test('dock close and ticket list icon follow pane changes at ' + widths.join(' → '), async ({ page }) => {
    await page.setViewportSize({ width: widths[0], height: 900 });
    await login(page);
    await openTicket(page);
    const reply = page.locator('.superpowers-action-reply');
    const listLink = page.locator('#navigationheader a:has(> .ti-list-search)');
    const workspace = page.locator('.superpowers-dock-open');
    const dock = page.locator('#superpowers-dock');
    const history = workspace.locator('> .itil-timeline');
    const switcher = workspace.locator('> .superpowers-dock-switch');
    const close = workspace.locator('> .superpowers-dock-switch > .btn-close')
      .or(dock.locator('.superpowers-dock-header > .btn-close')).filter({ visible: true });
    const subject = dock.locator('[name=subject]');
    const editor = dock.frameLocator('iframe[id^=superpowers-body-html]').locator('body');
    const ticketUrl = page.url();
    await expect(listLink).toBeVisible();
    await reply.click();
    await subject.fill('Dock draft survives resize');
    await editor.fill('Unsent layout check');

    for (const [index, width] of widths.entries()) {
      if (index > 0) await page.setViewportSize({ width, height: 900 });
      if (width === 560) {
        await expect(workspace).toHaveAttribute('data-superpowers-dock-layout', 'single');
        await expect(switcher).toBeVisible();
        await expect(history).toBeHidden();
        await expect(listLink).toBeHidden();
        await expect(close).toHaveCount(1);
        await close.click({ trial: true });
        await switcher.locator('[data-panel=history]').click();
        await expect(history).toBeVisible();
        await expect(dock).toBeHidden();
        await expect(close).toHaveCount(1);
        await close.click({ trial: true });
        await switcher.locator('[data-panel=draft]').click();
      } else if (width < 1280) {
        await expect(workspace).toHaveAttribute('data-superpowers-dock-layout', 'stacked');
        await expect(switcher).toBeHidden();
        await expect(history).toBeVisible();
        await expect(dock).toBeVisible();
        const [top, bottom] = await Promise.all([history.boundingBox(), dock.boundingBox()]);
        expect(top.y + top.height).toBeLessThanOrEqual(bottom.y + 1);
        expect(Math.abs(top.x - bottom.x)).toBeLessThanOrEqual(1);
        expect(Math.abs(top.width - bottom.width)).toBeLessThanOrEqual(1);
        await expect(listLink).toBeHidden();
        await expect(close).toHaveCount(1);
        await close.click({ trial: true });
      } else {
        await expect(workspace).toHaveAttribute('data-superpowers-dock-layout', 'split');
        await expect(switcher).toBeHidden();
        await expect(history).toBeVisible();
        const [left, right] = await Promise.all([history.boundingBox(), dock.boundingBox()]);
        expect(left.x + left.width).toBeLessThanOrEqual(right.x + 1);
        expect(Math.abs(left.y - right.y)).toBeLessThanOrEqual(1);
        await expect(listLink).toBeHidden();
        await expect(close).toHaveCount(1);
        await close.click({ trial: true });
      }
    }

    await close.click();
    await expect(dock).toHaveCount(0);
    await expect(listLink).toBeVisible();
    await expect(page).toHaveURL(ticketUrl);
    await reply.click();
    await expect(subject).toHaveValue('Dock draft survives resize');
    await expect(editor).toHaveText('Unsent layout check');
  });
}

// Measure the rendered item rather than comparing scrollTop across different containers.
function historyPosition(pane) {
  const bounds = pane.getBoundingClientRect();
  const footer = pane.closest('#itil-object-container').querySelector(':scope > .itil-footer');
  const controls = pane.parentElement.querySelector(':scope > .superpowers-dock-switch');
  const stickyEdge = controls?.getClientRects().length
    ? parseFloat(getComputedStyle(controls).top) + controls.offsetHeight : 0;
  const top = stickyEdge || Math.max(0, bounds.top);
  const footerTop = footer.getClientRects().length && getComputedStyle(footer).position === 'fixed'
    ? footer.getBoundingClientRect().top : innerHeight;
  const bottom = Math.min(innerHeight, bounds.bottom, footerTop);
  const items = [...pane.querySelectorAll('.itil-timeline > .timeline-item, :scope.itil-timeline > .timeline-item')];
  const index = items.findIndex((item) => {
    const rect = item.getBoundingClientRect();
    return rect.height > 0 && rect.bottom > top + 1 && rect.top < bottom;
  });
  return {
    index,
    offset: index < 0 ? null : items[index].getBoundingClientRect().top - top,
    width: pane.querySelector('.itil-timeline')?.clientWidth ?? pane.clientWidth,
  };
}

test('reply keeps a visible timeline entry across reverse scrolling and changing widths', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page);
  await openTicket(page);
  const action = page.locator('.superpowers-action-reply');
  const native = page.locator('#itil-object-container .itil-left-side');
  const history = native.locator(':scope > .itil-timeline');
  const dock = page.locator('#superpowers-dock');
  await action.focus();
  // Exercise wrapping even when the seeded history contains only short messages.
  await history.locator(':scope > .timeline-item').first().evaluate((item) => {
    const paragraph = document.createElement('p');
    paragraph.textContent = 'Synthetic long timeline text '.repeat(70);
    item.append(paragraph);
  });
  const reverse = await native.evaluate((pane) => {
    pane.scrollTop = -340;
    return pane.scrollTop;
  });
  expect(reverse).toBeLessThan(0);
  const before = await native.evaluate(historyPosition);
  expect(before.index).toBeGreaterThan(0);
  await page.keyboard.press('Enter');
  await expect(dock.locator('.superpowers-compose')).toBeVisible();
  const opened = await history.evaluate(historyPosition);
  expect(opened.width).not.toBe(before.width);
  expect(opened.index).toBe(before.index);
  expect(Math.abs(opened.offset - before.offset)).toBeLessThanOrEqual(2);

  await history.evaluate((pane) => { pane.scrollTop -= 240; });
  const inDock = await history.evaluate(historyPosition);
  expect(inDock.index).not.toBe(opened.index);
  await dock.locator('.btn-close').click();
  await expect(dock).toHaveCount(0);
  const closed = await native.evaluate(historyPosition);
  expect(closed.width).toBe(before.width);
  expect(closed.index).toBe(inDock.index);
  expect(Math.abs(closed.offset - inDock.offset)).toBeLessThanOrEqual(2);
  await expect(action).toBeFocused();
});

test('short mobile viewport keeps the timeline entry while only the ticket page scrolls', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 470 });
  await login(page);
  await openTicket(page);
  const action = page.locator('.superpowers-action-reply');
  const native = page.locator('#itil-object-container .itil-left-side');
  const history = native.locator(':scope > .itil-timeline');
  const dock = page.locator('#superpowers-dock');
  const footer = page.locator('#itil-object-container > .itil-footer');
  const switcher = page.locator('.superpowers-dock-switch');
  const close = switcher.getByRole('button', { name: /^(close|schließen)$/i });
  await expect(footer).toBeVisible();

  await page.mouse.move(195, 220);
  await page.mouse.wheel(0, 1200);
  await expect.poll(() => page.evaluate(() => document.scrollingElement.scrollTop)).toBeGreaterThan(0);
  expect(await native.evaluate((pane) => pane.scrollTop)).toBe(0);
  const before = await native.evaluate(historyPosition);
  expect(before.index).toBeGreaterThan(0);
  expect(await hitTarget(action)).toBe(true);
  await action.click();
  await expect(dock.locator('.superpowers-compose')).toBeVisible();
  await expect(footer).toBeHidden();
  await expect(dock.locator('.superpowers-dock-header .btn-close')).toBeHidden();
  const listLink = page.locator('#navigationheader a:has(> .ti-list-search)');
  await expect(listLink).toBeHidden();
  await switcher.locator('[data-panel=history]').click();
  await expect(history).toBeVisible();
  await expect(footer).toBeHidden();
  await expect(history).toHaveCSS('overflow-y', 'visible');
  await expect(native).toHaveCSS('overflow-y', 'visible');
  await expect.poll(() => hitTarget(close)).toBe(true);
  const opened = await history.evaluate(historyPosition);
  expect.soft(opened.index, 'native entry in dock').toBe(before.index);
  expect.soft(Math.abs(opened.offset - before.offset), 'offset in dock viewport').toBeLessThanOrEqual(2);

  const scrollBefore = await page.evaluate(() => window.scrollY);
  await page.mouse.move(195, 220);
  await page.mouse.wheel(0, 370);
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(scrollBefore);
  expect(await history.evaluate((pane) => pane.scrollTop)).toBe(0);
  await expect.poll(() => hitTarget(close)).toBe(true);
  const inDock = await history.evaluate(historyPosition);
  expect(inDock.index).not.toBe(opened.index);
  await close.click();
  await expect(dock).toHaveCount(0);
  await expect(footer).toBeVisible();
  await expect(listLink).toBeVisible();
  const closed = await native.evaluate(historyPosition);
  expect(closed.index, 'dock entry in native timeline').toBe(inDock.index);
  expect(Math.abs(closed.offset - inDock.offset), 'offset in native viewport').toBeLessThanOrEqual(2);
  await expect(action).toBeFocused();
  await expect.poll(() => hitTarget(action)).toBe(true);
});

async function hitTarget(locator) {
  return locator.evaluate((element) => {
    const rect = element.getBoundingClientRect();
    const hit = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2);
    return element.contains(hit);
  });
}

test('short mobile viewport keeps the keyboard and pointer targets clear of the native footer', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 470 });
  await login(page);
  await openTicket(page);
  const action = page.locator('.superpowers-action-reply');
  const dock = page.locator('#superpowers-dock');
  const draft = page.locator('.superpowers-dock-switch [data-panel=draft]');
  const timeline = page.locator('.superpowers-dock-switch [data-panel=history]');
  const close = page.locator('.superpowers-dock-switch .btn-close');
  await action.focus();
  await page.keyboard.press('Enter');
  await expect(draft).toBeFocused();
  await expect.poll(() => hitTarget(draft)).toBe(true);
  await page.keyboard.press('Tab');
  await expect(close).toBeFocused();
  await expect.poll(() => hitTarget(close)).toBe(true);
  const subject = dock.locator('[name=subject]');
  await subject.click();
  await subject.press('ControlOrMeta+a');
  await subject.pressSequentially('Visible without sending');
  await expect(subject).toBeFocused();
  await expect.poll(() => hitTarget(subject)).toBe(true);
  await timeline.click();
  await expect(dock).toBeHidden();
  await draft.click();
  await expect(subject).toHaveValue('Visible without sending');
  await close.click();
  await expect(dock).toHaveCount(0);
  await expect(action).toBeFocused();
  await expect.poll(() => hitTarget(action)).toBe(true);
  await action.click();
  await expect(subject).toHaveValue('Visible without sending');
  await timeline.click();
  await close.click();
  await expect(action).toBeFocused();
  await action.click();
  await expect(subject).toHaveValue('Visible without sending');
});

test('mobile navigation stays hidden while the dock is open and restores its expanded state', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  await openTicket(page);
  const navToggle = page.locator('.sidebar .navbar-toggler');
  const nav = page.locator('.sidebar #navbar-menu');
  const reply = page.locator('.superpowers-action-reply');
  const dock = page.locator('#superpowers-dock');
  const controls = page.locator('.superpowers-dock-switch');
  await navToggle.click();
  await expect(nav).toHaveClass(/\bshow\b/);
  await reply.click();
  await expect(dock.locator('.superpowers-compose')).toBeVisible();
  await expect(nav).toBeHidden();
  await expect(navToggle).toBeHidden();
  await controls.locator('[data-panel=history]').click();
  await expect(nav).toBeHidden();
  await expect(navToggle).toBeHidden();
  await controls.locator('.btn-close').click();
  await expect(nav).toBeVisible();
  await expect(navToggle).toBeVisible();
  await expect(navToggle).toHaveAttribute('aria-expanded', 'true');
  await expect(reply).toBeFocused();
});

test('cancel closes the dock without invoking Bootstrap or navigating', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page);
  await openTicket(page);
  const url = page.url();
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  const action = page.locator('.superpowers-action-reply');
  await action.click();
  const dock = page.locator('#superpowers-dock');
  await dock.locator('.superpowers-actions a.btn-secondary').click();
  await expect(dock).toHaveCount(0);
  await expect(action).toBeFocused();
  await expect(page).toHaveURL(url);
  await expect(page.locator('.modal.show, .modal-backdrop')).toHaveCount(0);
  expect(errors).toEqual([]);
});

const layoutPreference = /\/ajax\/(switchfoldmenu|itillayout)\.php$/;

for (const initiallyCollapsed of [false, true]) {
  test('reply restores the ' + (initiallyCollapsed ? 'collapsed' : 'expanded') + ' layout without writing preferences', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await login(page);
    await openTicket(page);
    const body = page.locator('body');
    const rail = page.locator('.sidebar.navbar-vertical');
    const tabs = page.locator('#tabspanel');
    const ticketPane = page.locator('#itil-object-container');
    const details = ticketPane.locator('.itil-right-side');
    const title = page.locator('#navigationheader .navigationheader-title');
    const action = page.locator('.superpowers-action-reply');
    const dock = page.locator('#superpowers-dock');
    if (initiallyCollapsed) {
      // Establish the state with native clicks without persisting it in the test stack.
      await page.route(layoutPreference, (route) => route.fulfill({ json: { success: true } }));
      await rail.locator('.reduce-menu').click();
      await ticketPane.locator('.itil-footer .collapse-panel').click();
      await expect(body).toHaveClass(/navbar-collapsed/);
      await expect(ticketPane).toHaveClass(/right-collapsed/);
    } else {
      await expect(body).not.toHaveClass(/navbar-collapsed/);
      await expect(ticketPane).not.toHaveClass(/right-collapsed/);
    }
    await expect(tabs).toBeVisible();
    await expect(details).toBeVisible();
    const footer = ticketPane.locator(':scope > .itil-footer');
    await expect(footer).toBeVisible();
    const width = (await rail.boundingBox()).width;
    const accordions = details.locator('.accordion-collapse.show');
    const initiallyOpen = await accordions.count();
    const writes = [];
    page.on('request', (request) => {
      if (layoutPreference.test(new URL(request.url()).pathname)) writes.push(request.url());
    });

    await action.click();
    await expect(dock.locator('.superpowers-compose')).toBeVisible();
    expect(await body.evaluate((element) => element.classList.contains('navbar-collapsed'))).toBe(initiallyCollapsed);
    await expect(rail).toBeHidden();
    await expect(footer).toBeHidden();
    expect(await page.locator('.page-wrapper').evaluate((element) => element.getBoundingClientRect().left)).toBe(0);
    await expect(tabs).toBeHidden();
    await expect(details).toBeHidden();
    await expect(title).toContainText('(' + ticket + ')');
    await expect(title).toBeInViewport();
    await expect(title.locator('.itilstatus')).toBeInViewport();
    const subject = dock.locator('[name=subject]');
    const editor = dock.frameLocator('iframe[id^=superpowers-body-html]').locator('body');
    await subject.fill('Dock draft survives closing');
    await editor.fill('Unsent layout check');
    await expect(dock.locator('.superpowers-actions button[type=submit]')).toBeVisible();
    await dock.locator('.superpowers-dock-header .btn-close').click();

    async function expectRestored() {
      await expect(dock).toHaveCount(0);
      await expect(tabs).toBeVisible();
      await expect(details).toBeVisible();
      await expect(rail).toBeVisible();
      await expect(footer).toBeVisible();
      await expect(accordions).toHaveCount(initiallyOpen);
      expect(await body.evaluate((element) => element.classList.contains('navbar-collapsed'))).toBe(initiallyCollapsed);
      expect(await ticketPane.evaluate((element) => element.classList.contains('right-collapsed'))).toBe(initiallyCollapsed);
      await expect.poll(async () => (await rail.boundingBox()).width).toBe(width);
    }
    await expectRestored();
    await expect(action).toBeFocused();
    await action.click();
    await expect(subject).toHaveValue('Dock draft survives closing');
    await expect(editor).toContainText('Unsent layout check');
    await editor.press('Escape');
    await expectRestored();
    expect(writes).toEqual([]);
  });
}

test('the actual work area controls the layout independently of viewport width', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page);
  await openTicket(page);
  await page.locator('.superpowers-action-reply').click();
  const dock = page.locator('#superpowers-dock');
  const workspace = page.locator('.superpowers-dock-open');
  const switcher = page.locator('.superpowers-dock-switch');
  const history = page.locator('.itil-left-side > .itil-timeline');
  await expect(dock.locator('.superpowers-compose')).toBeVisible();
  await expect(history).toBeVisible();
  await expect(workspace).toHaveAttribute('data-superpowers-dock-layout', 'split');
  await expect(switcher).toBeHidden();
  const listLink = page.locator('#navigationheader a:has(> .ti-list-search)');
  await expect(listLink).toBeHidden();

  const subject = dock.locator('[name=subject]');
  await subject.fill('Draft at all widths');
  const to = dock.getByRole('combobox', { name: 'To', exact: true });
  await to.fill('resize@example.test');
  await to.press('Enter');
  const body = dock.frameLocator('iframe[id^=superpowers-body-html]').locator('body');
  await body.fill('Keep this reply across layouts');
  await dock.locator('.superpowers-compose .superpowers-file').setInputFiles({
    name: 'resize.txt', mimeType: 'text/plain', buffer: Buffer.from('resize'),
  });
  await dock.locator('.superpowers-options > summary').click();
  await dock.locator('[name=new_conversation]').check();
  await page.keyboard.press('Escape');
  await expect(dock.locator('[name=new_conversation]')).toBeHidden();
  await dock.locator('[name=include_history]').check();
  const tabContent = page.locator('.superpowers-dock-tabs > .tab-content');
  await tabContent.evaluate((element) => { element.style.maxWidth = '800px'; });
  await expect(workspace).toHaveAttribute('data-superpowers-dock-layout', 'stacked');
  await expect(switcher).toBeHidden();
  await expect(listLink).toBeHidden();
  await expect(history).toBeVisible();
  await expect(dock).toBeVisible();
  const [top, bottom] = await Promise.all([history.boundingBox(), dock.boundingBox()]);
  expect(top.y + top.height).toBeLessThanOrEqual(bottom.y + 1);
  await expect(dock.locator('.superpowers-dock-body')).toHaveCSS('overflow-y', 'visible');
  await expect(dock.locator('.superpowers-actions')).toHaveCSS('position', 'static');
  await expect(subject).toHaveValue('Draft at all widths');

  await tabContent.evaluate((element) => { element.style.maxWidth = '500px'; });
  await expect(workspace).toHaveAttribute('data-superpowers-dock-layout', 'single');
  await expect(switcher).toBeVisible();
  await expect(history).toBeHidden();
  await expect(dock).toBeVisible();
  await expect(dock.locator('.superpowers-dock-body')).toHaveCSS('overflow-y', 'visible');
  await dock.locator('.superpowers-actions button[type=submit]').scrollIntoViewIfNeeded();
  await expect.poll(() => hitTarget(switcher.locator('.btn-close'))).toBe(true);
  await switcher.locator('[data-panel=history]').click();
  await expect(history).toBeVisible();
  await expect(dock).toBeHidden();
  await switcher.locator('[data-panel=draft]').click();
  await expect(subject).toHaveValue('Draft at all widths');
  await expect(body).toContainText('Keep this reply across layouts');
  await expect(dock.locator('[name=recipients_to]')).toHaveValue(/resize@example.test/);
  await expect(dock.locator('input[name="attachments[0][filename]"]')).toHaveValue('resize.txt');
  await expect(dock.locator('[name=include_history]')).toBeChecked();
  await expect(dock.locator('[data-routing-warning]')).toBeVisible();
  await switcher.locator('[data-panel=history]').click();
  await page.keyboard.press('Escape');
  await expect(dock).toHaveCount(0);
  await expect(page.locator('#tabspanel')).toBeVisible();
});

test('solution uses the shared status picker', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page);
  await openTicket(page);
  await expect(page.locator('.superpowers-action-solution')).toHaveCount(0);
  await page.locator('.superpowers-action-reply').click();
  const dock = page.locator('#superpowers-dock');
  await expect(dock.locator('.superpowers-compose')).toBeVisible();
  await expect(page.locator('.modal.show')).toHaveCount(0);
  await dock.locator('.superpowers-compose .superpowers-status select').selectOption('solved');
  await expect(dock.locator('[name=set_solved]')).toBeChecked();
  const solve = dock.getByRole('button', { name: 'Send and solve' });
  await expect(solve).toHaveAccessibleDescription(/saves the email text as the ticket solution/);
  await expect(dock.locator('[data-solution-help]')).toBeVisible();
  await dock.locator('.superpowers-compose .superpowers-status select').selectOption('');
  await expect(dock.getByRole('button', { name: 'Send email' })).toBeVisible();
  await expect(dock.locator('[data-solution-help]')).toBeHidden();
  await expect(dock.locator('[data-delivery-mode][value=email]')).toBeChecked();
  await expect(page.locator('#tabspanel')).toBeHidden();
  await expect(page.locator('.itil-right-side')).toBeHidden();
  await dock.locator('.superpowers-dock-header .btn-close').click();
  await expect(dock).toHaveCount(0);
  await expect(page.locator('#tabspanel')).toBeVisible();
  await expect(page.locator('.itil-right-side')).toBeVisible();
  await expect(page.locator('.superpowers-action-reply')).toBeFocused();
});

for (const width of [1440, 390]) {
  test('direct note and answer retain separate inputs in one dock ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    await login(page);
    await openTicket(page);
    const url = page.url();
    const dock = page.locator('#superpowers-dock');
    const note = dock.locator('[data-superpowers-panel=internal_note]');
    await page.locator('.superpowers-action-internal_note').click();
    await expect(dock.locator('[data-delivery-mode][value=internal_note]')).toBeChecked();
    await expect(note.locator('[name=_superpowers_internal_note]')).toHaveCount(1);
    await expect(page.locator('.modal.show, .modal-backdrop')).toHaveCount(0);
    const body = note.frameLocator('iframe').first().locator('body');
    await body.fill('Only for the team');
    await note.locator('.superpowers-note-cancel').click();
    await page.locator('.superpowers-action-reply').click();
    await expect(dock.locator('[data-delivery-mode][value=email]')).toBeChecked();
    await expect(dock.locator('[data-superpowers-panel=email]').frameLocator('iframe').first().locator('body')).not.toContainText('Only for the team');
    await dock.locator('[name=subject]').fill('Shared workspace');
    await dock.locator('[data-superpowers-dock-cancel]').click();
    await page.locator('.superpowers-action-internal_note').click();
    await expect(body).toHaveText('Only for the team');
    await dock.locator('[data-delivery-mode][value=email]').check();
    await expect(dock.locator('[name=subject]')).toHaveValue('Shared workspace');
    await expect(page.locator('.superpowers-dock')).toHaveCount(1);
    expect(page.url()).toBe(url);
  });
}

test('mobile history and draft toggle keeps text, caret, recipients, attachment, status and position', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  await openTicket(page);
  await page.locator('.superpowers-action-reply').click();
  const dock = page.locator('#superpowers-dock');
  const draft = page.locator('.superpowers-dock-switch [data-panel="draft"]');
  const historyButton = page.locator('.superpowers-dock-switch [data-panel="history"]');
  await expect(dock.locator('.superpowers-compose')).toBeVisible();
  await expect(draft).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('#tabspanel-select')).toBeHidden();
  await expect(page.locator('#navigationheader .navigationheader-title .itilstatus')).toBeInViewport();

  const to = dock.getByRole('combobox', { name: 'To', exact: true });
  await to.fill('dock@example.test');
  await to.press('Enter');
  await expect(dock.locator('[name=recipients_to]')).toHaveValue(/dock@example.test/);
  await dock.locator('[name=subject]').fill('Dock state check');
  const body = dock.frameLocator('iframe[id^=superpowers-body-html]').locator('body');
  await body.fill('Dock body text that must survive the view switch.');
  const file = dock.locator('.superpowers-compose .superpowers-file');
  await file.setInputFiles({ name: 'dock.txt', mimeType: 'text/plain', buffer: Buffer.from('dock attachment') });
  const waiting = dock.locator('[name=set_waiting]');
  await expect(dock.locator('input[name="attachments[0][filename]"]')).toHaveValue('dock.txt');
  const waitingBefore = !(await waiting.isChecked());
  await dock.locator('.superpowers-status select:visible').selectOption(waitingBefore ? 'waiting' : '');

  // Switching Email -> Internal note -> Email must keep the email draft.
  await dock.locator('[data-delivery-mode][value=internal_note]').check();
  await expect(dock.locator('[name=_superpowers_internal_note]')).toHaveCount(1);
  await dock.locator('[data-delivery-mode][value=email]').check();
  const selection = await body.evaluate((element) => {
    element.focus();
    const walker = element.ownerDocument.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    let text;
    while ((text = walker.nextNode()) && !text.data.includes('Dock body text')) { /* Find the editor text node. */ }
    const cursor = element.ownerDocument.getSelection();
    cursor.collapse(text, 7);
    return cursor.anchorOffset;
  });
  const send = dock.locator('.superpowers-actions button[type=submit]');
  const draftBody = dock.locator('.superpowers-dock-body');
  const close = page.locator('.superpowers-dock-switch .btn-close');
  const start = await page.evaluate(() => scrollY);
  // Use the ticket surface, not the editor iframe, as the wheel target.
  await close.hover();
  // Wheel events can be applied in smaller steps than the requested delta.
  // Scroll the actual ticket until the last action is reachable, without focusing it.
  for (let step = 0; step < 8 && (step === 0 || !(await hitTarget(send))); step++) {
    const offset = await page.evaluate(() => scrollY);
    await page.mouse.wheel(0, 600);
    await expect.poll(() => page.evaluate(() => scrollY)).toBeGreaterThan(offset);
  }
  await expect.poll(() => hitTarget(send)).toBe(true);
  await expect.poll(() => hitTarget(close)).toBe(true);
  const draftScroll = await page.evaluate(() => scrollY);
  expect(draftScroll).toBeGreaterThan(start);
  await expect(draftBody).toHaveCSS('overflow-y', 'visible');
  expect(await draftBody.evaluate((element) => element.scrollTop)).toBe(0);

  await historyButton.click();
  await expect(historyButton).toHaveAttribute('aria-pressed', 'true');
  await expect(dock).toBeHidden();
  const history = page.locator('#itil-object-container .itil-left-side > .itil-timeline');
  await expect(history).toBeVisible();
  const timelineStart = await page.evaluate(() => scrollY);
  await page.mouse.move(195, 600);
  await page.mouse.wheel(0, 470);
  await expect.poll(() => page.evaluate(() => scrollY)).toBeGreaterThan(timelineStart);
  await expect.poll(() => hitTarget(close)).toBe(true);
  const historyScroll = await page.evaluate(() => scrollY);

  await draft.click();
  await expect(dock).toBeVisible();
  await expect(draft).toHaveAttribute('aria-pressed', 'true');
  await expect(dock.locator('[name=recipients_to]')).toHaveValue(/dock@example.test/);
  await expect(dock.locator('[name=subject]')).toHaveValue('Dock state check');
  await expect(dock.frameLocator('iframe[id^=superpowers-body-html]').locator('body')).toContainText('Dock body text that must survive the view switch.');
  await expect(dock.locator('input[name="attachments[0][filename]"]')).toHaveValue('dock.txt');
  if (waitingBefore) {
    await expect(waiting).toBeChecked();
  } else {
    await expect(waiting).not.toBeChecked();
  }
  expect(selection).toBe(7);
  expect(await body.evaluate((element) => element.ownerDocument.getSelection().anchorOffset)).toBe(selection);
  expect(Math.abs(await page.evaluate(() => scrollY) - draftScroll)).toBeLessThanOrEqual(2);

  await historyButton.click();
  expect(Math.abs(await page.evaluate(() => scrollY) - historyScroll)).toBeLessThanOrEqual(2);
  await close.click();
  const reply = page.locator('.superpowers-action-reply');
  await expect(reply).toBeFocused();
  await expect(reply).not.toHaveClass(/superpowers-dock-return-focus/);
  await reply.click();
  await expect.poll(() => hitTarget(send)).toBe(true);
  expect(Math.abs(await page.evaluate(() => scrollY) - draftScroll)).toBeLessThanOrEqual(2);
  await body.click();
  await body.press('Escape');
  await expect(dock).toHaveCount(0);
  await expect(reply).toBeFocused();
  await expect(reply).toHaveCSS('outline-style', 'solid');
  await expect(reply).toHaveCSS('outline-width', '2px');
  await page.keyboard.press('Tab');
  await expect(reply).not.toHaveClass(/superpowers-dock-return-focus/);
});

test('knowledge base copies an article without replacing the private note', async ({ context, page }) => {
  const name = 'TicketmailerDockKnowledge' + ticket;
  const article = 'Synthetic article to copy';
  const itemId = Number(sql(
    "INSERT INTO glpi_knowbaseitems (name, answer, users_id, is_faq, date_creation, date_mod) VALUES ('" + name + "','<p>" + article + "</p>',2,1,NOW(),NOW()); " +
    'SET @article = LAST_INSERT_ID(); ' +
    'INSERT INTO glpi_entities_knowbaseitems (knowbaseitems_id, entities_id, is_recursive) VALUES (@article, 0, 1); ' +
    'SELECT @article;'
  ));
  try {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await login(page);
    await openTicket(page);
    await page.locator('.superpowers-action-reply').click();
    const dock = page.locator('#superpowers-dock');
    await dock.locator('[data-delivery-mode][value=internal_note]').check();
    const note = dock.locator('[data-superpowers-panel=internal_note]');
    const body = note.frameLocator('iframe.tox-edit-area__iframe').locator('body');
    const draft = 'Existing private note must remain';
    await body.fill(draft);
    await page.evaluate(() => navigator.clipboard.writeText('Clipboard before selection'));
    await note.locator('button.superpowers-knowledge-search').click();
    const dialog = page.locator('#modal_search_knowbaseitem');
    const search = dialog.locator('[name=contains]');
    await search.fill(name);
    await dialog.locator('button[name=search]').click();
    const entry = dialog.locator('.list-group-item[data-knowbaseitem-id="' + itemId + '"]');
    await entry.locator('button.use-knowbaseitem').click();
    await expect(dialog).toBeHidden();
    await expect.poll(() => page.evaluate(() => navigator.clipboard.readText())).toBe(article);
    await expect(body).toHaveText(draft);
    await expect(page.locator('body')).not.toHaveClass(/modal-open/);
    await expect(dock).toBeVisible();
  } finally {
    sql('DELETE FROM glpi_entities_knowbaseitems WHERE knowbaseitems_id = ' + itemId + '; DELETE FROM glpi_knowbaseitems WHERE id = ' + itemId);
  }
});

test('unrecognised timeline layout falls back to the protected form page', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page);
  await openTicket(page);
  await page.evaluate(() => {
    const history = document.querySelector('#itil-object-container .itil-left-side > .itil-timeline');
    history.classList.remove('itil-timeline');
    history.classList.add('itil-timeline-alt');
  });
  await page.locator('.superpowers-action-reply').click();
  await expect(page.locator('#superpowers-dock')).toHaveCount(0);
  await expect(page).toHaveURL(/front\/compose\.php/);
  await expect(page.locator('.superpowers-compose')).toBeVisible();
  await expect(page.locator('.modal.show')).toHaveCount(0);
  await page.locator('.superpowers-actions a[data-superpowers-dock-cancel]').click();
  await expect(page.locator('.modal-backdrop')).toHaveCount(0);
  await expect(page).toHaveURL(/ticket\.form\.php/);
});
