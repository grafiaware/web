# H2c Dokumenty profilu návštěvníka: více souborů s typem

- **Větev roadmapy:** V11 Profil – rozšíření H2 strukturovaný profil (viz [ROADMAP.md](../ROADMAP.md)); navazuje na #180
- **Issue:** #180 (do založení vlastního issue)
- **Řešitel:** Claude (agent)
- **Stav zadání:** návrh (22. 12. 2026) – čeká na schválení Petrem, DB se zatím nemění

## Cíl

Návštěvník může mít v profilu až 5 souborů (každý nejvýše 10 MB), ne jen jeden životopis a jeden motivační dopis.
Každý soubor má typ (životopis, motivační dopis, certifikát, reference, portfolio, jiný). Typ určuje, kde v profilu se
nahrání nabízí: obvyklé typy mají vždy své místo (životopis, dopis), další typy si návštěvník vybere, nebo se nabízejí
u části profilu, ke které patří (např. certifikát u vzdělání).

## Rozsah

- Patří sem:
  - tabulka typů a vazební tabulka profil – dokument,
  - převod stávajících `cv_document` / `letter_document`,
  - nahrání, výměna, smazání, zobrazení a stažení souboru,
  - limit 5 souborů na návštěvníka.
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
| `profile_part` | varchar(30) NULL | část profilu, u které se nahrání nabízí: `education` (vzdělání), `skills` (dovednosti); NULL = jen sekce Dokumenty |
| `max_count` | tinyint NULL | nejvýše souborů tohoto typu (cv 1, letter 1); NULL = bez omezení typu, platí jen celkový limit |
| `job_request` | tinyint(1) | 1 = přikládá se k zájmu o pozici (dnes jen cv, letter) |
| `sort` | smallint | pořadí v profilu |

Navržené hodnoty:

| code | title | offer_always | selectable | profile_part | max_count | job_request |
|---|---|---|---|---|---|---|
| cv | Životopis | 1 | 0 | NULL | 1 | 1 |
| letter | Motivační dopis | 1 | 0 | NULL | 1 | 1 |
| certificate | Certifikát, osvědčení | 0 | 1 | education | NULL | 0 |
| reference | Reference, doporučení | 0 | 1 | NULL | NULL | 0 |
| portfolio | Portfolio, ukázka práce | 0 | 1 | skills | NULL | 0 |
| other | Jiný dokument | 0 | 1 | NULL | NULL | 0 |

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

Limity hlídá aplikace (ne DB): celkem nejvýše 5 záznamů na návštěvníka (konfigurace `eventsUploads`, klíč `maxDocuments`),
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

## Rozhraní

- Model podle ADR 001 (Dao + služba s poli) nebo podle vzoru Repository/Entity jako `DocumentRepo` – navrhuji vzor
  Repository, protože `document` a `visitor_profile` ho už mají: `DocumentTypeDao/Repo`, `VisitorProfileDocumentDao/Repo`.
- Routy (`EventsRouteCatalog`, přepínač `vp.profil-dokumenty-vice`):
  - `POST events/v1/visitorprofile/:login/document` – nahrání (pole `type`, `label`),
  - `POST events/v1/visitorprofile/:login/document/:id` – výměna souboru,
  - `POST events/v1/visitorprofile/:login/document/:id/remove` – smazání,
  - `GET events/v1/visitorprofile/:login/document/:id/file[?stahnout=1]` – zobrazení / stažení.
  - Stávající routy `…/doctype/:type…` (cv, letter) zůstanou, pracují s prvním dokumentem daného typu.
- Oprávnění: jako dnes – vlastník profilu (role visitor) nebo events administrátor (`canEditProfileDocuments`),
  zápis jen s udělenými souhlasy (C1).
- Šablony:
  - stránka Můj profil → „Pracovní údaje a dokumenty“: místa pro typy s `offer_always`, pod nimi seznam dalších
    dokumentů a „Přidat dokument“ s výběrem typů `selectable` (skryté, je-li dosaženo limitu 5),
  - v balíčku pracovních údajů u části `profile_part` (vzdělání, dovednosti) odkaz „Přiložit certifikát / ukázku práce“
    a seznam souborů toho typu s tlačítky Zobrazit, Stáhnout, Vyměnit, Odstranit.
- Zájem o pozici: beze změny (přikládá cv a letter, tj. typy s `job_request = 1`).

## Přepínač

`vp.profil-dokumenty-vice`, výchozí vypnuto. Vypnutý: profil ukazuje jen životopis a dopis jako dnes
(`vp.profil-dokumenty`), nové routy vrací 404.

## Akceptační kritéria

1. Když návštěvník nahraje 5 souborů, pak volba „Přidat dokument“ zmizí a pokus o další nahrání skončí hláškou o limitu.
2. Když nahraje druhý životopis, pak nahradí první (max_count 1).
3. Když nahraje certifikát u vzdělání, pak se zobrazí u vzdělání i v seznamu dokumentů.
4. Když soubor smaže, pak zmizí z profilu i z `document`; zájmů o pozici, které už odeslal, se to netýká.
5. Životopis a dopis nahrané před migrací jsou po migraci v profilu beze změny.
6. Cizí návštěvník ani firma soubor neotevře (403).

## Testy

- Unit: kontrola limitů (celkem, `max_count`), výběr nabízených typů podle `offer_always` / `selectable` / `profile_part`.
- Integrační: `DocumentTypeRepo`, `VisitorProfileDocumentRepo`, migrace 3 spuštěná dvakrát.
- Ruční postup: nahrát 5 souborů různých typů, výměna, smazání, zobrazení a stažení, test cizího přihlášení.

## Stav a další krok

- 22. 12. 2026: návrh zadání. Zatím hotové bez změny DB (větev `vp/profil-navstevnika-dokumenty`): samostatná stránka
  „Pracovní údaje a dokumenty“ v Můj profil, tlačítka Zobrazit / Stáhnout u životopisu a dopisu.
- Další krok: schválení návrhu Petrem (otázky níže), pak migrace 1–3 a kód.

## Otevřené otázky

1. Typy a jejich hodnoty v tabulce výše – sedí? Chybí nějaký (např. „Výpis vysvědčení“ pro studenty – E1)?
2. Mají se k zájmu o pozici přikládat i další dokumenty (návštěvník je vybere při odeslání)? Pak by vznikla vazba
   `visitor_job_request_document` – samostatný balík.
3. `max_allowed_packet` na produkčním MariaDB (≥ 16 MB)? Zjistí Petr / ověří Build panel.
4. Limit 5 pro všechny, nebo počítat cv a dopis zvlášť (5 dalších + cv + dopis)?
