# Test: stánek vystavovatele (B3)

- **Balík:** B3 (#259) – zadání [`docs/vp/zadani/B3.md`](../zadani/B3.md); navazuje B1 (skener, vstupenka) a C1 (souhlasy)
- **Prostředí:** Docker (`https://ps.dev.local/` / `https://vs.dev.local/`), dva telefony s CA z mkcert (návštěvník, zástupce),
  e-maily v smtp4dev
- **Přepínače (lokálně):** `vp.vstupenka`, `vp.losovani`, `vp.stanek`, `vp.souhlasy`, `vp.zajem-email`, `vp.profil-dokumenty`
- **Příprava:** migrace v `/build` (events `20261211000002_b3_stand_contact`); firma A se 2 zveřejněnými pozicemi, zástupce A
  (vybraná firma A), firma B se zástupcem B; návštěvník N1 se souhlasem C1 a vyplněným profilem se životopisem,
  návštěvník N2 bez souhlasu; ostré losování otevřené, N1 zapojený. Losy do hry stánků (D2, `vp.hra-stanku`): `ConfigurationEvents::lottery()['game']`
  (pro test `standsPerTicket` 2, `maxTickets` 2). Ostré skeny: `scan.liveFrom` v minulosti.

Výsledek u každého bodu: **OK** / **CHYBA** / **NEPROVEDENO** / **NEJASNÉ**.

## 1. Karta kontaktu (zástupce A)

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 1.1 | Profil firmy → „Skener vstupenek na stánku“, naskenovat vstupenku N1 | Skener přejde na **kartu kontaktu**: jméno N1, kontakt č. 1, telefon, e-mail, vzdělání, dovednosti, životopis | | |
| 1.2 | Posuvník nadějnosti tažením prstem, zaškrtnout pozici 1, poznámka, Uložit | „Kontakt uložen.“; hodnota (např. 0,75), pozice a poznámka zůstanou po obnovení | | |
| 1.3 | „Poslat kontakt, profil a životopis na můj e-mail“ | E-mail zástupci A s údaji, hodnocením, pozicí, poznámkou a přílohami | | |
| 1.4 | Znovu naskenovat N1 | Stejná karta (č. 1), „skenů: 2“ | | |
| 1.5 | Naskenovat N2 (bez souhlasu) | Karta „Návštěvník č. 2“ bez údajů, bez tlačítka e-mailu; poznámka a hodnocení jdou uložit | | |
| 1.6 | Naskenovat papírový útržek | Karta „Lístek č. …“ bez údajů | | |
| 1.7 | Režim letadlo, naskenovat, zapnout síť | Sken z fronty odejde, v historii skeneru odkaz „Karta kontaktu“ | | |

## 2. Kontakty ze stánku

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 2.1 | Profil firmy → „Kontakty ze stánku“ | Kontakty 1–3 (N1 jménem, ostatní číslem), nadějnost, pozice, poznámka | | |
| 2.2 | Druhý zástupce firmy A | Vidí tytéž kontakty | | |
| 2.3 | Zástupce B otevře adresu karty A (`events/v1/stand/contact/<id>`) | „Přístup odepřen“ | | |
| 2.4 | Řadit podle hodnocení | Nejvyšší nadějnost nahoře | | |
| 2.5 | Pozice firmy | U pozice 1 „Mluvili jsme o ní: 1“ | | |
| 2.6 | „Poslat seznam kontaktů (CSV) na můj e-mail“ | E-mail s CSV; v Excelu / LibreOffice čeština v pořádku; jméno, e-mail, telefon jen u N1 | | |

## 3. Návštěvník – navštívené stánky

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 3.1 | N1: zástupce B naskenuje N1; N1 → profil → „Navštívené stánky a jejich pozice“ | Firmy A a B s časem a zveřejněnými pozicemi; u pozice 1 firmy A „mluvili jsme o ní“; poznámku a hodnocení nevidí | | |
| 3.2 | U pozice 2 firmy A „Mám zájem“ → potvrdit | „Zájem o pozici … odeslán.“; e-maily jako P1; u pozice „zájem odeslán“ | | |
| 3.3 | Zástupce A – Kontakty ze stánku → pozice 2 | „Zájem odeslán: 1“ | | |
| 3.4 | N2 navštívené stánky | Firma A; místo „Mám zájem“ výzva k souhlasu | | |

## 4. Losy do hry stánků (D2, `vp.hra-stanku`)

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 4.0 | `vp.hra-stanku` vypnutý: sken N1 u A a B | Sken zaznamenán, Navštívené stánky bez řádku „Hra stánků“; losy do hry nevznikají | | |
| 4.1 | `vp.hra-stanku` zapnutý: N1 po skenu u A a B (2 stánky) | Zpráva skenu „Získal 1 los do hry stánků.“; Navštívené stánky: „Hra stánků … Losy do hry: 1“ | | |
| 4.2 | Další 2 stánky (firmy C, D) | 2 losy do hry; po dalších stáncích už ne (nejvýše 2) | | |
| 4.3 | Zkušební skeny (`liveFrom` v budoucnu) | Losy do hry jen ve zkušebním losování, ne v ostrém | | |
| 4.4 | Kolo „Hra stánků“ (administrace losování, druh losování) s cenou kola; moderátor losuje | Účastní se jen N1 (losy do hry, vstupenka u vchodu dnes); váha = losy do hry; papírové lístky ne. V kole losování návštěvníků má N1 váhu 1 | | |

## 5. Souhlas (C1) a vypnutý přepínač

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 5.1 | N1 odvolá souhlas; zástupce A otevře kartu N1 | Bez údajů („Návštěvník č. 1“), bez tlačítka e-mailu | | |
| 5.2 | N1 udělí souhlas znovu | Údaje na kartě zpět | | |
| 5.3 | `vp.stanek` vypnout, zástupce skenuje | Jen „Návštěvník zaznamenán.“ (B1); `events/v1/stand/contacts` = 404 | | |
