# H2c Práce s dokumenty návštěvníka: zobrazení a stažení, více souborů s typem, revize API

- **Větev roadmapy:** V11 Profil – rozšíření H2 strukturovaný profil (viz [ROADMAP.md](../ROADMAP.md)); navazuje na #180
- **Issue:** #332 (navazuje na #180)
- **Řešitel:** Claude (agent)
- **Stav zadání:** schváleno (Petr, 23. 12. 2026)

## Cíl

Tři části (Petr, 22. 12. 2026: samostatný balík pro práci s dokumenty):

1. **Zobrazení a stažení** nahraného souboru (životopis, dopis) v profilu – dnes jen Odstranit / Vybrat jiný / Uložit.
2. **Více souborů s typem** – návrh DB níže.
3. **Revize API a kontrolérů** pro dokumenty – práce s dokumenty je napůl převedená z Veletrhu online (podivné metody,
   nesystematicky řazené routy). Návrh níže v kapitole *Revize API*; schválí se před částí 2.

Část 2 podrobně:

Návštěvník může mít v profilu až 5 souborů (každý nejvýše 10 MB), ne jen jeden životopis a jeden motivační dopis.
Každý soubor má typ (životopis, motivační dopis, certifikát, reference, portfolio, jiný). Typ určuje, kde v profilu se
nahrání nabízí: obvyklé typy mají vždy své místo (životopis, dopis), další typy si návštěvník vybere v „Přidat dokument“.
Vazba dokumentu na část profilu (např. certifikát u vzdělání) se řeší až se strukturovaným profilem H2 (rozhodl Petr
23. 12. 2026, varianta C).

## Rozsah

- Patří sem:
  - tabulka typů a vazební tabulka profil – dokument,
  - převod stávajících `cv_document` / `letter_document`,
  - nahrání, výměna, smazání, zobrazení a stažení souboru,
  - limit 5 souborů na návštěvníka.
  - sjednocení rout a kontrolérů dokumentů (část 3), úklid nepoužívaných metod a rout.
- Nepatří sem:
  - přikládání jiných typů než životopis a dopis k zájmu o pozici (`visitor_job_request`) – otevřená otázka 2,
  - kontrola CV (R3), předvyplnění z CV (H7),
  - zobrazení dokumentů firmě mimo zájem o pozici (B3).

## Závislosti

Na `master-vp`: #180 (formulář `content/dokumenty.php`) a stránka „Pracovní údaje a dokumenty“ v Můj profil
(větev `vp/profil-navstevnika-dokumenty`).

## Databáze

Dnes: `visitor_profile.cv_document` a `visitor_profile.letter_document` (int, cizí klíč na `document.id`, `ON DELETE SET NULL`).
Tabulka `document` má sloupce `id`, `content` (mediumblob), `document_filename`, `document_mimetype`.

### Nová tabulka `document_type` (číselník)

| sloupec | typ | význam |
|---|---|---|
| `code` | varchar(30) PK | klíč typu: `cv`, `letter`, `certificate`, `reference`, `portfolio`, `other` |
| `title` | varchar(100) | název pro návštěvníka („Životopis“, „Certifikát“…) |
| `offer_always` | tinyint(1) | 1 = profil vždy ukáže místo pro nahrání tohoto typu (životopis, dopis) |
| `selectable` | tinyint(1) | 1 = typ jde vybrat v obecném „Přidat další dokument“ |
| `max_count` | tinyint NULL | nejvýše souborů tohoto typu (cv 1, letter 1); NULL = bez omezení typu, platí jen celkový limit |
| `job_request` | tinyint(1) | 1 = přikládá se k zájmu o pozici (dnes jen cv, letter) |
| `sort` | smallint | pořadí v profilu |

Navržené hodnoty:

| code | title | offer_always | selectable | max_count | job_request |
|---|---|---|---|---|---|
| cv | Životopis | 1 | 0 | 1 | 1 |
| letter | Motivační dopis | 1 | 0 | 1 | 1 |
| certificate | Certifikát, osvědčení | 0 | 1 | NULL | 0 |
| reference | Reference, doporučení | 0 | 1 | NULL | 0 |
| portfolio | Portfolio, ukázka práce | 0 | 1 | NULL | 0 |
| other | Jiný dokument | 0 | 1 | NULL | 0 |

Číselník a jeho hodnoty se mění migrací (žádná administrace typů v tomto balíku).

### Nová tabulka `visitor_profile_document` (vazba)

| sloupec | typ | význam |
|---|---|---|
| `id` | int AUTO_INCREMENT PK | |
| `visitor_profile_login_login_name` | varchar (jako `visitor_profile.login_login_name`) | FK → `visitor_profile`, `ON DELETE CASCADE` |
| `document_id` | int UNIQUE | FK → `document.id`, `ON DELETE CASCADE` (smazaný dokument zmizí z profilu) |
| `document_type_code` | varchar(30) | FK → `document_type.code`, `ON DELETE RESTRICT` |
| `label` | varchar(200) NULL | popis od návštěvníka (např. „Řidičský průkaz sk. C“); u cv/letter prázdné |
| `sort` | smallint | pořadí v rámci typu |
| `created` | timestamp DEFAULT CURRENT_TIMESTAMP | |

Index `(visitor_profile_login_login_name, document_type_code)`. Tabulky `utf8mb4`, InnoDB.

Limity hlídá aplikace (ne DB): celkem nejvýše 5 záznamů na návštěvníka včetně životopisu a dopisu (konfigurace
`ConfigurationEvents::eventsUploads()`, klíč `upload.events.maxdocuments`, výchozí 5 – rozhodl Petr 23. 12. 2026),
`max_count` typu a 10 MB na soubor (`DocumentUpload`, beze změny). `CHECK` ani triggery se nepoužívají (rozdíly MySQL/MariaDB).

### Migrace (`migrations/events/`)

1. `…_create_document_type.sql` – `CREATE TABLE IF NOT EXISTS document_type`, `INSERT IGNORE` hodnot výše.
2. `…_create_visitor_profile_document.sql` – `CREATE TABLE IF NOT EXISTS visitor_profile_document`.
3. `…_copy_visitor_profile_documents.sql` – převod stávajících dat:
   `INSERT INTO visitor_profile_document (…) SELECT login_login_name, cv_document, 'cv' … WHERE cv_document IS NOT NULL`
   a totéž pro `letter_document`; s `NOT EXISTS`, aby šla migrace spustit znovu.
4. Až pozdější verzí (samostatný balík, po ověření na produkci): odebrat `visitor_profile.cv_document` a `letter_document`.

Do kroku 4 zapisuje kód životopis a dopis do vazby **i** do starých sloupců, takže starý kód (a vypnutý přepínač)
funguje beze změny. Návrat zpět: přepínač vypnout; nové tabulky lze smazat bez ztráty životopisu a dopisu.
Všechny skripty bez syntaxe jen jedné databáze (žádné `ADD COLUMN IF NOT EXISTS`, `DROP FOREIGN KEY IF EXISTS`).

### Velikost

5 × 10 MB = až 50 MB na návštěvníka. `document.content` je mediumblob (16 MB), stačí.
Na serveru musí být `max_allowed_packet` alespoň 16 MB (otázka 3).

## Revize API

### Výchozí stav (master-vp, 22. 12. 2026)

| routa | metoda | stav |
|---|---|---|
| `POST events/v1/visitorprofile/:parentId/doctype/:type` | `VisitorProfileControler::addupdateDocument` | používá `content/dokumenty.php` (#180) |
| `POST events/v1/visitorprofile/:parentId/doctype/:type/remove` | `VisitorProfileControler::remove` | používá `content/dokumenty.php` |
| `POST events/v1/uploadvisitorfile` | `VisitorProfileControler::uploadVisitorFile` | starý formulář `templates/events/visitor-data/osobni-udaje-profil.php` (Veletrh online) |
| `POST events/v1/document/:id/remove` | – | **routa neexistuje**, přesto na ni míří tlačítka Odstranit ve starém formuláři (DocumentControler má `remove` zakomentovaný) |
| – | `VisitorProfileControler::addDocument`, `jobRequest_stare` | bez routy, pozůstatky |
| `POST events/v1/job/:jobId/jobrequest[/:loginloginname[/send]]` | `VisitorJobRequestControler` | dokumenty zájmu vznikají uvnitř formuláře zájmu (`JobRequestDocuments::attach`: nahraný soubor, jinak kopie z profilu) |

`:parentId` u profilu **je** login – klíč `visitor_profile` je `login_login_name`. Login tedy v routě je, jen pod
obecným jménem. Klíč `visitor_job_request` je `(login_login_name, job_id)`, proto má routa zájmu `:jobId` i login.

### Hodnocení navržené logiky `…/:rodič/doctype/:type`

- Vnoření pod vlastníka je správné: oprávnění se ověří podle vlastníka v URL (vlastník profilu, zástupce firmy pozice)
  a zároveň se kontroluje, že dokument patří tomu rodiči. Tím se brání otevření cizího dokumentu podle čísla (IDOR).
- **Typ jako část cesty** funguje jen pro „jeden soubor na typ“. Při více souborech (část 2) musí cesta jmenovat
  konkrétní dokument (`:documentId`), typ je atribut dokumentu (pole formuláře), ne adresa.
- **Pro zájem o pozici samostatné routy pro přidání a smazání dokumentu nejsou potřeba.** Dokumenty zájmu jsou kopie
  pořízené při uložení zájmu; po odeslání firmě se nemají měnit (firma musí vidět to, co dostala). Změna před
  odesláním jde přes `updateRequest` jako dnes. Potřeba je jen **čtení souboru** (návštěvník, zástupce firmy).

### Návrh

Jednotný tvar `events/v1/{rodič}/{klíč rodiče}/document[/:documentId[/akce]]`, jméno parametru loginu
`:loginname` (místo `:parentId`, `:loginloginname`):

| routa | metoda kontroléru | kdo |
|---|---|---|
| `POST events/v1/visitorprofile/:loginname/document` | `VisitorProfileDocumentControler::add` (typ v těle) | vlastník, events admin |
| `POST events/v1/visitorprofile/:loginname/document/:documentId` | `…::replace` | vlastník, events admin |
| `POST events/v1/visitorprofile/:loginname/document/:documentId/remove` | `…::remove` | vlastník, events admin |
| `GET events/v1/visitorprofile/:loginname/document/:documentId/file[?stahnout=1]` | `…::file` | vlastník, events admin |
| `GET events/v1/job/:jobId/jobrequest/:loginname/document/:documentId/file[?stahnout=1]` | `VisitorJobRequestDocumentControler::file` | návštěvník – autor zájmu, zástupce firmy pozice, events admin |

- Metody dokumentů patří do existujícího `DocumentControler` (dnes prázdný, jen zakomentovaný kód) místo metod
  rozházených ve `VisitorProfileControler` – žádný nový kontrolér. Oprávnění k zájmu o pozici přes existující
  `JobRequestAccessTrait` (#171). Hlavičky souboru (`Content-Disposition`, `nosniff`, `no-store`) ve službě
  `Events\Service\Document\DocumentFile`.
- Zobrazit (v prohlížeči) se nabízí jen u PDF a textu; ostatní povolené typy (doc, docx, odt…) prohlížeč neumí, mají
  jen Stáhnout.
- Routy v `EventsRouteCatalog` seřadit do bloků podle rodiče (profil, zájem o pozici).
- Přechod: dokud nejsou nové šablony, stávající `…/doctype/:type` zůstanou a budou volat novou službu;
  odeberou se se starým formulářem. `uploadvisitorfile`, `addDocument`, `jobRequest_stare` a tlačítka na
  neexistující `document/:id/remove` se odstraní (starý formulář `osobni-udaje-profil.php` v NajdiSi nahradí stránka
  „Pracovní údaje a dokumenty“; šablony ostatních sites se nemění, viz pravidlo o sdíleném `src`).
- Alternativa bez vnoření `GET events/v1/document/:id/file` je kratší, ale oprávnění by se muselo dohledávat zpětně
  přes všechny tabulky, které na dokument odkazují – nedoporučuji.

## Rozhraní

- Model podle ADR 001 (Dao + služba s poli) nebo podle vzoru Repository/Entity jako `DocumentRepo` – navrhuji vzor
  Repository, protože `document` a `visitor_profile` ho už mají: `DocumentTypeDao/Repo`, `VisitorProfileDocumentDao/Repo`.
- Routy podle kapitoly *Revize API*. Zobrazení a stažení (část 1) za přepínačem `vp.profil-dokumenty`,
  více souborů (část 2) za `vp.profil-dokumenty-vice`.
- Oprávnění: jako dnes – vlastník profilu (role visitor) nebo events administrátor (`canEditProfileDocuments`),
  zápis jen s udělenými souhlasy (C1).
- Šablony:
  - stránka Můj profil → „Pracovní údaje a dokumenty“: místa pro typy s `offer_always`, pod nimi seznam dalších
    dokumentů a „Přidat dokument“ s výběrem typů `selectable` (skryté, je-li dosaženo limitu 5); u každého souboru
    tlačítka Zobrazit, Stáhnout, Vyměnit, Odstranit.
- Zájem o pozici: beze změny (přikládá cv a letter, tj. typy s `job_request = 1`).

## Přepínač

- Část 1 (zobrazení, stažení): `vp.profil-dokumenty` (existující).
- Část 2: `vp.profil-dokumenty-vice`, výchozí vypnuto. Vypnutý: profil ukazuje jen životopis a dopis jako dnes,
  routy pro více dokumentů vrací 404.

## Akceptační kritéria

1. Když návštěvník nahraje 5 souborů, pak volba „Přidat dokument“ zmizí a pokus o další nahrání skončí hláškou o limitu.
2. Když nahraje druhý životopis, pak nahradí první (max_count 1).
3. Když nahraje certifikát (typ vybraný v „Přidat dokument“), pak se zobrazí v seznamu dalších dokumentů s typem a popisem.
4. Když soubor smaže, pak zmizí z profilu i z `document`; zájmů o pozici, které už odeslal, se to netýká.
5. Životopis a dopis nahrané před migrací jsou po migraci v profilu beze změny: migrace přidá do `visitor_profile_document`
   odkaz na tentýž záznam v `document` (soubor se nekopíruje) a profil je ukáže jako Životopis a Motivační dopis.
6. Cizí návštěvník ani firma soubor neotevře (403).

## Testy

- Unit: kontrola limitů (celkem, `max_count`), výběr nabízených typů podle `offer_always` / `selectable`.
- Integrační: `DocumentTypeRepo`, `VisitorProfileDocumentRepo`, migrace 3 spuštěná dvakrát.
- Ruční postup: nahrát 5 souborů různých typů, výměna, smazání, zobrazení a stažení, test cizího přihlášení.

## Stav a další krok

- 22. 12. 2026: návrh zadání (části 1–3). Kód zatím žádný; stránka „Pracovní údaje a dokumenty“ je v PR #331.
  První verze zobrazení a stažení (`GET …/doctype/:type/file`) byla v #331 a vrátila se do tohoto balíku – použije se
  podle schváleného tvaru API.
- 23. 12. 2026: Petr zvolil variantu C – vazba na část profilu (dříve sloupec typu) vypuštěna, řeší se až s H2 (otázka 6).
- 23. 12. 2026: Petr odpověděl na otázky 1–6.
- 23. 12. 2026: **část 1 hotová** (větev `vp/H2c-dokumenty`): `GET …/visitorprofile/:loginname/document/:documentId/file`
  a `GET …/job/:jobId/jobrequest/:loginname/document/:documentId/file` v `DocumentControler`, služba `DocumentFile`
  + unit test, tlačítka Zobrazit / Stáhnout v `content/dokumenty.php`. Routa zájmu o pozici zatím bez šablony
  (zájmy dokumenty nezobrazují, přijdou e-mailem) – šablonu doplní H2d.
- 23. 12. 2026: **část 3 hotová** (Petr potvrdil body 1, 2, 4):
  - stránka profilu v menu Red (`vp/vp-profil-navstevnika/content/profil.php`) místo starého formuláře z VP online
    ukazuje komponentu balíčku a `content/dokumenty.php`; `templates/events/visitor-data/osobni-udaje-profil.php`
    v NajdiSi smazán (jeho tlačítka Odstranit mířila na neexistující routu),
  - `VisitorProfileControler`: smazány `addDocument`, `jobRequest_stare` a nepoužívaný `saveUploadedFile`,
  - `DocumentControler`: smazán zakomentovaný kód, nepoužívané konstanty a importy.
  - Routa `uploadvisitorfile` a `uploadVisitorFile` zůstávají – používají je staré stránky v Red a sites VeletrhPrace,
    OtevreneAteliery. Odstranění: nejdřív ručně odebrat stránky z menu Red, pak smazat routu – zapsáno do #163.
- 23. 12. 2026: Petr schválil zadání H2c i H2d. **Část 2 hotová** (větev `vp/H2c-dokumenty`):
  - migrace `20261223000001_h2c_document_type`, `…02_h2c_visitor_profile_document`, `…03_h2c_copy_visitor_profile_documents`
    – ověřeno na MariaDB 10.11 i MySQL 8.0 (baseline 2025 + všechny migrace, převod spuštěný dvakrát),
  - `ProfileDocumentService` + `DocumentLimits` (limit `upload.events.maxdocuments` = 5, `max_count` typu),
  - `DocumentControler`: `addProfileDocument`, `replaceProfileDocument`, `removeProfileDocument`; čtení souboru i z vazby,
  - šablona `content/dokumenty-vice.php` (přepínač `vp.profil-dokumenty-vice`), jinak dosavadní formulář,
  - C1: smazání a export údajů návštěvníka zahrnují i další dokumenty (`VisitorConsentService`),
  - testy: unit `DocumentLimitsTest`, integrační `DocumentServicesTest` (MariaDB i MySQL 8).
- **Odchylky od zadání:**
  - model podle ADR 001 (Dao + služba s poli: `DocumentTypeDao`, `VisitorProfileDocumentDao`, `ProfileDocumentService`)
    místo navrženého Repository – stejně jako B1, B3, D1; obsah souboru dál přes `DocumentRepo`, převoditelné,
  - životopis nebo dopis nahraný starým formulářem (přepínač vypnutý) doplní do vazeb `list()` – kód tak funguje
    i při přepínání přepínače tam a zpět.
- Další krok: nasazení – migrace z Build panelu, pak zapnout `vp.profil-dokumenty-vice`. Po ověření na produkci
  samostatnou verzí odebrat `visitor_profile.cv_document` a `letter_document` (krok 4) a staré routy `…/doctype/:type`.

## Otevřené otázky

1. Typy a jejich hodnoty v tabulce výše – sedí? Chybí nějaký (např. „Výpis vysvědčení“ pro studenty – E1)?
   **Petr 23. 12.:** v pořádku.
2. Mají se k zájmu o pozici přikládat i další dokumenty (návštěvník je vybere při odeslání)? Pak by vznikla vazba
   `visitor_job_request_document` – samostatný balík.
   **Petr 23. 12.:** ano, samostatný balík **H2d** (`H2d.md`) – dokumenty jde přidávat i postupně a doposlat firmě
   dalším e-mailem; návštěvník i zástupce firmy vidí všechny.
3. `max_allowed_packet` na produkčním MariaDB (≥ 16 MB)? **Petr 23. 12.:** na produkci > 16 MB; limit 10 MB
   na soubor platí od Veletrhu online.
4. Limit 5 pro všechny, nebo počítat cv a dopis zvlášť (5 dalších + cv + dopis)? **Petr 23. 12.:** 5 pro všechny,
   v konfiguraci.
5. API: souhlas s tvarem `…/document/:documentId` a s tím, že zájem o pozici dostane jen routu pro čtení souboru?
   **Petr 23. 12.:** ano (doplňování dokumentů k zájmu řeší H2d).
6. Vazba dokumentu na část profilu (certifikát ke konkrétnímu vzdělání) – až se strukturovaným profilem H2; pak spíš
   vazba na záznam části profilu než atribut typu. **Petr 23. 12.:** ano, až s H2.
