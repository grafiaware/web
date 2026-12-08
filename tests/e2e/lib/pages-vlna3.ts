import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

import { expect, type Locator, type Page } from '@playwright/test';

import { expectLoggedInSlow } from './pages-vlna2';
import { openLogin, submitLogin } from './pages';

/**
 * Kroky třetí vlny. Čekání na flash je 30 s jako v první vlně:
 * hláška je v #loaded a na Dockeru se doplní až po „Načítání...“.
 */
const FLASH_TIMEOUT_MS = 30_000;

const WARNING = 'Stránka je určena pouze pro editaci v administraci.';

export type SeedAccount = { login: string; email: string; role: string };
export type SeedFile = { password: string; accounts: SeedAccount[] };
export type AdminPages = { credentials: string; role: string };

function readFixtureJson<T>(name: string): T {
  const path = fileURLToPath(new URL(`../fixture/${name}`, import.meta.url));
  let raw: string;
  try {
    raw = readFileSync(path, 'utf8');
  } catch {
    throw new Error(`Chybí tests/e2e/fixture/${name}. Nejdřív bash tests/e2e/fixture/prepare.sh.`);
  }
  try {
    return JSON.parse(raw) as T;
  } catch {
    throw new Error(`tests/e2e/fixture/${name} nejde přečíst. Nejdřív bash tests/e2e/fixture/prepare.sh.`);
  }
}

/** Heslo se nevrací do textu chyby. Soubor je gitignore. */
export function loadSeed(): SeedFile {
  const data = readFixtureJson<SeedFile>('.seed.json');
  if (typeof data.password !== 'string' || data.password === '' || !Array.isArray(data.accounts)) {
    throw new Error('Seed účtů v tests/e2e/fixture/.seed.json není úplný. Nejdřív bash tests/e2e/fixture/prepare.sh.');
  }
  return data;
}

export function loadPages(): AdminPages {
  const data = readFixtureJson<Partial<AdminPages>>('.pages.json');
  if (!data.credentials || !data.role) {
    throw new Error('Chybí adresy stránek správy účtů. Nejdřív bash tests/e2e/fixture/run-wave3.sh.');
  }
  return { credentials: data.credentials, role: data.role };
}

export function seedAccount(seed: SeedFile, login: string): SeedAccount {
  const found = seed.accounts.find((account) => account.login === login);
  if (!found) {
    throw new Error(`Seed nemá účet ${login}.`);
  }
  return found;
}

function flash(page: Page): Locator {
  return page.locator('[data-info="flash"]');
}

export async function loginSeed(page: Page, login: string, password: string): Promise<void> {
  await openLogin(page);
  await submitLogin(page, login, password);
  await expectLoggedInSlow(page);
}

export async function openAdmin(page: Page, path: string): Promise<void> {
  await page.goto(path, { waitUntil: 'domcontentloaded' });
}

export async function expectAdminWarning(page: Page): Promise<void> {
  await expect(page.getByText(WARNING)).toBeVisible({ timeout: FLASH_TIMEOUT_MS });
  await expect(page.locator('.novy-ucet')).toHaveCount(0);
}

export async function expectNoAdminWarning(page: Page): Promise<void> {
  await expect(page.getByText(WARNING)).toHaveCount(0);
}

export async function optionValues(select: Locator): Promise<string[]> {
  return select.locator('option').evaluateAll((options) =>
    options
      .map((option) => (option as HTMLOptionElement).value)
      .filter((value) => value !== ''),
  );
}

export function flashMessage(page: Page): Locator {
  return flash(page);
}

export { FLASH_TIMEOUT_MS };
