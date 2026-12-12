# Test: souhlasy návštěvníka (C1)

- **Balík:** C1 (#263) – zadání [`docs/vp/zadani/C1.md`](../zadani/C1.md)
- **Prostředí:** Docker (`https://ps.dev.local/` / `https://vs.dev.local/`), e-maily v smtp4dev `http://localhost:5000`
- **Přepínače (lokálně, necommitovat):** `vp.souhlasy`, `vp.registrace-emailem`, `vp.prihlaseni-odkazem`, `vp.profil-dokumenty`,
  `vp.zajem-email`; pro body 5.x `vp.vstupenka`. Texty v `app/Site/NajdiSi/ConfigurationConsent.php` (provizorní).
- **Příprava:** migrace v `/build` (auth `20261211000001_c1_consent`, events `20261211000001_c1_visitor_consent_event`);
  sdílené tajemství `authSync` v `ConfigurationRoot.local.php` jako u Z1b (volání auth → events). Firma s pozicí a zástupcem (jako P1).

Výsledek u každého bodu: **OK** / **CHYBA** / **NEPROVEDENO** / **NEJASNÉ**.

## 1. Krok 1 – souhlas po registraci

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 1.1 | Registrace e-mailem `c1_navstevnik`, dokončit odkazem z e-mailu | Po dokončení se otevře **Souhlas se zpracováním osobních údajů**; zaškrtávátko nezaškrtnuté, tlačítko „Souhlasím“ šedé | | |
| 1.2 | Zaškrtnout a odškrtnout | Tlačítko se zapne a zase vypne | | |
| 1.3 | Odejít bez souhlasu (Na úvodní stránku), profil návštěvníka | Blok „Souhlas…“ s „Udělit souhlas“; uložení osobních údajů → „Údaje do profilu lze ukládat až po udělení souhlasu… Nic nebylo uloženo.“ | | |
| 1.4 | Nahrát životopis bez souhlasu | Stejná hláška, soubor neuložen | | |
| 1.5 | Zájem o pozici bez souhlasu | „Údaje zaměstnavateli lze odeslat až po udělení souhlasu…“ | | |
| 1.6 | Odhlásit, přihlásit znovu | Po přihlášení opět stránka souhlasu | | |
| 1.7 | Udělit souhlas | „Děkujeme, souhlas je udělen.“; profil a dokumenty jdou uložit | | |
| 1.8 | Přihlásit se jako zástupce firmy | Žádná stránka souhlasu (zástupci bez souhlasu) | | |

## 2. Krok 2 – odeslání údajů zaměstnavateli

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 2.1 | U pozice „Mám zájem o tuto pozici“ | Nad formulářem text z konfigurace (komu a co se odešle) | | |
| 2.2 | Odeslat zájem | Jako P1 (e-maily); v DB events `visitor_consent_event` řádek `send_to_employer`, `sent`, `job_id_fk`, `company_id_fk` | | |
| 2.3 | Moje vstupenka | Pod QR informace, že sken na stánku předá údaje firmě, odkaz „Souhlas“ | | |

## 3. Odvolání a lhůta

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 3.1 | Profil → „Odvolat souhlas“ | Stránka s textem (lhůta 7 dní, nevratné smazání), zaškrtávátko, tlačítko šedé do zaškrtnutí | | |
| 3.2 | Odvolat | Hláška s termínem; stránka souhlasu s **odpočtem** („Vaše údaje budou smazány za 6 d 23 h …“); e-mail „odvolání souhlasu“ s termínem a tlačítkem | | |
| 3.3 | Profil během lhůty: uložit údaje | Nejde (bez souhlasu); blok v profilu ukazuje termín a „Udělit souhlas znovu“ | | |
| 3.4 | Zástupce firmy u zájmu z 2.2 „odeslat na svůj e-mail“ | „Návštěvník odvolal souhlas – údaje nelze odeslat.“ | | |
| 3.5 | Odhlásit, přihlásit návštěvníka | Po přihlášení stránka s odpočtem | | |
| 3.6 | Udělit souhlas znovu | „Smazání vašich údajů je zrušeno.“; údaje v profilu zůstaly; zástupce může zájem znovu odeslat | | |

## 4. Smazání po lhůtě (zkrácená lhůta)

Lokálně `revokeDays` v konfiguraci nechat 7 a v DB auth posunout termín: `UPDATE consent_deletion SET due = NOW() + INTERVAL 1 HOUR WHERE login_name_fk = 'c1_navstevnik';`

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 4.1 | Odvolat souhlas znovu (3.2), posunout termín SQL výše | — | | |
| 4.2 | Administrátor eventů → `auth/v1/admin/consents` | Účely a verze (provizorní), počty souhlasů, „Termín do 24 h bez e-mailu s údaji: 1“ | | |
| 4.3 | „Provést e-maily a smazání po lhůtě“ | „E-mailů s údaji: 1, smazáno účtů: 0“; e-mail „vaše údaje před smazáním“ s údaji z profilu a přílohami (životopis, dopis) | | |
| 4.4 | Posunout termín do minulosti (`NOW() - INTERVAL 1 MINUTE`), znovu tlačítko | „smazáno účtů: 1“; v events smazán profil, dokumenty, zájmy o pozici; skeny a přihlášky na akce zůstaly; `consent_event` `deleted` s počty | | |
| 4.5 | Přihlásit návštěvníka | Stránka souhlasu bez odpočtu; profil prázdný; e-mail a login zůstaly | | |
| 4.6 | Varianta: termín v minulosti a místo tlačítka se návštěvník přihlásí | Smazání při přihlášení, hláška „Lhůta uplynula – vaše údaje byly smazány…“ | | |

## 5. Nové podmínky a stávající údaje

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 5.1 | V konfiguraci změnit `visitor_data.version` na `2027-01-v2` | Návštěvník se souhlasem v1 po přihlášení vidí stránku souhlasu s „Podmínky … se změnily“ | | |
| 5.2 | Administrace → „Odeslat dávku e-mailů“ | „Odesláno e-mailů s podmínkami: N“; e-mail s textem podmínek, termínem (28. 2. 2027) a tlačítkem | | |
| 5.3 | Tlačítko v e-mailu (s `vp.prihlaseni-odkazem`) | Přihlášení odkazem → stránka souhlasu | | |
| 5.4 | Druhá dávka | Stejným účtům se e-mail neopakuje | | |
| 5.5 | Návštěvník bez nového souhlasu | V administraci čeká na smazání k 28. 2.; po souhlasu zrušeno | | |

## 6. Vypnutý přepínač

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 6.1 | `vp.souhlasy` vypnout | Po přihlášení bez stránky souhlasu; profil a zájem bez omezení; `auth/v1/consent`, `auth/v1/admin/consents` = 404 | | |
