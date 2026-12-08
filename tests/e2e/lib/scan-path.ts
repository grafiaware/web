const CODE = '[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{12}';
// L + 12 znaků dřív než 12 znaků: L je v abecedě, jinak by se kód lístku usekl.
const TOKEN = `(?:L${CODE}|${CODE})`;

/**
 * Cesta skenu pro page.goto. Z absolutní URL (mail, CSV, WEB_PUBLIC_HOST)
 * zahodí host. Z textu stránky vezme „Kód: …“ nebo samotný kód.
 * Do hlášky se text stránky nepropisuje.
 */
export function scanPath(text: string): string {
  const compact = text.replace(/\s+/g, '');
  const fromUrl = compact.match(new RegExp(`/events/v1/scan/(${TOKEN})`, 'i'));
  if (fromUrl?.[1]) {
    return `/events/v1/scan/${fromUrl[1].toUpperCase()}`;
  }
  const labeled = compact.match(new RegExp(`Kód:(${TOKEN})`, 'i'));
  if (labeled?.[1]) {
    return `/events/v1/scan/${labeled[1].toUpperCase()}`;
  }
  if (new RegExp(`^(${TOKEN})$`, 'i').test(compact)) {
    return `/events/v1/scan/${compact.toUpperCase()}`;
  }
  throw new Error('V textu stránky chybí kód nebo adresa skenu.');
}
