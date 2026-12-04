/**
 * Hlavičky smtp4dev bez těla zprávy. Do hlášky se nedostane heslo, token ani HTML.
 */

/** Adresy z hlavičky From / To / Cc / Bcc (řetězec, pole i objekt smtp4dev). */
export function emailAddresses(value: unknown): string[] {
  return headerText(value).toLowerCase().match(/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/g) ?? [];
}

/** První adresa v From. Prázdný řetězec = odesílatel chybí. */
export function senderAddress(from: unknown): string {
  return emailAddresses(from)[0] ?? '';
}

/**
 * Odesílatel z konfigurace site (NajdiSi mail.from). Ne prázdný.
 * Registrace a dokončení: info@najdisi.cz. Odkaz a žádost zástupce: noreply@najdisi.cz.
 */
export function assertSender(from: unknown, expected: string): void {
  const address = senderAddress(from);
  if (address === '') {
    throw new Error('E-mail nemá odesílatele.');
  }
  if (address !== expected.toLowerCase()) {
    throw new Error(`Odesílatel ${address} neodpovídá konfiguraci (${expected}).`);
  }
}

/**
 * Žádost zástupce firmy a kopie: při vývoji jen @najdisi.test.
 * V To musí být vystavovatel-to@najdisi.test. Cc, pokud ho API vrátí, je vystavovatel-cc.
 */
export function assertOrganizerRecipients(to: unknown, cc: unknown): void {
  const toAddresses = emailAddresses(to);
  const ccAddresses = emailAddresses(cc);
  const found = [...toAddresses, ...ccAddresses];
  if (found.length === 0) {
    throw new Error('E-mail organizátorovi nemá příjemce.');
  }
  for (const address of found) {
    if (!address.endsWith('@najdisi.test')) {
      throw new Error(`Příjemce ${address} není vývojová adresa @najdisi.test.`);
    }
  }
  if (!toAddresses.includes('vystavovatel-to@najdisi.test')) {
    throw new Error('Chybí příjemce vystavovatel-to@najdisi.test.');
  }
  if (ccAddresses.length > 0 && !ccAddresses.includes('vystavovatel-cc@najdisi.test')) {
    throw new Error('Kopie organizátorovi není vystavovatel-cc@najdisi.test.');
  }
}

/** Skrytá kopie registrace, pokud ji API vrátí, smí jít jen na @najdisi.test. */
export function assertCopyOnTestDomain(bcc: unknown): void {
  for (const address of emailAddresses(bcc)) {
    if (!address.endsWith('@najdisi.test')) {
      throw new Error(`Kopie registrace jde na ${address}, ne na @najdisi.test.`);
    }
  }
}

/** Počet odkazů v href. Samotné adresy se nikam nevypisují. */
export function hrefCount(html: string, marker: string): number {
  const decoded = html.replace(/&amp;/g, '&');
  const re = new RegExp(`href=["'][^"']*${marker.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}[^"']*["']`, 'gi');
  return decoded.match(re)?.length ?? 0;
}

/** Stejná cesta z mailu (včetně tokenu) bez vypsání tokenu do hlášky. */
export function assertSameMailPath(left: string, right: string): void {
  if (left === '' || left !== right) {
    throw new Error('Opakovaná registrace poslala jiný potvrzovací odkaz.');
  }
}

export function assertHtmlHas(html: string, needle: string, what: string): void {
  if (!html.includes(needle)) {
    throw new Error(`V mailu chybí očekávaný text (${what}).`);
  }
}

function headerText(value: unknown): string {
  if (typeof value === 'string') {
    return value;
  }
  if (typeof value === 'number' || typeof value === 'boolean') {
    return String(value);
  }
  if (Array.isArray(value)) {
    return value.map((item) => headerText(item)).join(', ');
  }
  if (value && typeof value === 'object') {
    const record = value as { address?: unknown; email?: unknown; name?: unknown; value?: unknown };
    const address = record.address ?? record.email ?? record.value;
    if (typeof address === 'string') {
      const name = typeof record.name === 'string' ? record.name : '';
      return `${name} <${address}>`;
    }
    return JSON.stringify(value);
  }
  return '';
}
