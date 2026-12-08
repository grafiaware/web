import { expect, test } from '@playwright/test';

import {
  createOpenLottery,
  createTwoTickets,
  expectNotFound,
  FLASH_TIMEOUT_MS,
  loginStaff,
  loginVisitor,
  LOTTERY_NAME,
  openScanner,
  openStaffPhone,
  readPaperScanPath,
  readVisitorScanPath,
  submitJoin,
  submitManualCode,
  UNKNOWN_CODE,
  VISITOR_LOGIN,
} from '../lib/pages-vlna4';

/**
 * Vrstva D, čtvrtá vlna: losování bez kamery a bez dumpu.
 * Body 4.11, 4.4b, 8.2, 8.7 a 10.3. Běží jen při E2E_LAYER_D=d nebo d0.
 * Red CMS, G0, smtp4dev UI, A16, A17, C2 a C3 tu nejsou.
 * Sken je page.goto v druhém kontextu. Tlačítko „Zapnout kameru“ se neklike.
 */

const layer = process.env.E2E_LAYER_D ?? '';

test.use({ screenshot: 'off', trace: 'off', video: 'off' });
test.setTimeout(120_000);

let lotteryId = 0;
let visitorScanPath = '';

test.describe.serial('vrstva D, losování', () => {
  test.skip(layer !== 'd', 'Nejdřív fixture --flags d a E2E_LAYER_D=d.');

  test('správce založí otevřené losování', async ({ page }) => {
    await loginStaff(page);
    lotteryId = await createOpenLottery(page);
    expect(lotteryId).toBeGreaterThan(0);
    await expect(page.getByRole('heading', { name: LOTTERY_NAME })).toBeVisible();
  });

  test('návštěvník se zapojí a stránka Můj kód ukáže kód', async ({ page }) => {
    await loginVisitor(page);
    visitorScanPath = await readVisitorScanPath(page);
    expect(visitorScanPath).toMatch(/^\/events\/v1\/scan\/[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{12}$/);
    await submitJoin(page, lotteryId);
  });

  test('4.11 obsluha otevře URL skenu v mobilním kontextu', async ({ page, browser }) => {
    await loginStaff(page);
    const { context, phone } = await openStaffPhone(browser, page);
    try {
      await phone.goto(visitorScanPath, { waitUntil: 'domcontentloaded' });
      await expect(phone.getByRole('heading', { name: VISITOR_LOGIN })).toBeVisible({
        timeout: FLASH_TIMEOUT_MS,
      });
      const card = phone.locator('.card', { has: phone.getByRole('heading', { name: LOTTERY_NAME }) });
      await expect(card.getByRole('button', { name: 'Vchod: vydat / prodloužit' })).toBeVisible();
      await expect(phone.locator('#start')).toHaveCount(0);
    } finally {
      await context.close();
    }
  });

  test('4.4b neznámý kód ABCDEFGHJK23', async ({ page }) => {
    await loginStaff(page);
    await openScanner(page, lotteryId);
    await submitManualCode(page, UNKNOWN_CODE);
    await expect(page.locator('#result')).toContainText('Neznámý kód.', { timeout: FLASH_TIMEOUT_MS });
  });

  test('správce vytvoří papírové lístky 0001 a 0002', async ({ page }) => {
    await loginStaff(page);
    await createTwoTickets(page, lotteryId);
  });

  test('8.2 ruční číslo 2 vydá lístek', async ({ page }) => {
    await loginStaff(page);
    await openScanner(page, lotteryId);
    await submitManualCode(page, '2');
    await expect(page.locator('#result')).toContainText('Lístek č. 0002', { timeout: FLASH_TIMEOUT_MS });
    await expect(page.locator('#result')).toContainText('Los vydán');
  });

  test('8.7 obsluha otevře URL lístku v mobilním kontextu', async ({ page, browser }) => {
    await loginStaff(page);
    const scanPath = await readPaperScanPath(page, lotteryId, 1);
    expect(scanPath).toMatch(/^\/events\/v1\/scan\/L[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{12}$/);
    const { context, phone } = await openStaffPhone(browser, page);
    try {
      await phone.goto(scanPath, { waitUntil: 'domcontentloaded' });
      await expect(phone).toHaveURL(/\/events\/v1\/lottery\/\d+\/paper\?q=0001/);
      await expect(phone.getByRole('heading', { name: 'Lístek č. 0001' })).toBeVisible({
        timeout: FLASH_TIMEOUT_MS,
      });
      await expect(phone.locator('#start')).toHaveCount(0);
    } finally {
      await context.close();
    }
  });
});

test.describe('vrstva D, vypnutý přepínač', () => {
  test.skip(layer !== 'd0', 'Nejdřív fixture --flags d0 a E2E_LAYER_D=d0.');

  test('10.3 lottery, mycode a scan jsou 404', async ({ page }) => {
    await expectNotFound(page, '/events/v1/lottery');
    await expectNotFound(page, '/events/v1/mycode/page');
    await expectNotFound(page, '/events/v1/scan/ABC');
  });
});
