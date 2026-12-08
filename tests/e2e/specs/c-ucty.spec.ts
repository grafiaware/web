import { randomBytes } from 'node:crypto';

import { expect, test, type Page } from '@playwright/test';

import { logout, openRegister } from '../lib/pages';
import {
  expectAdminWarning,
  expectNoAdminWarning,
  flashMessage,
  FLASH_TIMEOUT_MS,
  loadPages,
  loadSeed,
  loginSeed,
  openAdmin,
  optionValues,
  seedAccount,
  type AdminPages,
  type SeedFile,
} from '../lib/pages-vlna3';

/**
 * Vrstva C, třetí vlna: podmnožina A3–A9 (1A, 1B návštěvník vs. správce, 4A, část 6).
 * Běží jen při E2E_LAYER_C=k1|k2|k0. Fixture účty založí před během; spec na ni nesahá.
 * A16, A17, C2, C3, losování, Red CMS a smtp4dev UI tu nejsou.
 */

const layer = process.env.E2E_LAYER_C ?? '';

test.use({ screenshot: 'off', trace: 'off', video: 'off' });
test.setTimeout(120_000);

function freshPassword(): string {
  return randomBytes(9).toString('base64url');
}

async function asUser(page: Page, seed: SeedFile, login: string, path: string): Promise<void> {
  await loginSeed(page, login, seed.password);
  await openAdmin(page, path);
}

test.describe.serial('vrstva C, K1', () => {
  test.skip(layer !== 'k1', 'Nejdřív fixture --flags k1 a E2E_LAYER_C=k1.');

  test('K1 supervisor na ADMIN CREDENTIALS vidí správu a na ADMIN ROLE upozornění', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    await asUser(page, seed, 'e2e_supervisor', pages.credentials);

    await expect(page.locator('.nepotvrzene-registrace')).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
    await expect(page.getByRole('heading', { name: 'Nepotvrzené registrace' })).toBeVisible();
    await expect(page.getByText('Úklid spouští správce účtů.')).toHaveCount(0);
    await expect(page.locator('.novy-ucet')).toBeVisible();
    await expect(page.locator('.novy-ucet')).toContainText('Heslo mailem');

    const roles = await optionValues(page.locator('.novy-ucet select[name="role"]'));
    expect(roles).toContain('visitor');
    expect(roles).toContain('editor');
    expect(roles).toContain('supervisor');
    expect(roles).not.toContain('global_role_grantor');

    await openAdmin(page, pages.role);
    await expectAdminWarning(page);
  });

  test('K1 supervisor založí účet s heslem a ten se přihlásí', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    const stamp = Date.now().toString(36);
    const login = `e2e_novy_${stamp}`;
    const email = `e2e.novy.${stamp}@example.test`;
    const password = freshPassword();

    await asUser(page, seed, 'e2e_supervisor', pages.credentials);
    const form = page.locator('.novy-ucet');
    await form.locator('input[name="email"]').fill(email);
    await form.locator('input[name="loginName"]').fill(login);
    await form.locator('select[name="role"]').selectOption('visitor');
    await form.locator('input[type="password"]').fill(password);
    await form.getByRole('button', { name: 'Založit' }).click();
    await expect(flashMessage(page)).toContainText(`Účet ${login} (role visitor) je založený.`, {
      timeout: FLASH_TIMEOUT_MS,
    });

    await logout(page);
    await loginSeed(page, login, password);
    await expect(flashMessage(page)).toContainText('Jste přihlášeni.', { timeout: FLASH_TIMEOUT_MS });
  });

  test('K1 návštěvník na obou stránkách vidí upozornění', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    await asUser(page, seed, 'e2e_visitor', pages.credentials);
    await expectAdminWarning(page);
    await openAdmin(page, pages.role);
    await expectAdminWarning(page);
  });

  test('K1 events administrator vidí jen visitor a representative a tabulku rolí', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    await asUser(page, seed, 'e2e_events_administrator', pages.credentials);

    await expectNoAdminWarning(page);
    await expect(page.locator('.novy-ucet')).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
    await expect(page.locator('.nepotvrzene-registrace')).toBeVisible();
    await expect(page.getByText('Úklid spouští správce účtů.')).toBeVisible();
    await expect(page.locator('.nepotvrzene-registrace button')).toHaveCount(0);

    const roles = await optionValues(page.locator('.novy-ucet select[name="role"]'));
    expect([...roles].sort()).toEqual(['representative', 'visitor']);

    await openAdmin(page, pages.role);
    await expectNoAdminWarning(page);
    await expect(page.getByText('Role uživatelů')).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
  });

  test('K1 events administrator si vlastní roli neuloží', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    const login = seedAccount(seed, 'e2e_events_administrator').login;
    await asUser(page, seed, login, pages.credentials);

    const form = page.locator('form.ui.huge.form').filter({ hasText: login });
    await form.locator('select[name="selectRole"]').selectOption('visitor');
    await form.getByRole('button', { name: 'Uložit' }).click();
    await expect(flashMessage(page)).toContainText('Vlastní roli měnit nemůžete.', {
      timeout: FLASH_TIMEOUT_MS,
    });
  });
});

test.describe.serial('vrstva C, K2', () => {
  test.skip(layer !== 'k2', 'Nejdřív fixture --flags k2 a E2E_LAYER_C=k2.');

  test('K2 návštěvník vidí upozornění a auth grantor tabulku účtů', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    await asUser(page, seed, 'e2e_visitor', pages.credentials);
    await expectAdminWarning(page);

    await logout(page);
    await asUser(page, seed, 'e2e_auth_grantor', pages.credentials);
    await expectNoAdminWarning(page);
    await expect(page.locator('table.ucty')).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
    await expect(page.locator('.novy-ucet input[type="password"]')).toHaveCount(0);
    const roles = await optionValues(page.locator('.novy-ucet select[name="role"]'));
    expect(roles).toContain('visitor');
    expect(roles).not.toContain('global_role_grantor');
  });

  test('K2 auth grantor nemá u vlastního účtu výběr role', async ({ page }) => {
    const seed = loadSeed();
    const pages: AdminPages = loadPages();
    const login = 'e2e_auth_grantor';
    await asUser(page, seed, login, pages.credentials);

    const row = page.locator('table.ucty tbody tr').filter({
      has: page.locator('b', { hasText: new RegExp(`^${login}$`) }),
    });
    await expect(row).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
    await expect(row.locator('select[name="selectRole"]')).toHaveCount(0);
    await expect(row.getByRole('button', { name: 'Uložit' })).toHaveCount(0);
    await expect(row).toContainText('auth_role_grantor');
    await expect(row).toContainText('nastaveno');
    await expect(row).not.toContainText('$2');
  });

  test('K2 auth grantor nastaví účtu bez role roli visitor', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    await asUser(page, seed, 'e2e_auth_grantor', pages.credentials);

    const row = page.locator('table.ucty tbody tr').filter({
      has: page.locator('b', { hasText: /^e2e_bezrole$/ }),
    });
    await expect(row.locator('select[name="selectRole"]')).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
    await row.locator('select[name="selectRole"]').selectOption('visitor');
    await row.getByRole('button', { name: 'Uložit' }).click();
    await expect(flashMessage(page)).toContainText('Účet e2e_bezrole: změněno role.', {
      timeout: FLASH_TIMEOUT_MS,
    });
  });
});

test.describe.serial('vrstva C, K0', () => {
  test.skip(layer !== 'k0', 'Nejdřív fixture --flags k0 a E2E_LAYER_C=k0.');

  test('K0 events administrator vidí jen tabulku bez Nového účtu', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    await asUser(page, seed, 'e2e_events_administrator', pages.credentials);
    await expectNoAdminWarning(page);
    await expect(page.getByText('CREDENTIALS-tabulka')).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
    await expect(page.locator('.novy-ucet')).toHaveCount(0);
    await expect(page.locator('.nepotvrzene-registrace')).toHaveCount(0);

    await openAdmin(page, pages.role);
    await expectNoAdminWarning(page);
    await expect(page.getByText('Role uživatelů')).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
  });

  test('K0 supervisor na obou stránkách vidí upozornění', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    await asUser(page, seed, 'e2e_supervisor', pages.credentials);
    await expectAdminWarning(page);
    await openAdmin(page, pages.role);
    await expectAdminWarning(page);
  });

  test('K0 návštěvník na obou stránkách vidí upozornění', async ({ page }) => {
    const seed = loadSeed();
    const pages = loadPages();
    await asUser(page, seed, 'e2e_visitor', pages.credentials);
    await expectAdminWarning(page);
    await openAdmin(page, pages.role);
    await expectAdminWarning(page);
  });

  test('K0 POST založení, úpravy a úklidu je 404', async ({ page }) => {
    for (const path of [
      '/auth/v1/account',
      '/auth/v1/account/x/update',
      '/auth/v1/admin/unconfirmed/clean',
    ]) {
      const response = await page.request.post(path, {
        form: { email: 'e2e.k0@example.test' },
        maxRedirects: 0,
      });
      expect(response.status(), path).toBe(404);
    }
  });

  test('K0 registrace je bez pole Vaše jméno a bez věty o 14 dnech', async ({ page }) => {
    await openRegister(page);
    const register = page.locator('.modal.register');
    await expect(register).not.toContainText('Vaše jméno');
    await expect(register).not.toContainText('14 dnech');
    await expect(register).toContainText('Přihlašovací jméno');
  });
});
