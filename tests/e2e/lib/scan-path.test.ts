import assert from 'node:assert/strict';
import test from 'node:test';

import { scanPath } from './scan-path.ts';

test('absolutní URL skenu zahodí host', () => {
  assert.equal(
    scanPath('https://ps.dev.local/events/v1/scan/ABCDEFGHJK23'),
    '/events/v1/scan/ABCDEFGHJK23',
  );
  assert.equal(
    scanPath('https://ps.dev.local/events/v1/scan/L23456789ABCD?q=1'),
    '/events/v1/scan/L23456789ABCD',
  );
});

test('kód z textu stránky Můj kód, mezery po čtyřech', () => {
  assert.equal(scanPath('Kód: ABCD EFGH JK23'), '/events/v1/scan/ABCDEFGHJK23');
});

test('kód lístku z přehledu', () => {
  assert.equal(scanPath('Kód: L23456789ABCD'), '/events/v1/scan/L23456789ABCD');
});

test('samotný kód', () => {
  assert.equal(scanPath('abcdefghjk23'), '/events/v1/scan/ABCDEFGHJK23');
});

test('chybějící kód spadne bez textu stránky', () => {
  assert.throws(() => scanPath('žádný kód'), /chybí kód nebo adresa skenu/);
  try {
    scanPath('tady je heslo a token');
  } catch (error) {
    assert.match(String(error), /chybí kód nebo adresa skenu/);
    assert.doesNotMatch(String(error), /heslo/);
  }
});
