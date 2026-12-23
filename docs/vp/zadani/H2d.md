# H2d Další dokumenty k zájmu o pozici, postupné doplňování a doposlání firmě

- **Větev roadmapy:** V11 Profil / V10 Reakce (viz [ROADMAP.md](../ROADMAP.md)); navazuje na H2c (#332), #171–#175
- **Issue:** #333
- **Řešitel:** Claude (agent)
- **Stav zadání:** schváleno (Petr, 23. 12. 2026)

## Cíl

K zájmu o pozici jde přiložit kromě životopisu a dopisu i další dokumenty z profilu (certifikát, reference…), i postupně
po odeslání. Doplněné dokumenty se firmě pošlou dalším e-mailem. Návštěvník i zástupce firmy vidí u zájmu všechny
dokumenty s datem odeslání a mohou je zobrazit a stáhnout.

## Rozsah

- Patří sem:
  - vazba zájem o pozici – dokument s typem a časem odeslání,
  - převod stávajících `cv_document` / `letter_document` zájmu,
  - doplnění dokumentu k zájmu a odeslání doplněných dokumentů e-mailem,
  - seznam dokumentů u zájmu pro návštěvníka a zástupce firmy.
- Nepatří sem:
  - změna údajů zájmu (jméno, vzdělání…) po odeslání,
  - stav reakce firmy (H5, I3r),
  - export kandidátů (I4).

## Závislosti

H2c (tabulka `document_type`, `visitor_profile_document`, routa souboru zájmu `GET …/jobrequest/:loginname/document/:documentId/file`).

## Výchozí stav

- Zájem (`visitor_job_request`, klíč `login_login_name` + `job_id`) má sloupce `cv_document`, `letter_document`.
  Dokumenty vznikají při uložení zájmu jako **kopie** souborů z profilu nebo nově nahrané (`JobRequestDocuments::attach`).
- Při uložení zájmu (přepínač `vp.zajem-email`) jde e-mail se soubory v příloze všem zástupcům firmy a potvrzení
  návštěvníkovi (`JobRequestMailer`). Zástupce si může zájem poslat e-mailem znovu (`…/jobrequest/:loginname/send`).
- Šablony zájmu (`templates/events/data/visitor-job-request`) dokumenty nezobrazují.

## Databáze

### Nová tabulka `visitor_job_request_document`

| sloupec | typ | význam |
|---|---|---|
| `id` | int AUTO_INCREMENT PK | |
| `visitor_job_request_login_login_name` | varchar (jako v `visitor_job_request`) | FK (dvojice sloupců) → `visitor_job_request`, `ON DELETE CASCADE` |
| `visitor_job_request_job_id` | int | součást téhož FK |
| `document_id` | int UNIQUE | FK → `document.id`, `ON DELETE CASCADE` |
| `document_type_code` | varchar(30) | FK → `document_type.code` |
| `label` | varchar(200) NULL | popis z profilu (kopíruje se) |
| `sent` | timestamp NULL | kdy odešel firmě e-mailem; NULL = doplněno, ještě neodesláno |
| `created` | timestamp DEFAULT CURRENT_TIMESTAMP | |

Dokument zájmu je vždy **kopie** (vlastní řádek v `document`). Firma tak má to, co dostala, i když návštěvník soubor
v profilu vymění nebo smaže. Tabulka `utf8mb4`, InnoDB.

### Migrace (`migrations/events/`)

1. `…_create_visitor_job_request_document.sql` – `CREATE TABLE IF NOT EXISTS`.
2. `…_copy_visitor_job_request_documents.sql` – převod `cv_document` (typ `cv`) a `letter_document` (typ `letter`),
   `sent = visitor_job_request.created` (zájmy se dosud posílaly hned při uložení), s `NOT EXISTS` pro opakované spuštění.
3. Až pozdější verzí: odebrat `visitor_job_request.cv_document`, `letter_document`. Do té doby kód zapisuje cv a dopis
   i do starých sloupců (stávající e-mail a vypnutý přepínač fungují beze změny).

SQL bez syntaxe jen jedné databáze (MySQL 8 i MariaDB).

## Proces

1. **Uložení zájmu** (jako dnes): návštěvník vybere, které dokumenty z profilu přiloží – životopis a dopis
   předvyplněné, další typy zaškrtnutím. Dokumenty se zkopírují, e-mail firmě je má v příloze, `sent` = teď.
2. **Doplnění** po odeslání: u zájmu (v profilu návštěvníka) „Přiložit další dokument“ – výběr z dokumentů profilu,
   které u zájmu ještě nejsou (podle `document_type` a jména souboru), nebo nahrání nového souboru.
   Dokument se zkopíruje se `sent = NULL`.
3. **Doposlání**: tlačítko „Odeslat doplněné dokumenty firmě“ (jen když existuje dokument se `sent = NULL`).
   E-mail všem zástupcům firmy: „Zájemce X doplnil k zájmu o pozici Y dokumenty“, v příloze **jen nové** dokumenty;
   potvrzení návštěvníkovi. Po úspěšném odeslání `sent` = teď. Při chybě e-mailu zůstane `sent = NULL`
   a návštěvník může odeslat znovu (zástupce dokumenty i tak vidí na webu).
4. Odeslaný dokument už návštěvník nesmaže ani nevymění (firma ho má). Neodeslaný smazat smí.
5. **Zobrazení**: návštěvník i zástupce firmy vidí u zájmu seznam všech dokumentů – typ, jméno souboru, datum
   odeslání (u neodeslaných „zatím neodesláno“ – vidí jen návštěvník) – s tlačítky Zobrazit / Stáhnout
   (routa z H2c, oprávnění `JobRequestAccessTrait`). Zástupce neodeslané dokumenty nevidí.

Limit: nejvýše `upload.events.maxdocuments` (5) dokumentů na jeden zájem – stejná konfigurace jako profil (otázka 1).

## Rozhraní

- Routy (podle tvaru schváleného v H2c):
  - `POST events/v1/job/:jobId/jobrequest/:loginname/document` – přiložit (z profilu: `profileDocumentId`, nebo nový soubor),
  - `POST events/v1/job/:jobId/jobrequest/:loginname/document/:documentId/remove` – smazat neodeslaný,
  - `POST events/v1/job/:jobId/jobrequest/:loginname/document/send` – doposlat neodeslané,
  - `GET …/document/:documentId/file` – z H2c.
- Kontrolér: `DocumentControler` (zápis jen autor zájmu – role visitor; čtení podle `JobRequestAccessTrait`).
- Služby: `JobRequestDocuments` (kopie, limit), `JobRequestMailer::sendAddedDocuments()` + šablona e-mailu
  `doplnene-dokumenty.php` (sdílené šablony e-mailů, odesílatel z konfigurace).
- Šablony: seznam dokumentů v `visitor-job-request.php` / `-editable.php` (zástupce, návštěvník); výběr dokumentů
  ve formuláři zájmu.

## Přepínač

`vp.zajem-dokumenty`, výchozí vypnuto. Vypnutý: zájem přikládá jen životopis a dopis jako dnes, nové routy 404.

## Akceptační kritéria

1. Když návštěvník při uložení zájmu zaškrtne certifikát, pak ho firma dostane v příloze e-mailu spolu s CV a dopisem.
2. Když po odeslání přiloží referenci a klikne „Odeslat doplněné dokumenty“, pak firma dostane druhý e-mail jen s referencí.
3. Zástupce firmy u zájmu vidí všechny odeslané dokumenty s datem odeslání a otevře je; neodeslané nevidí.
4. Když návštěvník v profilu smaže certifikát, u zájmu zůstane (je to kopie).
5. Odeslaný dokument u zájmu smazat nejde; neodeslaný ano.
6. Zájmy uložené před migrací ukazují životopis a dopis jako odeslané.
7. Zástupce jiné firmy ani jiný návštěvník dokument neotevře (403).

## Testy

- Unit: výběr dokumentů k doposlání (`sent` NULL), limit na zájem, kdo smí mazat (odeslaný / neodeslaný).
- Integrační: `VisitorJobRequestDocumentRepo`, migrace 2 spuštěná dvakrát.
- Ruční: zájem s certifikátem, doplnění reference, doposlání (Mailpit), pohled zástupce a návštěvníka, cizí přihlášení.

## Stav a další krok

- 23. 12. 2026: návrh zadání; Petr schválil.
- 23. 12. 2026: **hotovo** (větev `vp/H2d-dokumenty-zajem` nad `vp/H2c-dokumenty`):
  - migrace `20261223000004_h2d_visitor_job_request_document`, `…05_h2d_copy_visitor_job_request_documents`
    – ověřeno na MariaDB 10.11 i MySQL 8.0,
  - `JobRequestDocumentService` (kopie z profilu, výchozí výběr, doplnění, odebrání neodeslaného, odeslání),
  - `VisitorJobRequestControler`: uložení zájmu s výběrem dokumentů, `addDocuments`, `removeDocument`, `sendDocuments`;
    e-maily (`JobRequestMailer::sendAddedDocuments`, `sendAddedConfirmationToVisitor`, šablona `doplnene-dokumenty.php`),
  - `JobFamilyJobRequestViewModel` + šablony zájmu (`visitor-job-request*.php`, `content/dokumenty.php`),
  - `DocumentControler::jobRequestFile`: zástupce firmy jen předané dokumenty,
  - přepínač `vp.zajem-dokumenty` (výchozí vypnuto), integrační test v `DocumentServicesTest`.
- **Odchylky od zadání:**
  - akce zájmu jsou ve `VisitorJobRequestControler` (ne v `DocumentControler`) – tam je odesílání e-mailů zástupcům
    a souhlas C1; čtení souboru zůstává v `DocumentControler`,
  - doplnit jde jen dokument z profilu (nový soubor se nejdřív nahraje do profilu) – jeden formulář pro nahrání,
  - „Odeslat doplněné dokumenty“ nastaví `sent` hned (zástupce dokumenty vidí na webu) a pak posílá e-mail; při chybě
    e-mailu hláška jako u uložení zájmu (#173) – jinak by šlo stejný dokument poslat dvakrát,
  - limit na zájem = stejný klíč `upload.events.maxdocuments` (otázka 1),
  - model podle ADR 001 (`VisitorJobRequestDocumentDao` + služba), stejně jako H2c.
- Další krok: nasazení spolu s H2c (migrace 1–5 z Build panelu), pak zapnout `vp.zajem-dokumenty`. Otázky 2–4 zůstávají
  otevřené (výchozí: bez sledování otevření, doposlání ručně, archivní ročník beze změny).

## Otevřené otázky

1. Limit dokumentů na jeden zájem – stejná hodnota jako profil (5), nebo vlastní klíč konfigurace?
2. Má návštěvník vidět u zájmu i „firma e-mail otevřela / stáhla“? (Vyžaduje sledování – spíš ne, H5.)
3. Doposlání: jen ručně tlačítkem (návrh), nebo automaticky hned po přiložení?
4. E-mail s doplněnými dokumenty i v případě, že je zájem v archivním ročníku (po veletrhu)?
