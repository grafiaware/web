import { devices, expect, type Browser, type BrowserContext, type Page } from '@playwright/test';

import { scanPath } from './scan-path';
import { FLASH_TIMEOUT_MS, loadSeed, loginSeed } from './pages-vlna3';

/**
 * Kroky čtvrté vlny. Losování má vlastní layout (hláška je .msg, ne flash webu).
 * Profil návštěvníka je stránka Red; menu se nezakládá. Zapojení odešle
 * prohlížeč stejný POST jako tlačítko „Zapojit se do losování“ (souhlas, bez ankety).
 */

export const LOTTERY_NAME = 'Losování test';
export const UNKNOWN_CODE = 'ABCDEFGHJK23';
const STAFF_LOGIN = 'e2e_events_administrator';
const VISITOR_LOGIN = 'e2e_visitor';

export async function loginStaff(page: Page): Promise<void> {
  await loginSeed(page, STAFF_LOGIN, loadSeed().password);
}

export async function loginVisitor(page: Page): Promise<void> {
  await loginSeed(page, VISITOR_LOGIN, loadSeed().password);
}

export async function createOpenLottery(page: Page): Promise<number> {
  await page.goto('/events/v1/lottery', { waitUntil: 'domcontentloaded' });
  await page.locator('#name').fill(LOTTERY_NAME);
  await page.getByRole('button', { name: 'Založit' }).click();
  await expect(page.locator('.msg.success')).toContainText('Losování uloženo.', {
    timeout: FLASH_TIMEOUT_MS,
  });
  const id = lotteryIdFromUrl(page.url());
  await page.locator('#udaje select[name="status"]').selectOption('open');
  await page.locator('#udaje').getByRole('button', { name: 'Uložit' }).click();
  await page.waitForURL(/\/events\/v1\/lottery\/\d+#udaje/, { timeout: FLASH_TIMEOUT_MS });
  await expect(page.locator('.msg.success')).toContainText('Losování uloženo.', {
    timeout: FLASH_TIMEOUT_MS,
  });
  await expect(page.locator('#udaje select[name="status"]')).toHaveValue('open');
  return id;
}

/** Stránka Můj kód. Kód vznikne i bez zapojení. Vrací cestu skenu. */
export async function readVisitorScanPath(page: Page): Promise<string> {
  await page.goto('/events/v1/mycode/page', { waitUntil: 'domcontentloaded' });
  await expect(page.getByRole('heading', { name: 'Můj kód pro losování' })).toBeVisible({
    timeout: FLASH_TIMEOUT_MS,
  });
  const text = await page.locator('p.muted').filter({ hasText: /^Kód:/ }).innerText();
  return scanPath(text);
}

export async function submitJoin(page: Page, lotteryId: number): Promise<void> {
  const action = `${new URL(page.url()).origin}/events/v1/lottery/${lotteryId}/join`;
  await page.locator('body').evaluate((body, formAction) => {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = formAction;
    const consent = document.createElement('input');
    consent.type = 'hidden';
    consent.name = 'consent';
    consent.value = '1';
    const button = document.createElement('button');
    button.type = 'submit';
    button.textContent = 'Zapojit se do losování';
    form.append(consent, button);
    body.append(form);
  }, action);
  // Stránka už je na mycode, takže waitForURL by skončil hned. Čeká se na další GET po POST.
  const reloaded = page.waitForResponse(
    (response) => response.request().resourceType() === 'document'
      && /\/events\/v1\/mycode\/page/.test(response.url())
      && response.ok(),
    { timeout: FLASH_TIMEOUT_MS },
  );
  await page.getByRole('button', { name: 'Zapojit se do losování' }).click();
  await reloaded;
  await expect(page.locator('.msg.success')).toContainText('Jste zapojeni do losování', {
    timeout: FLASH_TIMEOUT_MS,
  });
  await expect(page.getByText('Zapojeno:')).toBeVisible();
}

export async function openScanner(page: Page, lotteryId: number): Promise<void> {
  await page.goto(`/events/v1/lottery/${lotteryId}/scanner`, { waitUntil: 'domcontentloaded' });
  await expect(page.getByRole('heading', { name: 'Skener' })).toBeVisible({
    timeout: FLASH_TIMEOUT_MS,
  });
  // Tlačítko kamery na stránce je, test ho neklike. Sken jde ručně nebo přes page.goto.
  await expect(page.locator('#start')).toBeVisible();
}

export async function submitManualCode(page: Page, code: string): Promise<void> {
  await page.locator('#manualCode').fill(code);
  await page.locator('#manual').getByRole('button', { name: 'Odeslat' }).click();
}

export async function createTwoTickets(page: Page, lotteryId: number): Promise<void> {
  await page.goto(`/events/v1/lottery/${lotteryId}/paper`, { waitUntil: 'domcontentloaded' });
  await page.locator('input[name="count"]').fill('2');
  await page.getByRole('button', { name: 'Vytvořit' }).click();
  await expect(page.locator('.msg.success')).toContainText(/Vytvořeny lístky 0001.0002\./, {
    timeout: FLASH_TIMEOUT_MS,
  });
}

/** Kód lístku z přehledu po vyhledání čísla. Vrací cestu skenu. */
export async function readPaperScanPath(page: Page, lotteryId: number, number: number): Promise<string> {
  const label = `Lístek č. ${String(number).padStart(4, '0')}`;
  await page.goto(`/events/v1/lottery/${lotteryId}/paper`, { waitUntil: 'domcontentloaded' });
  await page.locator('input[name="q"]').fill(String(number));
  await page.getByRole('button', { name: 'Hledat' }).click();
  await expect(page.getByRole('heading', { name: label })).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
  const text = await page.locator('p.muted').filter({ hasText: /^Kód:/ }).innerText();
  return scanPath(text);
}

/**
 * Druhý kontext: stejné přihlášení obsluhy, mobilní viewport a UA.
 * Kamera se nespouští. Volající kontext zavře.
 */
export async function openStaffPhone(
  browser: Browser,
  page: Page,
): Promise<{ context: BrowserContext; phone: Page }> {
  const context = await browser.newContext({
    ...devices['Pixel 5'],
    storageState: await page.context().storageState(),
    ignoreHTTPSErrors: true,
    baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'https://localhost',
  });
  const phone = await context.newPage();
  return { context, phone };
}

export async function expectNotFound(page: Page, path: string): Promise<void> {
  const response = await page.goto(path, { waitUntil: 'domcontentloaded' });
  expect(response, `odpověď ${path}`).not.toBeNull();
  expect(response!.status()).toBe(404);
}

function lotteryIdFromUrl(url: string): number {
  const match = url.match(/\/events\/v1\/lottery\/(\d+)/);
  if (!match?.[1]) {
    throw new Error('Po založení chybí adresa detailu losování.');
  }
  return Number(match[1]);
}

export { FLASH_TIMEOUT_MS, VISITOR_LOGIN };
