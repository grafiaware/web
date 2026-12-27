# H2e Dokumenty jen v nové struktuře – odebrání cv_document / letter_document

- **Větev roadmapy:** V11 Profil (viz [ROADMAP.md](../ROADMAP.md)); dokončení H2c (#332) a H2d (#333)
- **Issue:** #336
- **Řešitel:** Claude (agent)
- **Stav zadání:** hotovo – sloučeno (#353, 27. 12. 2026), čeká jen nasazení na produkci

## Cíl

Životopis, dopis a další dokumenty návštěvníka a zájmů o pozici jsou jen ve vazebních tabulkách
`visitor_profile_document` a `visitor_job_request_document` (H2c, H2d). Staré sloupce `cv_document` a `letter_document`
v `visitor_profile` a `visitor_job_request` se přestanou používat a odeberou se. S nimi zmizí souběžný zápis,
dočasné doplňování vazeb (`syncLegacy`), přepínače a starý formulář.

## Rozsah

- Patří sem:
  - přepnutí všech čtenářů starých sloupců na služby `ProfileDocumentService` / `JobRequestDocumentService`,
  - odebrání souběžného zápisu, `syncLegacy()` a starých cest,
  - přepínače `vp.profil-dokumenty`, `vp.profil-dokumenty-vice` a `vp.zajem-dokumenty` natrvalo zapnuté → odebrat,
  - volba „přikládat k zájmu o pozici“ u dokumentu v profilu (otázka 2),
  - migrace odebírající sloupce a jejich cizí klíče.
- Nepatří sem:
  - nové funkce dokumentů,
  - úklid stránek Red a routy `uploadvisitorfile` (#163) – ale H2e na něm závisí (viz Závislosti).

## Závislosti

- H2c a H2d nasazené na produkci, migrace 1–5 spuštěné, přepínače zapnuté a ověřené (**podmínka začátku**).
- #163: stránky v menu Red převzaté z VP online, které ukládají přes `uploadvisitorfile` do starých sloupců –
  nejdřív odebrat z menu (Petr), pak smazat routu. Jinak by po odebrání sloupců přestaly fungovat.
- Rozhodnutí o sites VeletrhPrace a OtevreneAteliery (otázka 1).

## Výchozí stav – kdo používá staré sloupce (master-vp, 23. 12. 2026)

| místo | co dělá | v H2e |
|---|---|---|
| `ProfileDocumentService`, `JobRequestDocumentService` | souběžný zápis, `syncLegacy()` | odebrat |
| `VisitorProfileControler::addupdateDocument`, `remove` (routy `…/visitorprofile/:parentId/doctype/:type[/remove]`) | starý formulář `content/dokumenty.php` | odebrat i s routami a formulářem; zůstane `dokumenty-vice.php` |
| `VisitorProfileControler::uploadVisitorFile` (routa `uploadvisitorfile`) | stránky Red z VP online, šablony jiných sites | odebrat po #163 |
| `JobRequestDocuments::attach` | přikládání k zájmu bez H2d | odebrat (zůstane `JobRequestDocumentService`) |
| `JobRequestMailer::documents()` / `documentList()` | přílohy ze sloupců zájmu | jen dokumenty z vazby |
| `VisitorJobRequestControler` (větev bez `vp.zajem-dokumenty`) | uložení zájmu postaru | odebrat |
| `DocumentControler::visitorProfileFile`, `jobRequestFile` | čtení souboru i podle sloupců | jen podle vazby |
| `StandContactService` (B3, karta návštěvníka u stánku) | životopis a dopis ze sloupců profilu | z vazby: dokumenty profilu, které návštěvník označil „přikládat k zájmu o pozici“ (otázka 2) |
| `VisitorConsentService` (C1 export, smazání) | sloupce + vazby | jen vazby |
| `VisitorProfileSingleItemViewModel` (ř. 216–220) | dokument podle typu ze sloupců | z vazby, nebo odebrat, pokud se komponenta nepoužívá (ověřit) |
| `DocumentSingleViewModel` | jen zakomentovaný kód | úklid zakomentovaného kódu |
| šablona `vp/vp-profil-navstevnika/template.php` (NajdiSi, ř. 40–41) | id dokumentů ze sloupců | ověřit, zda se ještě používají; odebrat |
| šablony `presenter-job/content/vypis-pozic/job.php` (NajdiSi, VeletrhPrace, OtevreneAteliery) | dokumenty zájmu a profilu u pozice | NajdiSi: z vazby nebo odebrat (zájem řeší komponenta zájmu); VeletrhPrace, OtevreneAteliery: smazat (otázka 1) |
| `static/profil-navstevnika/template.php` (VeletrhPrace) | profil návštěvníka | smazat (otázka 1) |
| entity, Dao, hydrátory `VisitorProfile`, `VisitorJobRequest` | atributy `cv_document`, `letter_document` | odebrat atributy, gettery a settery |

Seznam se před začátkem ověří znovu (`grep cv_document|letter_document|CvDocument|LetterDocument`).

## Databáze

### Verze A – nový sloupec (otázka 2)

`…_h2e_visitor_profile_document_job_request.sql`: `ALTER TABLE visitor_profile_document ADD COLUMN job_request TINYINT(1)
NOT NULL DEFAULT 0` a naplnění z typu (`UPDATE … JOIN document_type t … SET l.job_request = t.job_request`).
Návštěvník u každého dokumentu v profilu zaškrtne „Přikládat k zájmu o pozici“ (výchozí podle typu: životopis
a dopis ano). Použití:
- předvýběr ve formuláři zájmu (`JobRequestDocumentService::defaultSelection()` – místo typu podle sloupce),
- karta návštěvníka u stánku (B3) – firma vidí jen tyto dokumenty.

`document_type.job_request` zůstává jako výchozí hodnota pro nově nahraný dokument.

### Verze B – odebrání sloupců (připraveno)

Migrace (`migrations/events/`), až po nasazení kódu, který sloupce nečte (dvě verze):

1. Verze A – kód bez čtení a zápisu sloupců, bez migrace. Nasadit a ověřit.
2. Verze B – migrace:
   - `…_h2e_drop_visitor_profile_documents.sql`: `ALTER TABLE visitor_profile DROP FOREIGN KEY <jméno>`,
     `DROP INDEX …`, `DROP COLUMN cv_document`, `DROP COLUMN letter_document`,
   - `…_h2e_drop_visitor_job_request_documents.sql`: totéž pro `visitor_job_request`.
   - Před odebráním kontrola, že každý dokument ve sloupcích má vazbu (dotaz v migraci jen pro kontrolu nejde – kontrolní
     dotaz spustí Build panel / Petr předem; nebo poslední převodní `INSERT … NOT EXISTS` jako v H2c a H2d těsně před DROP).
   - Jména podle baseline 2025 (před migrací ověřit na produkční DB) – bez `IF EXISTS` (umí jen MariaDB):
     - `visitor_profile`: cizí klíče `document_id_fk_cv`, `document_id_fk_letter`; indexy `document_id_fk_cv`,
       `document_id_fk_letter_idx`,
     - `visitor_job_request`: cizí klíče `document_id_fk_cvpost`, `document_id_fk_letterpost`; indexy
       `document_id_fk_cvpost_idx`, `document_id_fk_letterpost_idx`.

Nevratné: po DROP se staré sloupce obnoví jen ze zálohy. Pro návrat kódu na H2c/H2d je ruční zpětný skript
`scripts/h2e-zpet.sql` (přidá sloupce a naplní je z vazeb; u více souborů téhož typu nejnovější) – mimo `migrations/`.

## Rozhraní

- Šablony a služby beze změny chování pro návštěvníka i firmu (vše už běží přes vazby s přepínači zapnutými).
- Odebrané routy: `POST …/visitorprofile/:parentId/doctype/:type`, `…/doctype/:type/remove`, po #163 `POST …/uploadvisitorfile`.

## Přepínač

Žádný nový. Odebírají se `vp.profil-dokumenty`, `vp.profil-dokumenty-vice` a `vp.zajem-dokumenty`.

## Akceptační kritéria

1. V kódu není žádné čtení ani zápis `cv_document` / `letter_document` (kontrola grepem v PR).
2. Profil, zájem o pozici, e-maily firmě, karta u stánku a export / smazání C1 fungují jako před H2e.
3. Po migraci verze B sloupce v `visitor_profile` a `visitor_job_request` nejsou; žádný dokument se neztratil
   (počet vazeb ≥ počet dokumentů dříve ve sloupcích).
4. V šablonách VeletrhPrace a OtevreneAteliery nezůstane nic, co čte staré sloupce (otázka 1).

## Testy

- Unit a integrační testy služeb bez `syncLegacy` a souběžného zápisu (úprava `DocumentServicesTest`).
- Migrace verze B na MariaDB i MySQL 8 (baseline + všechny migrace).
- Ruční: profil, zájem o pozici s doplněním, stánek (B3), export C1 – na revoluce.org před produkcí.

## Stav a další krok

- 23. 12. 2026: návrh zadání (Petr: založit balík). Začít až po ověření H2c a H2d na produkci a po #163.
- 23. 12. 2026: Petr odpověděl na otázku 1 (sites VeletrhPrace a OtevreneAteliery).
- 23. 12. 2026: Petr odpověděl na otázky 2 a 3 a požádal o přípravu verze B. **Verze B připravená** (větev
  `vp/H2e-odebrani-starych-sloupcu`):
  - `migrations/events/20261223000011_h2e_drop_visitor_profile_documents.sql` (27. 12. přejmenováno na `20261227000011`),
  - `migrations/events/20261223000012_h2e_drop_visitor_job_request_documents.sql` (27. 12. přejmenováno na `20261227000012`)
    – každá nejdřív poslední převod do vazby (`INSERT … NOT EXISTS`), pak `DROP FOREIGN KEY`, `DROP COLUMN`,
  - `scripts/h2e-zpet.sql` – ruční zpětný skript (sloupce, indexy, cizí klíče podle baseline, naplnění z vazeb).
  - Ověřeno na MariaDB 10.11 i MySQL 8.0: baseline 2025 + všechny migrace + data ve starých sloupcích (i bez vazby)
    → B → zpětný skript → B znovu.
  - **Větev zatím neslučovat:** po sloučení by Build panel nabídl migrace B ke spuštění, ale kód (verze A) sloupce
    ještě čte. Verze A se doplní do téže větve; nasazení: kód A+B, pak teprve migrace z Build panelu.
- 27. 12. 2026: Petr: „Teď udělej H2e.“ **Verze A hotová** (stejná větev):
  - migrace `20261227000001_h2e_visitor_profile_document_job_request.sql` (sloupec `job_request`, naplnění z typu);
    migrace B přejmenované na `20261227000011` a `…12`, aby běžely po ní (B při posledním převodu nastaví `job_request`
    podle typu); zpětný skript upraven,
  - služby bez `syncLegacy()` a souběžného zápisu; `ProfileDocumentService::setJobRequest()`, `listByLogin()`;
    `defaultSelection()` podle volby návštěvníka,
  - nová routa `POST events/v1/visitorprofile/:loginname/document/:documentId/jobrequest` (`DocumentControler::profileDocumentJobRequest`),
    zaškrtávátko „Přikládat k zájmu o pozici…“ u každého dokumentu v `dokumenty-vice.php`,
  - odebráno: routy `…/doctype/:type[/remove]`, `VisitorProfileControler::addupdateDocument` / `remove`, formulář
    `content/dokumenty.php`, `JobRequestDocuments` (+ unit test), sloupce v Dao, hydrátorech a entitách, přepínače
    `vp.profil-dokumenty`, `vp.profil-dokumenty-vice`, `vp.zajem-dokumenty` (routy a šablony bez přepínače),
  - `uploadvisitorfile` (#163) zůstává jako routa, jen vrátí hlášku „nahrajte v Můj profil“ – smaže se s #163,
  - karta u stánku (B3) jen dokumenty s `job_request = 1`; C1 export a smazání jen z vazeb; e-maily zájmu jen z vazeb,
  - NajdiSi `presenter-job/…/job.php` bere jména souborů z vazeb, `visitor-data/osobni-udaje.php` bez starých polí uploadu.
  - Ověřeno lokálně na MariaDB 10.11 (minimální schéma events podle baseline): migrace 1–5 + A → integrační testy
    dokumentů zelené; + B → zelené; zpětný skript → B znovu. `VisitorJobRequestRepositoryTest` padá už před H2e
    (`setPositionName`). Unit testy 571 OK.
  - Čeká na potvrzení Petra: smazání šablon jiných sites (otázka 1).
- 27. 12. 2026: PR #353 sloučen; Petr: „H2e je funkční“. Šablony site VeletrhPrace se neupravují ani nemažou
  (smaže je Petr; site je určená ke smazání, #354).
- Další krok: produkce – kód, pak migrace A a B z Build panelu (B nevratné – záloha), viz `docs/vp/VYDANI.md` sekce 10.
  Smazání routy `uploadvisitorfile` zůstává v #163.

## Otevřené otázky

1. Sites VeletrhPrace a OtevreneAteliery mají vlastní šablony, které čtou sloupce (`job.php`, profil návštěvníka).
   Používají se ještě (vlastní DB, nasazení)? Převést je na nové služby, nebo je vyřadit?
   **Petr 23. 12. 2026:** VeletrhPrace se už nepoužívá (nahrazuje ji VP v NajdiSi). OtevreneAteliery se používá, ale
   bez modulu events a bez events DB (modul je v plánu do budoucna); šablony events v ní jsou omylem zkopírované.
   → V H2e se šablony těchto sites nepřevádějí. Šablony, které čtou staré sloupce (VeletrhPrace: `job.php`,
   `static/profil-navstevnika/template.php`; OtevreneAteliery: `job.php`), se odstraní – seznam souborů ke smazání
   se při implementaci předloží Petrovi k potvrzení. Pravidlo „sdílené `src` nesmí změnit chování ostatních sites“
   se tu netýká funkcí events (žádná jiná site je nepoužívá).
2. Karta návštěvníka u stánku (B3): ukazovat firmě jen životopis a dopis jako dnes, nebo všechny dokumenty profilu?
   **Petr 23. 12.:** jen dokumenty z profilu, u kterých návštěvník zvolil, že se mají připojovat k zájmu o pozici
   → nový sloupec `visitor_profile_document.job_request` (Databáze, verze A).
3. Má se odebrat i přepínač `vp.profil-dokumenty` (#180) – je mimo NajdiSi k něčemu? **Petr 23. 12.:** odebrat.
