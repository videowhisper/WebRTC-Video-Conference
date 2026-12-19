import { test, expect } from '@playwright/test';

test('first call proves the callback, checks TURN and creates a key-only invitation', async ({ page, browser }) => {
  test.skip(!process.env.VWC_WP_TEST_URL, 'Owned WordPress fixture required');
  const base = process.env.VWC_WP_TEST_URL;
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('password');
  await page.locator('#wp-submit').click();
  await expect(page).toHaveURL(/wp-admin/);
  let sockets = 0;
  page.on('websocket', () => sockets++);
  const url = base + '/wp-admin/edit.php?post_type=vwconf_meeting&page=vwconf-settings&tab=setup';
  await page.goto(url);
  const check = page.getByRole('button', { name: 'Run connection checks' });
  await expect(check).toBeEnabled();
  expect(sockets).toBe(0);
  await check.click();
  await expect(page.getByText('Connected to the conference service.', { exact: true })).toBeVisible({ timeout: 15000 });
  await expect(page.getByText('This WordPress callback verified the test ticket.', { exact: true })).toBeVisible();
  const turn = process.env.VWC_TEST_TURN_URL ? 'Allocated a TURN relay from this browser.' : 'The signaling server did not supply a TURN relay.';
  await expect(page.getByText(turn, { exact: false })).toBeVisible({ timeout: 12000 });
  const create = page.getByRole('button', { name: 'Create private test room' });
  if (await create.isVisible()) await create.click();
  const link = page.getByLabel('Test invitation link', { exact: true });
  const invite = new URL(await link.inputValue());
  expect(invite.searchParams.get('key')).toMatch(/^[a-f0-9]{64}$/);
  await page.reload();
  await expect(link).toHaveValue(invite.href);
  const guest = await browser.newContext();
  try {
    const bare = new URL(invite);
    bare.searchParams.delete('key');
    expect((await guest.request.get(bare.href)).status()).toBe(403);
    const allowed = await guest.request.get(invite.href);
    expect(allowed.status()).toBe(200);
    expect(allowed.headers()['cache-control']).toContain('no-store');
    expect(await allowed.text()).toContain('window.videowhisperConfig');
  } finally {
    await guest.close();
  }
});
