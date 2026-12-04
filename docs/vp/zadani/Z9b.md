# Z9b Docker do složky `docker/`, baseline SQL k migracím, konec `.env` v aplikaci

- **Větev roadmapy:** Z Základ (viz [ROADMAP.md](../ROADMAP.md))
- **Issue:** #219 (souvisí #92, #55 Z9)
- **Řešitel:** Claude
- **Stav zadání:** návrh (4. 12. 2026)

## Cíl

Kořen repozitáře obsahuje jen web. Vše pro Docker je ve složce `docker/` (spouští se `cd docker && docker compose up -d`),
na server se `docker/` nenahrává. Aplikace nečte `.env`.

## Rozsah

- Patří sem:
  - přesun `docker-compose.yml`, `docker-compose.mysql.yml`, `docker-compose.php83.yml`, `docker-compose.mail-test.yml`
    do `docker/` a úprava relativních cest (`./` → `../`, `./docker/…` → `./…`),
  - `name: web` na začátku compose souborů – název projektu Dockeru se jinak odvodí ze složky (`docker`) a vznikly by
    nové kontejnery a **nový svazek s daty DB** (lokální DB by vypadaly prázdné),
  - `.env.docker.example` → `docker/.env.example`; `.env` vývojáře se přesouvá do `docker/.env` (popsat v DOCKER.md),
  - baseline SQL `docker/migrations/najdisi/baseline/2025/` → `migrations/baseline/najdisi/2025/` (používá ji Build panel
    i na serveru: `BaselineDumpPaths`, `BaselineStructureGate`, `DatabaseRebuilder`, text v `MigrationControler`,
    `scripts/db-rebuild.php`, `scripts/prepare-baseline-dumps.php`, testy `BaselineDumpStructureParserTest`, `SiteMigrationLayoutTest`);
    `docker/migrations/najdisi/init` (init MySQL kontejneru) a `dumps` zůstávají v `docker/`,
  - `PublicBaseUrl`: zrušit vlastní načítání `.env` (`loadDotEnv()`, `$fileEnv`, TODO #92) – jen `getenv` / `$_SERVER` / `$_ENV`;
    Docker předává proměnné přes `environment:` v compose (beze změny), WAMP přes `SetEnv` ve vhostu (popsat v SETUP.md),
  - vyloučení `docker/` z nahrávání na server:
    - VYDANI.md: seznam složek a souborů, které se nahrávají (ostatní ne),
    - NetBeans: Vlastnosti projektu → Ignored Folders (`nbproject/project.properties` je v gitu) – **ověřit**, že NetBeans
      ignorované složky při nahrávání přes FTP opravdu přeskakuje; pokud ne, platí jen seznam ve VYDANI.md,
  - úprava odkazů: `docs/vp/DOCKER.md`, `DOCKER-WINDOWS.md`, `SETUP.md`, `ROADMAP.md`, `VYDANI.md`, `rebuild-na-mariadb-stacku.md`,
    `docs/migrace-db-docker.md`, `docs/vp/testy/` (A1-A2, D1-D1c, E2E-PLAN, N1), `docs/vp/zadani/Z14.md`, `migrations/README.md`,
    `docker/migrations/README.md`, `docker/certs/README.md`, `docker/recreate-web.ps1`, `docker/databases v dockeru.txt`,
    `.vscode/tasks.json`, `tests/e2e/fixture/prepare.sh`, `.gitignore`.
- Nepatří sem: `.htaccess` (Z16), přístupy k DB (Z9a), změny obsahu kontejnerů (PHP, Apache, MySQL).

## Závislosti

Nic. Koordinovat s testery: po sloučení se Docker spouští z `docker/` a `.env` se přesouvá.

## Databáze

Bez změn. Lokální data Dockeru zůstanou díky `name: web` (ověřit na stávající instalaci před sloučením).

## Rozhraní

- Spuštění: `cd docker` → `docker compose up -d` (případně `-f docker-compose.mysql.yml` atd.).
- Z kořene repozitáře: `docker compose -f docker/docker-compose.yml up -d` (cesty i `.env` se berou ze složky compose souboru).
- Build panel: „Baseline 2025“ čte `migrations/baseline/najdisi/2025/*.sql`.

## Přepínač

Není (vývojové prostředí a umístění souborů).

## Akceptační kritéria

1. V kořeni repozitáře nejsou `docker-compose*.yml` ani `.env*`.
2. Stávající instalace Dockeru po `git pull`, přesunu `.env` do `docker/` a `cd docker && docker compose up -d` naběhne
   se stejnými kontejnery a daty (DB, e-maily ve smtp4dev).
3. Build panel na Dockeru i na testovací doméně najde baseline v `migrations/baseline/…`.
4. `PublicBaseUrl` neparsuje žádný soubor; QR / PDF / e-maily v Dockeru mají správnou adresu.
5. Ve VYDANI.md je seznam nahrávaných složek a `docker/` v něm není.
6. Žádný dokument ani skript neodkazuje na `docker-compose*.yml` v kořeni ani na `.env` v kořeni.

## Testy

- Unit: `SiteMigrationLayoutTest`, `BaselineDumpStructureParserTest` s novou cestou; `PublicBaseUrl` bez `.env`.
- Ruční: Docker – čistá instalace i stávající (data zůstanou), Build panel „Baseline 2025“, e2e `tests/e2e/fixture/prepare.sh`.

## Stav a další krok

Návrh zadání (4. 12. 2026), čeká na schválení Petrem.

## Otevřené otázky

- Cílové místo baseline: `migrations/baseline/najdisi/2025/` (navrhuji) nebo `migrations/najdisi/baseline/2025/`?
- Přesunout s Dockerem i další složky jen pro vývoj (`_selenium`, `__hosting`, `htaccss priklady`, `~~piskoviste`, `~todo`)?
  Navrhuji samostatný úklid kořene (#163 je úklid šablon, toto je jiný rozsah).
