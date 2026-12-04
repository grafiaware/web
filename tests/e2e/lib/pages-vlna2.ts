import { expect, type Page } from '@playwright/test';

import { openRegister } from './pages';

/**
 * Kroky druhé vlny. Čekání na flash je 30 s jako v první vlně:
 * hláška je v #loaded a na Dockeru se doplní až po „Načítání...“.
 */
const FLASH_TIMEOUT_MS = 30_000;

function flash(page: Page) {
  return page.locator('[data-info="flash"]');
}

/** Ikona odhlášení je v #loaded. Na Dockeru se doplní až po „Načítání...“. */
export async function expectLoggedInSlow(page: Page): Promise<void> {
  await expect(page.locator('.logout')).toHaveCount(1, { timeout: FLASH_TIMEOUT_MS });
}

/** A10: po přihlášení odkazem nové heslo, staré pole se nevyplní. */
export async function changePasswordWithoutOld(page: Page, newPassword: string): Promise<void> {
  const changePassword = page.locator('.btn-zmena-hesla');
  await page.locator('.logout .ui.dropdown.button').click();
  await expect(changePassword).toBeVisible();
  await changePassword.click();
  const modal = page.locator('.modal.zmena-hesla');
  await expect(modal).toBeVisible();
  await modal.locator('input[placeholder="Nové heslo"]').fill(newPassword);
  await modal.getByRole('button', { name: 'Odeslat' }).click();
  await expect(flash(page)).toContainText('Vaše heslo bylo změněno.', { timeout: FLASH_TIMEOUT_MS });
}

/** Jméno v nabídce účtu je přihlašovací jméno (osobní jméno je vypnuté). */
export async function expectAccountName(page: Page, loginName: string): Promise<void> {
  await page.locator('.logout .ui.dropdown.button').click();
  await expect(page.locator('.logout .menu')).toContainText(loginName);
}

/**
 * A15: registrace se zaškrtnutým zástupcem firmy.
 * Po vyplnění názvu firmy tlačítko čeká na „Rozumím“.
 */
export async function submitExhibitorRegistration(
  page: Page,
  email: string,
  password: string,
  company: string,
): Promise<void> {
  await openRegister(page);
  const modal = page.locator('.modal.register');
  await modal.locator('input[name="email"]').fill(email);
  await modal.locator('input[type="password"]').fill(password);
  await modal.getByText('Žádám o registraci jako zástupce firmy', { exact: true }).click();
  const companyInput = modal.locator('.input-company.show input[name="info"]');
  await expect(companyInput).toBeVisible();
  await companyInput.pressSequentially(company);
  const submit = modal.getByRole('button', { name: 'Registrovat' });
  if (await submit.evaluate((el) => el.classList.contains('disabled'))) {
    await modal.locator('.register-info-representative').getByText('Rozumím', { exact: true }).click();
  }
  await submit.click();
  await expect(flash(page)).toContainText('Děkujeme. Na adresu', { timeout: FLASH_TIMEOUT_MS });
  await expect(flash(page)).toContainText('jsme poslali e-mail', { timeout: FLASH_TIMEOUT_MS });
}

/** Stejná věta jako u existujícího účtu, včetně adresy, na kterou se ptáme. */
export async function expectLoginLinkAnswer(page: Page, email: string): Promise<void> {
  await expect(flash(page)).toContainText(
    `Pokud u nás účet s adresou ${email} je, poslali jsme na ni přihlašovací odkaz. Platí 30 minut.`,
    { timeout: FLASH_TIMEOUT_MS },
  );
}

/** Role representative v UI má „Akce reprezentanta“. Návštěvník je nemá. */
export async function expectNoRepresentativeActions(page: Page): Promise<void> {
  await expect(page.getByText('Akce reprezentanta')).toHaveCount(0);
}
