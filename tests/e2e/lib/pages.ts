import { expect, type Locator, type Page } from '@playwright/test';

/**
 * Po odeslání formuláře zůstane v DOM #loader („Načítání...“).
 * [data-info="flash"] je v #loaded a doplní se až po načtení; GET / trvá skoro 4 s,
 * výchozí expect timeout 5 s nestačí.
 */
const FLASH_AFTER_ACTION_TIMEOUT_MS = 30_000;

function flashMessage(page: Page): Locator {
  return page.locator('[data-info="flash"]');
}

export async function openRegister(page: Page): Promise<void> {
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.locator('button.btn-register').click();
  await expect(page.locator('.modal.register')).toBeVisible();
}

export async function openLogin(page: Page): Promise<void> {
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.locator('button.btn-login').click();
  await expect(page.locator('.modal.login')).toBeVisible();
}

export async function submitRegistration(page: Page, email: string, password?: string): Promise<void> {
  const modal = page.locator('.modal.register');
  await modal.locator('input[name="email"]').fill(email);
  if (password !== undefined && password !== '') {
    await modal.locator('input[type="password"]').fill(password);
  }
  await modal.locator('input[name="fieldNameExhibitor"]').setChecked(false);
  await modal.getByRole('button', { name: 'Registrovat' }).click();
  await expect(flashMessage(page)).toContainText('Děkujeme. Na adresu', {
    timeout: FLASH_AFTER_ACTION_TIMEOUT_MS,
  });
  await expect(flashMessage(page)).toContainText('jsme poslali e-mail', {
    timeout: FLASH_AFTER_ACTION_TIMEOUT_MS,
  });
}

export async function submitLogin(page: Page, user: string, password: string): Promise<void> {
  const form = page.locator('.modal.login form[action="auth/v1/login"]');
  await form.locator('input[type="text"]').fill(user);
  await form.locator('input[type="password"]').fill(password);
  await form.getByRole('button', { name: 'Přihlásit' }).click();
}

export async function sendLoginLink(page: Page, email: string): Promise<void> {
  const form = page.locator('.modal.login form[action="auth/v1/loginlink"]');
  await form.locator('input[type="email"]').fill(email);
  await form.getByRole('button', { name: 'Poslat přihlašovací odkaz' }).click();
  await expect(flashMessage(page)).toContainText('poslali jsme na ni přihlašovací odkaz', {
    timeout: FLASH_AFTER_ACTION_TIMEOUT_MS,
  });
}

export async function logout(page: Page): Promise<void> {
  // Tlačítko Odhlásit je v .menu Semantic UI dropdownu (.ui.dropdown .menu má display: none,
  // tlačítko má nulovou velikost). Uživatel ho zviditelní kliknutím na ikonu odhlášení.
  const logoutButton = page.locator('.logout button[name="logout"]');
  await page.locator('.logout .ui.dropdown.button').click();
  await expect(logoutButton).toBeVisible();
  await logoutButton.click();
  await expect(page.locator('.logout')).toHaveCount(0);
  await expect(flashMessage(page)).toContainText('Jste odhlášeni', {
    timeout: FLASH_AFTER_ACTION_TIMEOUT_MS,
  });
}

export async function expectLoggedIn(page: Page): Promise<void> {
  await expect(page.locator('.logout')).toHaveCount(1);
}

export async function expectLoggedOut(page: Page): Promise<void> {
  await expect(page.locator('.logout')).toHaveCount(0);
}
