import assert from 'node:assert/strict';
import test from 'node:test';

import {
  assertCopyOnTestDomain,
  assertHtmlHas,
  assertOrganizerRecipients,
  assertSameMailPath,
  assertSender,
  emailAddresses,
  hrefCount,
  senderAddress,
} from './mail-address.ts';

test('odesílatel z From ve tvaru jméno a adresa', () => {
  assert.equal(senderAddress('"web praci.najdisi.cz" <info@najdisi.cz>'), 'info@najdisi.cz');
  assert.equal(senderAddress('noreply@najdisi.cz'), 'noreply@najdisi.cz');
  assert.equal(senderAddress(''), '');
  assert.equal(senderAddress({ address: 'info@najdisi.cz', name: 'web' }), 'info@najdisi.cz');
});

test('prázdný nebo cizí odesílatel spadne bez těla mailu', () => {
  assert.throws(() => assertSender('', 'info@najdisi.cz'), /nemá odesílatele/);
  assert.throws(() => assertSender('nekdo@grafia.cz', 'info@najdisi.cz'), /neodpovídá konfiguraci/);
  assert.doesNotThrow(() => assertSender('Info@Najdisi.cz', 'info@najdisi.cz'));
});

test('organizátor jen na vývojové adresy', () => {
  assert.doesNotThrow(() => assertOrganizerRecipients(
    'vývoj <vystavovatel-to@najdisi.test>',
    'vystavovatel-cc@najdisi.test',
  ));
  assert.doesNotThrow(() => assertOrganizerRecipients('vystavovatel-to@najdisi.test', ''));
  assert.throws(
    () => assertOrganizerRecipients('slukova@grafia.cz', 'vystavovatel-cc@najdisi.test'),
    /není vývojová adresa/,
  );
  assert.throws(() => assertOrganizerRecipients('', ''), /nemá příjemce/);
  assert.throws(
    () => assertOrganizerRecipients('vystavovatel-to@najdisi.test', 'slehoferova@grafia.cz'),
    /není vývojová adresa/,
  );
  assert.throws(
    () => assertOrganizerRecipients('vystavovatel-to@najdisi.test', 'jiny@najdisi.test'),
    /Kopie organizátorovi/,
  );
});

test('kopie registrace mimo @najdisi.test spadne', () => {
  assert.doesNotThrow(() => assertCopyOnTestDomain(''));
  assert.doesNotThrow(() => assertCopyOnTestDomain('webmaster@najdisi.test'));
  assert.throws(() => assertCopyOnTestDomain('webmaster@grafia.cz'), /Kopie registrace/);
});

test('počet odkazů a shoda cesty neprozradí token', () => {
  const html = '<a href="https://ps.dev.local/auth/v1/loginlink/t1">x</a>'
    + '<a href="https://ps.dev.local/auth/v1/confirm/abc&amp;x=1">y</a>';
  assert.equal(hrefCount(html, '/auth/v1/loginlink/'), 1);
  assert.equal(hrefCount(html, '/auth/v1/confirm/'), 1);
  assert.equal(hrefCount('<p>nic</p>', '/auth/v1/confirm/'), 0);
  assert.doesNotThrow(() => assertSameMailPath('/auth/v1/confirm/abc', '/auth/v1/confirm/abc'));
  assert.throws(() => assertSameMailPath('/auth/v1/confirm/abc', '/auth/v1/confirm/jiny'), /jiný potvrzovací odkaz/);
  assert.throws(() => assertHtmlHas('<p>ahoj</p>', 'firma', 'název firmy'), /název firmy/);
  assert.deepEqual(emailAddresses(['A@Najdisi.TEST', 'ne']), ['a@najdisi.test']);
});
