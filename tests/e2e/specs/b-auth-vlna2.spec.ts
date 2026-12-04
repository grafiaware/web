import { randomBytes } from 'node:crypto';

import { expect, test, type Page } from '@playwright/test';

import { assertNoMail, countMails, waitForMail, waitForMailCount } from '../lib/inbox';
import {
  assertCopyOnTestDomain,
  assertHtmlHas,
  assertOrganizerRecipients,
  assertSameMailPath,
  assertSender,
  hrefCount,
} from '../lib/mail-address';
import { appPathFromMail, clearMailbox, loginNameFromDoneMail, openAppPath } from '../lib/mail';
import {
  expectLoggedOut,
  logout,
  openLogin,
  openRegister,
  sendLoginLink,
  submitLogin,
  submitRegistration,
} from '../lib/pages';
import {
  changePasswordWithoutOld,
  expectAccountName,
  expectLoggedInSlow,
  expectLoginLinkAnswer,
  expectNoRepresentativeActions,
  submitExhibitorRegistration,
} from '../lib/pages-vlna2';

/**
 * Vrstva B, druhá vlna: A4, A10–A15 a odesílatel D2.
 * Běží jen při E2E_AUTH_FLAGS=on (fixture --flags on). Spec na přepínače nesahá.
 * A16, A17, C2 a C3 potřebují dump a v téhle vlně nejsou.
 */

const flagsOn = process.env.E2E_AUTH_FLAGS === 'on';

const SENDER_INFO = 'info@najdisi.cz';
const SENDER_NOREPLY = 'noreply@najdisi.cz';

test.use({ screenshot: 'off', trace: 'off', video: 'off' });
test.setTimeout(180_000);

function password(): string {
  return randomBytes(9).toString('base64url');
}

function email(label: string): string {
  return `e2e.${label}.${Date.now()}.${randomBytes(3).toString('hex')}@example.test`;
}

async function finishRegistration(page: Page, confirmPath: string): Promise<void> {
  await openAppPath(page, confirmPath);
  await page.getByRole('button', { name: 'Dokončit registraci' }).click();
  await expectLoggedInSlow(page);
}

test.describe.serial('vrstva B, druhá vlna, přepínače zapnuté', () => {
  test.skip(!flagsOn, 'Nejdřív fixture --flags on a E2E_AUTH_FLAGS=on.');

  test('A4 odkaz po dokončení registrace hlásí, že už je dokončená', async ({ page, request }) => {
    const account = email('a4');
    await clearMailbox(request);
    await openRegister(page);
    await submitRegistration(page, account, password());
    const registration = await waitForMail(request, account, ' - Registrace.');
    assertSender(registration.from, SENDER_INFO);
    const confirmPath = appPathFromMail(registration.html, '/auth/v1/confirm/');

    await openAppPath(page, confirmPath);
    await expect(page.getByRole('button', { name: 'Dokončit registraci' })).toBeVisible();
    await page.getByRole('button', { name: 'Dokončit registraci' }).click();
    await expectLoggedInSlow(page);

    await openAppPath(page, confirmPath);
    await expect(page.getByRole('heading', { name: 'Registrace je dokončená' })).toBeVisible();
    await expect(page.getByText('Tuto registraci jste už dokončili.')).toBeVisible();
  });

  test('A10 po přihlášení odkazem jde nastavit heslo bez starého', async ({ page, request }) => {
    test.setTimeout(240_000);
    const account = email('a10');
    const newPassword = password();
    await clearMailbox(request);
    await openRegister(page);
    await submitRegistration(page, account);
    const registration = await waitForMail(request, account, ' - Registrace.');
    await finishRegistration(page, appPathFromMail(registration.html, '/auth/v1/confirm/'));
    await logout(page);

    await clearMailbox(request);
    await openLogin(page);
    await sendLoginLink(page, account);
    const link = await waitForMail(request, account, 'Přihlašovací odkaz.');
    assertSender(link.from, SENDER_NOREPLY);
    await openAppPath(page, appPathFromMail(link.html, '/auth/v1/loginlink/'));
    await expectLoggedOut(page);
    await page.getByRole('button', { name: 'Přihlásit se' }).click();
    await expectLoggedInSlow(page);

    await changePasswordWithoutOld(page, newPassword);
    await logout(page);
    await openLogin(page);
    await submitLogin(page, account, newPassword);
    await expectLoggedInSlow(page);
    await expect(page.locator('[data-info="flash"]')).toContainText('Jste přihlášeni.', { timeout: 30_000 });
  });

  test('A11 hotový e-mail znovu nedostane druhý účet, ale přihlašovací odkaz', async ({ page, request }) => {
    const account = email('a11');
    await clearMailbox(request);
    await openRegister(page);
    await submitRegistration(page, account, password());
    const registration = await waitForMail(request, account, ' - Registrace.');
    await finishRegistration(page, appPathFromMail(registration.html, '/auth/v1/confirm/'));
    const done = await waitForMail(request, account, 'Registrace dokončena.');
    const loginName = loginNameFromDoneMail(done.html);
    await logout(page);

    await clearMailbox(request);
    await openRegister(page);
    await submitRegistration(page, account, password());
    const link = await waitForMail(request, account, 'Přihlašovací odkaz.');
    assertSender(link.from, SENDER_NOREPLY);
    if (hrefCount(link.html, '/auth/v1/loginlink/') !== 1) {
      throw new Error('Přihlašovací e-mail nemá právě jeden odkaz.');
    }
    if (link.html.includes('/auth/v1/confirm/')) {
      throw new Error('Místo přihlašovacího odkazu přišlo nové potvrzení registrace.');
    }
    expect(await countMails(request, account, ' - Registrace.')).toBe(0);

    await openAppPath(page, appPathFromMail(link.html, '/auth/v1/loginlink/'));
    await page.getByRole('button', { name: 'Přihlásit se' }).click();
    await expectLoggedInSlow(page);
    await expectAccountName(page, loginName);
  });

  test('A12 nepotvrzený e-mail dostane potvrzení znovu, se stejným odkazem', async ({ page, request }) => {
    const account = email('a12');
    await clearMailbox(request);
    await openRegister(page);
    await submitRegistration(page, account, password());
    await openRegister(page);
    await submitRegistration(page, account, password());
    const mails = await waitForMailCount(request, account, ' - Registrace.', 2);
    for (const mail of mails) {
      assertSender(mail.from, SENDER_INFO);
    }
    assertSameMailPath(
      appPathFromMail(mails[0].html, '/auth/v1/confirm/'),
      appPathFromMail(mails[1].html, '/auth/v1/confirm/'),
    );
  });

  test('A13 přihlašovací odkaz na neznámý e-mail má stejnou hlášku a nic neodešle', async ({ page, request }) => {
    const unknown = email('a13');
    await clearMailbox(request);
    await openLogin(page);
    await sendLoginLink(page, unknown);
    await expectLoginLinkAnswer(page, unknown);
    await assertNoMail(request, unknown, 'Přihlašovací odkaz.');
    expect(await countMails(request, unknown, '')).toBe(0);
  });

  test('A14 čtvrtý přihlašovací odkaz do 15 minut už mail nepošle', async ({ page, request }) => {
    test.setTimeout(240_000);
    const account = email('a14');
    await clearMailbox(request);
    await openRegister(page);
    await submitRegistration(page, account, password());
    const registration = await waitForMail(request, account, ' - Registrace.');
    await finishRegistration(page, appPathFromMail(registration.html, '/auth/v1/confirm/'));
    await logout(page);

    await clearMailbox(request);
    for (let i = 0; i < 4; i++) {
      await openLogin(page);
      await sendLoginLink(page, account);
      await expectLoginLinkAnswer(page, account);
    }
    await waitForMailCount(request, account, 'Přihlašovací odkaz.', 3);
    await new Promise((resolve) => setTimeout(resolve, 3_000));
    const sent = await countMails(request, account, 'Přihlašovací odkaz.');
    if (sent !== 3) {
      throw new Error(`Přihlašovacích e-mailů je ${sent}, limit je 3 za 15 minut.`);
    }
  });

  test('A15 zástupce firmy dostane výzvu počkat a organizátor jen vývojovou adresu', async ({ page, request }) => {
    test.setTimeout(240_000);
    const account = email('a15');
    const company = `E2E Firma ${Date.now()}`;
    await clearMailbox(request);
    await submitExhibitorRegistration(page, account, password(), company);
    const registration = await waitForMail(request, account, ' - Registrace.');
    assertSender(registration.from, SENDER_INFO);
    assertCopyOnTestDomain(registration.bcc);

    await finishRegistration(page, appPathFromMail(registration.html, '/auth/v1/confirm/'));
    await expectNoRepresentativeActions(page);

    const applicant = await waitForMail(request, account, 'Vaše registrace');
    assertSender(applicant.from, SENDER_INFO);
    assertHtmlHas(applicant.html, 'organizátor Vaši žádost ověří', 'výzva ať žadatel počká');
    assertHtmlHas(applicant.html, 'pak budete moci upravovat údaje firmy', 'role zástupce až po schválení');

    const organizer = await waitForMail(request, 'vystavovatel-to@najdisi.test', 'Registrace zástupce vystavovatele.');
    assertSender(organizer.from, SENDER_NOREPLY);
    assertOrganizerRecipients(organizer.to, organizer.cc);
    assertHtmlHas(organizer.html, company, 'název firmy');
    assertHtmlHas(organizer.html, 'Uživatel požaduje zaregistrování jako vystavovatel.', 'žádost organizátorovi');
  });

  test('D2 odesílatel registrace, dokončení a odkazu je z konfigurace', async ({ page, request }) => {
    const account = email('d2');
    await clearMailbox(request);
    await openRegister(page);
    await submitRegistration(page, account, password());
    const registration = await waitForMail(request, account, ' - Registrace.');
    assertSender(registration.from, SENDER_INFO);
    assertCopyOnTestDomain(registration.bcc);

    await finishRegistration(page, appPathFromMail(registration.html, '/auth/v1/confirm/'));
    const done = await waitForMail(request, account, 'Registrace dokončena.');
    assertSender(done.from, SENDER_INFO);
    await logout(page);

    await openLogin(page);
    await sendLoginLink(page, account);
    const link = await waitForMail(request, account, 'Přihlašovací odkaz.');
    assertSender(link.from, SENDER_NOREPLY);
  });
});
