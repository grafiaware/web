import { expect, test, type Page } from '@playwright/test';

import { submitLogin } from '../lib/pages';

/**
 * Vrstva A, první vlna: last GET po cascade, menuSwap a ne-stránkovém GET (#338).
 * Nepotřebuje dump ani extra přepínač. Ikona vstupenky je PNG, když je vp.vstupenka zapnutá,
 * jinak 404. Ani jedno nesmí přepsat last GET.
 */

const FLASH_TIMEOUT_MS = 30_000;

test.use({ screenshot: 'off', trace: 'off', video: 'off' });
test.setTimeout(90_000);

test('cascade, menuSwap a ne-stránkový GET nechají návrat po POST na zobrazené stránce', async ({ page }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await acceptCookies(page);

  const menu = page.locator('[data-red-apiuri="red/v1/component/menuVertical"] a[data-red-content]');
  await expect(menu.first(), 'cascade menu').toBeVisible({ timeout: FLASH_TIMEOUT_MS });
  expect(await menu.count(), 'menu má víc položek').toBeGreaterThan(1);

  const before = ((await page.locator('main.page-content').innerText()) || '').slice(0, 80);
  const item = menu.nth(1);
  const href = await item.getAttribute('href');
  expect(href, 'odkaz položky menu').toMatch(/web\/v1\/page\/item\//);
  await item.click();

  await expect(page).toHaveURL(new RegExp(escapeRegExp(href!)), { timeout: FLASH_TIMEOUT_MS });
  const swapped = new URL(page.url()).pathname;
  await expect
    .poll(async () => ((await page.locator('main.page-content').innerText()) || '').slice(0, 80), {
      timeout: FLASH_TIMEOUT_MS,
    })
    .not.toBe(before);

  const cascade = await page.request.get('/web/v1/component/flash', {
    headers: { 'X-Cascade': '1' },
  });
  expect(cascade.status(), 'cascade flash').toBeLessThan(400);

  const nonPage = await page.request.get('/events/v1/ticket/icon/192');
  const type = nonPage.headers()['content-type'] ?? '';
  expect(
    nonPage.status() === 404 || type.startsWith('image/'),
    `ikona je stránka (${nonPage.status()} ${type})`,
  ).toBeTruthy();

  await page.locator('button.btn-login').click();
  await expect(page.locator('.modal.login')).toBeVisible();
  await submitLogin(page, 'neexistuje', 'spatne-heslo');
  await expect(page.locator('[data-info="flash"]')).toContainText('Neplatné přihlášení', {
    timeout: FLASH_TIMEOUT_MS,
  });
  await expect(page).toHaveURL(new RegExp(escapeRegExp(swapped)));
  await expect(page.locator('.logout')).toHaveCount(0);
});

async function acceptCookies(page: Page): Promise<void> {
  const accept = page.getByRole('button', { name: 'Přijmout všechny' });
  if (await accept.isVisible().catch(() => false)) {
    await accept.click();
  }
}

function escapeRegExp(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}
