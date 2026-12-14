# Migrace DB v balících VP

Systém verzovaných migrací (PR #36, #56): soubory v `migrations/{red|auth|events}/`,
žurnál `schema_migrations` v každé cílové DB, spouštění z Build panelu (`/build`), produkční baseline `2025`.
Obecný popis je v `migrations/README.md` a `docs/migrace-db-docker.md`.

Jména databází se liší podle site a prostředí, proto **SQL nikdy neobsahuje jméno databáze (schématu)**;
cílovou DB určuje jen složka (`red/`, `auth/`, `events/`) a připojení z konfigurace site.
Pro NajdiSi: vývoj `najdisi`, `single_login`, `events`; hosting má jména generovaná (viz `app/Site/NajdiSi/Configuration*.php`).
Tento soubor doplňuje pravidla pro balíky Veletrhu práce.

## Hosting: jeden účet na jednu DB

Na shared hostingu typicky **nelze** mít DBA účet s `CREATE DATABASE` / `CREATE USER` / právy na všechny tři DB.
Ke každé databázi patří **jeden** MySQL/MariaDB uživatel (runtime = migrace/rebuild pro daný target).

### Výběr účtu pro migrace (`BuildDbAccountResolver`)

Volají `MigrationControler` a `MigrationConnectionFactory` (CLI `scripts/db-rebuild.php`):

| Prostředí | Pořadí |
|-----------|--------|
| **Hosting** (`PES_RUNNING_ON_PRODUCTION_HOST`) | 1) `build.db.user.{red\|auth\|events}.*` · 2) runtime účet dané DB (`web.db.account.everyone` / `auth.db.account.everyone` / `events.db.account.everyone`) · **nikdy** legacy `build.db.user.name/password` (DBA) |
| **Mimo hosting** | 1) per-target `build.db.user.{target}.*` · 2) legacy `build.db.user.name/password` (typicky `na_upgrader`) |

Nasazení **bez** per-target klíčů (starší `master-vp` před #267) bralo jediný `build.db.user.*`
pro všechny targety → na hostingu často DBA s MariaDB pluginem **ed25519**, který PHP mysqlnd
neumí (`SQLSTATE[HY000] [2054] … client_ed25519`). Po #267 / větvi s tímto resolvem stačí
správné per-target hodnoty (nebo runtime fallback).

### Co nastavit na serveru (NajdiSi)

1. Nasadit kód s `BuildDbAccountResolver` (větev `vp/hosting-test` / po merge).
2. V `ConfigurationBuild` mít per-target = stejné účty jako runtime (v repu už je):

```php
// app/Site/NajdiSi/ConfigurationBuild.php — hosting
'build.db.user.name' => 'XXXXXXXXXXX',              // legacy DBA — migrace nepoužijí
'build.db.user.password' => 'XXXXXXXXXXX',
'build.db.user.red.name' => 'najdisicz002',         // = web.db.account.everyone
'build.db.user.red.password' => '…',               // heslo z panelu hostitele
'build.db.user.auth.name' => 'najdisicz003',
'build.db.user.auth.password' => '…',
'build.db.user.events.name' => 'najdisicz004',
'build.db.user.events.password' => '…',
```

3. Runtime hesla v `ConfigurationRed::web()`, `ConfigurationAuth::login()`,
   `ConfigurationEvents::dbEvents()` musí sedět s hostingem (fallback, pokud per-target chybí).
4. `ConfigurationRoot.local.php` = jen `buildOperator` / `roleGrantor` / `authSync` — **ne** MySQL hesla.
5. Hesla v gitu u NajdiSi často = jméno účtu; pokud hostitel vydal jiné, upravte na serveru
   per-target i runtime na stejnou hodnotu.

### ed25519 a PHP klient

MariaDB u správcovského / DBA účtu může vyžadovat **client_ed25519**. PHP **mysqlnd** to neumí.
Na shared hostingu obvykle nejde `ALTER USER`. Migrace proto nesmí padnout na legacy DBA —
použijte per-target / runtime účty (hosting je zakládá s metodou kompatibilní s webovým PHP).

### Build panel na hostingu

Na hostingu Build panel skryje a zakáže POST starých akcí pod „Panel“ (listconfig, createdb/dropdb,
createusers/dropusers, droptables, convert, make, import). Zůstávají migrace (status / migrate / baseline).
DB a uživatele zakládá panel hostitele.

Migrace potřebují na účtu DDL+DML na vlastní DB (CREATE/ALTER/DROP TABLE, žurnál `schema_migrations`) —
**ne** `CREATE DATABASE` / `CREATE USER` / `GRANT`. Terminál na hostingu není potřeba.

### První baseline na hostingu (existující DB s daty)

Když struktura už prošla gate (shoda s baseline dumpem) a stav migrací je **bez baseline**
(prázdný žurnál — tabulka `schema_migrations` ještě není nebo nemá řádky):

1. Otevři Build panel: `/build` (stejný účet operátora jako dosud).
2. Pro **každý** target zvlášť (`red`, pak `auth`, pak `events`) v tomto pořadí:
   1. **Stav migrací (…)** → `POST build/migrations/status` — jen čte; žurnál nevytváří.
      Při prázdném žurnálu uvidíš „bez baseline“ a seznam pending souborů.
   2. **Baseline 2025 bez SQL (…)** → `POST build/migrations/baseline` (`target` + `release=2025`) —
      vytvoří `schema_migrations` (pokud chybí) a zapíše marker `2025`.
      **Nespouští dump ani žádné migrační SQL** — data a stávající tabulky nemění.
      Gate před zápisem znovu ověří strukturu (ne data).
   3. **Spusť migrace (…)** → `POST build/migrations/migrate` — aplikuje jen pending soubory
      novější než baseline (rok > 2025 / nepokryté markerem). To už může měnit schéma
      podle těch SQL souborů (záměr vydání).
3. Znovu **Stav migrací** — v „Release baseline markery“ má být `2025`, pending jen to,
   co ještě opravdu zbývá.

**Bezpečnost dat:** samotný baseline je na DB s daty bezpečný (jen žurnál + marker).
**Oprávnění:** stačí per-DB účet z `BuildDbAccountResolver` (CREATE TABLE + INSERT/SELECT na vlastní DB).

## Kam a jak

- DB auth (`single_login`) → `migrations/auth/`, DB events → `migrations/events/`.
- Název: `YYYYMMDDHHMMSS_<kod>_<popis>.sql`, např. `20261020120000_d1_create_lottery.sql`.
  Kód balíku v názvu spojuje migraci se zadáním.
- Jedna logická změna = jeden soubor. Soubor, který už běžel na produkci, se nemění; oprava = nová migrace.
  Migraci, která na produkci ještě neproběhla, lze po dohodě opravit přímo (tak se opravila Z4, #39).

## Kompatibilita MySQL + MariaDB

Produkce (hosting) běží na MariaDB, vývoj na MySQL 8. Každý skript musí projít na obou.

- Nepoužívat: `ADD COLUMN IF NOT EXISTS`, `DROP COLUMN IF EXISTS`, `DROP FOREIGN KEY IF EXISTS`,
  `DROP INDEX IF EXISTS` (jen MariaDB); `CREATE ... IF NOT EXISTS` u indexů; funkční indexy; `CHECK` s chováním lišícím se mezi verzemi;
  JSON funkce mimo společnou podmnožinu.
- Bez pevného jména databáze v SQL (`ALTER TABLE events.login` ne, `ALTER TABLE login` ano) —
  runner je připojený k cílové DB a na hostingu se databáze jmenují jinak.
- Nové tabulky: `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci`.
- Sloupce s přihlašovacím jménem: `VARCHAR(100)` jako `login.login_name` v DB events, stejná znaková sada jako `login`.
- **InnoDB index ≤ 767 B** bez large_prefix (MySQL 5.6 Antelope/COMPACT i starší MariaDB): `VARCHAR(n)` v `utf8mb4`
  počítá `4×n` bajtů. Složený index s dlouhým utf8mb4 textem zkraťte prefixem (`col(190)`) nebo `ascii`/`utf8mb3`.
  Unit test `MigrationInnoDbIndexBudgetTest` hlídá `migrations/**/*.sql`.
- **Změna sloupce, na který vedou cizí klíče:** nejdřív cizí klíče zrušit, pak sloupec změnit, pak klíče znovu založit.
  MariaDB změnu odmítne i při `SET FOREIGN_KEY_CHECKS = 0` (chyba 1833), MySQL 8 ji projde — proto vždy testovat i na MariaDB.

## Omezení runneru

`PdoSqlExecutor` dělí skript podle `;` a odstraňuje komentáře `--` a `/* */`. Proto:

- žádné uložené procedury, triggery ani `DELIMITER`,
- žádný `;` ani `--` uvnitř řetězců,
- DDL v MySQL/MariaDB dělá implicitní commit — skript, který spadne v půlce, nechá DB v mezistavu.
  Proto malé soubory, příkazy seřazené tak, aby šly po opravě dokončit, a otestované na kopii produkční struktury.

## Postup v balíku

1. Migraci ověřit na DB obnovené z dumpu (`docker/migrations/{site}/dumps/`, viz `docs/migrace-db-docker.md`) na MySQL 8 i MariaDB:
   baseline 2025 → spustit migrace → aplikace funguje. Pro změny, které na hostingu ještě neproběhly, vrátit DB do stavu hostingu.
2. V PR uvést seznam migrací a jejich dopad na data.
3. Kód musí fungovat i před spuštěním migrace na produkci, pokud je funkce vypnutá přepínačem
   (nejdřív přidávat, až později odebírat).
4. Při vydání: zálohovat DB → `/build` na produkci → spustit migrace → zapnout přepínač.

## Baseline structure gate

Před prvním zápisem do `schema_migrations` (virgin DB) `BaselineStructureGate` porovná live strukturu
s baseline dumpem 2025: tabulky (sloupce, indexy, FK, engine/charset) a **views**.

U views se porovnává jen sémantika hlavního `SELECT` (odřízne CREATE/ALGORITHM/DEFINER/SQL SECURITY
i `VIEW [schema.]jméno AS`). Fingerprint sjednocuje backticks, whitespace/case mimo řetězce,
3dílné identifikátory, kvalifikaci aktuální DB a redundantní závorky
(MySQL často `(count(x) - 1)` / `on((a = b))`, MariaDB bez nich; live typicky
`information_schema.VIEWS.VIEW_DEFINITION`, umí i SHOW CREATE).
Z mysqldump bere parser **poslední** definici view (ne stub `SELECT 1 AS …` uvnitř versioned komentářů).
Triggery / procedury / funkce / events gate neporovnává (v baseline dumpách VP se nepoužívají;
runner je stejně neumí kvůli `DELIMITER`).

## Dumpy a import

- Dumpy ve stavu **baseline** (31. 10. 2026, po migracích lokálně v Dockeru) má Petr ve složce `Veletrh prace\sql\dumps baseline\`
  (`najdisi.sql`, `single_login.sql`, `events.sql`). Obsahují osobní údaje — **do repa nepatří**.
  Anonymizované dumpy z aktuální produkce (před migrací) jsou úkol Z10 (#58).
- Dumpy nemají `SET NAMES`; tabulky mají znakovou sadu definovanou správně. Klient MariaDB má výchozí `latin1`,
  takže import padá na „Data too long“ (čeština). Řešení: importovat s `--default-character-set=utf8mb4`,
  nebo na začátek dumpu přidat `SET NAMES utf8mb4;`. Klient MySQL 8 má výchozí `utf8mb4`, proto tam import projde.
  Baseline dumpy mají u views záměrně bez `DEFINER` (`SQL SECURITY INVOKER`) kvůli importu — gate to
  při porovnání s live DB (kde DEFINER zůstat může) nehlásí jako rozdíl.

## Stav žurnálů v dumpech baseline (31. 10. 2026)

| DB | Žurnál | Čeká |
|---|---|---|
| events | `2025`, `20260104000003_alter_login_pro_synchro` | — (na hostingu čeká `alter_login_pro_synchro`, opraveno v PR #57) |
| najdisi (red) | `2025`, `20260101000013` … `16` | `20260101000017_drop_pomocne_tabulky` |
| single_login (auth) | prázdný (žádná změna zatím neproběhla) | — |
