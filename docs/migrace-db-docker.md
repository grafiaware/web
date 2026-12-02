# Lokální Docker (MariaDB stack) pro migrace a rebuild DB

Cíl: ověřit verzované migrace (`migrations/`), CLI rebuild (`scripts/db-rebuild.php`) a Build panel (`/build`) přímo na **jednom společném Docker stacku** ([`docker-compose.yml`](../docker-compose.yml): Apache + PHP 8.4 + **MariaDB 11.4** + smtp4dev), bez přepínání kontejnerů a bez konfliktu portu `3306`.

Související soubory v repo:

| Soubor | Účel |
|--------|------|
| `docker-compose.yml` | Jednotný plný stack (`web`, `db` MariaDB 11.4, `mail`, volitelně `playwright`) |
| `docker-compose.mysql.yml` | Volitelný override DB na MySQL 8 (pro jednorázovou kontrolu kompatibility) |
| `docker/migrations/README.md` | Rychlý přehled `docker/migrations/` a rebuildu |
| `docker/migrations/{site}/init/` | SQL při prvním vytvoření volume (DB + účty); compose default = `najdisi/init` |
| `docker/migrations/{site}/grant-auth-events.sql` | Obnova účtů na **už běžícím** volume (bez `down -v`) |
| `docker/migrations/{site}/dumps/` | Raw prod dumpy (gitignore); jména = lokální DB (`najdisi.sql`, …) |
| `docker/migrations/{site}/baseline/2025/` | Commitnuté baseline dumpy 2025 pro rebuild CLI |
| `scripts/db-rebuild.php` | CLI rebuild (bez UI loginu): drop → baseline dump → žurnál 2025 → migrate |
| `migrations/` | Verzované SQL migrace (MySQL i MariaDB) |
| Agent Store plán | `docs/migrace-db.md` (mimo repo) — strategie baseline / multi-instance |

---

## 1. Jeden stack (už žádný oddělený MySQL migrations kontejner)

Dříve existoval samostatný `docker-compose.migrations.yml` (`mysql:8.0`), který kolidoval na portu `3306` s plným stackem. Ten je zrušený — migrace i rebuild běží nad stejnou databází **`db` (MariaDB 11.4, kontejner `grafia-web-db`)** jako aplikace.

- **Celý stack** (doporučeno): `docker compose up -d` — spustí `web`, `db`, `mail`. Uvnitř kontejneru `web` přesměruje `socat` `127.0.0.1:3306` na `db:3306`, a port `3306` je zároveň vystavený na hosta (`127.0.0.1:3306`), takže `Configuration*.php` fungují beze změny jak z kontejneru `web`, tak z hostitelského PHP/klienta.
- **Jen DB bez webu/mailu** (např. s lokálním PHP na hostu): `docker compose up -d db` — používá stejnou službu, stejný volume `grafia_web_db_data` i stejné init SQL (`docker/migrations/najdisi/init`).

**`sql_mode`:** compose vypíná `ONLY_FULL_GROUP_BY` (legacy Hierarchy SQL). Kontrola:

```bash
docker compose exec db mariadb -uroot -proot -e "SELECT @@sql_mode;"
```

Očekávejte mode **bez** `ONLY_FULL_GROUP_BY`. Detaily: Agent Store `docs/mysql-only-full-group-by.md`.

**Charset:** server + init DB = **`utf8mb4` / `utf8mb4_unicode_ci`** (ne legacy `utf8` = utf8mb3). Compose má i `--character-set-client-handshake=FALSE`, aby CLI import bez explicitního charsetu nepadl na latin1. Po změně `command` v compose stačí `docker compose up -d`; init SQL se znovu nespustí, dokud neuděláte `down -v`.

```bash
docker compose exec db mariadb -uroot -proot -e "SHOW VARIABLES WHERE Variable_name IN ('character_set_server','collation_server');"
```

**PES/PDO:** `OptionsProviderMysql` při connect volá `SET NAMES {charset} COLLATE {collation}` z site config (`red.db.charset` atd.). NajdiSi má `utf8` / `utf8_general_ci` — **ne** latin1. Čeština (BMP) s `SET NAMES utf8` funguje, pokud data v DB nejsou poškozená. DSN charset neobsahuje.

**Ověření proti MySQL 8 (volitelné):** migrace musí projít na MariaDB i MySQL 8. Výjimečně můžete stack přepnout na MySQL 8 přes override (`docker-compose.mysql.yml`). Protože datové soubory MariaDB 11.4 a MySQL 8 nejsou kompatibilní, je před přepnutím nutný čistý volume (`down -v`):

```bash
docker compose down -v
DB_IMAGE=mysql:8.0 docker compose -f docker-compose.yml -f docker-compose.mysql.yml up -d
# návrat zpět na MariaDB 11.4:
docker compose down -v
docker compose up -d
```

> Pokud už na hostu na portu **3306** běží jiná lokální MySQL (např. MySQL Notifier / XAMPP), zastavte ji před `docker compose up -d`, nebo změňte `DB_PORT` v `.env`.

---

## 2. Co spustit jako první (vývojář)

1. Nainstalujte a spusťte **Docker Desktop** (nebo ekvivalent s `docker compose`).
2. V kořeni repo spusťte stack (plný návod pro Windows/HTTPS: `docs/vp/DOCKER-WINDOWS.md`):

```bash
docker compose up -d --build
```

3. Počkejte na healthy stav služby `db`:

```bash
docker compose ps
```

4. Ověřte databáze — **jeden řádek** (funguje v bash i PowerShell):

```bash
docker compose exec db mariadb -uroot -proot -e "SHOW DATABASES;"
```

Měli byste vidět mimo jiné `najdisi`, `single_login`, `events`.

> **Pokračování řádku:** v bash je to `\`, v PowerShell **backtick** `` ` ``. Preferujte jednořádkové příkazy.

5. Prohlížeč: `http://localhost/` (nebo HTTPS podle `docs/vp/DOCKER.md`), `active-site.php` lokálně nastaveno na `NajdiSi` (necommittovat).

Heslo root v kontejneru: `root` / `root` (jen pro lokál, ne pro produkci).

Zastavení / kompletní smazání dat volume:

```bash
docker compose down      # kontejnery pryč, data DB zůstanou
docker compose down -v   # i volume = čistý start včetně init SQL
```

---

## 3. Prod dump → local

Typický scénář migrací: **schema (a data) z produkční verze na vývoj**.

1. Z produkce (nebo anonymizovaného stagingu) exportujte dump cílové DB (`najdisi` / `single_login` / `events` — podle toho, co testujete).
2. Soubor uložte do `docker/migrations/najdisi/dumps/` (nebo `{site}/dumps/`) (do gitu nedávejte osobní údaje).
3. Import do běžícího kontejneru `grafia-web-db` (příklad red DB `najdisi`). Dumpy z editoru/produkce jsou typicky **UTF-8**.

**Na Windows nepoužívejte** `Get-Content … | docker compose … mariadb` — PowerShell pipe překóduje bajty a diakritika skončí v DB jako `?` (`HEX` = `3F`). Reconnect / `SET NAMES` to neopraví → `down -v` a znovu import.

**Doporučené cesty (utf8mb4):**

| Způsob | Poznámka |
|--------|----------|
| **MySQL Workbench / DBeaver** | Server `127.0.0.1:3306`, import dumpu, connection/default charset **utf8mb4** |
| **`docker cp` + mariadb** | Bajty 1:1, bez PowerShell pipe (blok níže) |
| bash / Git Bash / WSL | Redirect `< soubor.sql` je v pořádku |

```powershell
# PowerShell: import UTF-8 dumpu + grant (bez Get-Content)
$Dump = "docker/migrations/najdisi/dumps/najdisi.sql"
$Db = "najdisi"
$C = "grafia-web-db"

docker compose up -d db
docker cp $Dump "${C}:/tmp/import.sql"
docker compose exec -T db sh -c "mariadb -uroot -proot --default-character-set=utf8mb4 $Db < /tmp/import.sql"
docker compose exec -T db rm -f /tmp/import.sql

docker cp docker/migrations/najdisi/grant-auth-events.sql "${C}:/tmp/grant.sql"
docker compose exec -T db sh -c "mariadb -uroot -proot --default-character-set=utf8mb4 < /tmp/grant.sql"
docker compose exec -T db rm -f /tmp/grant.sql

# Ověření diakritiky
docker compose exec -T db mariadb -uroot -proot --default-character-set=utf8mb4 $Db -e "SELECT id, title, HEX(title) AS hx, CHAR_LENGTH(title) AS chars, LENGTH(title) AS bytes FROM menu_item WHERE title LIKE '%?%' OR title REGEXP '[ÁČĎÉĚÍŇÓŘŠŤÚŮÝŽáčďéěíňóřšťúůýž]' LIMIT 20;"
```

```bash
# bash / Git Bash / WSL
docker compose exec -T db \
  mariadb -uroot -proot --default-character-set=utf8mb4 najdisi \
  < docker/migrations/najdisi/dumps/najdisi.sql
docker compose exec -T db \
  mariadb -uroot -proot --default-character-set=utf8mb4 \
  < docker/migrations/najdisi/grant-auth-events.sql
```

Poškozená data (`?` v UI, `3F` v HEX): `docker compose down -v`, `docker compose up -d`, znovu Workbench nebo blok výše.

> Okrajově: kdyby dump opravdu byl Windows-1250 (vzácné u dnešních exportů), nejdřív ho v editoru uložte jako UTF-8, pak importujte stejně.

4. Po importu je žurnál `schema_migrations` buď už v dumpu, nebo chybí → **Baseline 2025** (viz níže).

5. Grant účty jsou v kroku 3 (dump nepřinese produkční uživatele; `/build` potřebuje auth i events). Init (`docker/migrations/najdisi/init/`) běží jen při prvním volume — proto grant skript (nemusíte `down -v`, pokud data necháte).

### Lokální účty (NajdiSi, non-prod)

| Účet | Heslo | DB | Odkud v kódu |
|------|-------|-----|--------------|
| `na_everyone` / `na_auth` / `na_admin` | stejně jako jméno | `najdisi` | `ConfigurationRed` |
| `na_upgrader` | `na_upgrader` | všechny + CREATE/DROP | `ConfigurationBuild` |
| `single_login` | `single_login` | `single_login` | `ConfigurationAuth::login()` |
| `events_everyone` | `events_everyone` | `events` | `EventsModelContainerConfigurator` |

Chybí-li `events_everyone`, web po přihlášení (SUPERVISOR → /build) padá na `Access denied … @'172.x.x.x'`.

---

## 4. Baseline 2025 a migrate

Konvence (viz také `migrations/README.md`):

- **Release baseline** v žurnálu: rok `YYYY`, produkční výchozí **`2025`** (ne `2025.x`, ne timestamp souboru).
- Souborové migrace: `migrations/{red|auth|events}/YYYYMMDDHHMMSS_slug.sql`.
- Marker `2025` znamená: „schema odpovídá roční verzi 2025“ — soubory s rokem ≤ 2025 se považují za pokryté; novější (2026…) zůstanou **pending**.

### V Build panelu (`/build`)

1. Otevřete Build panel lokální aplikace (`GET /build`).
2. Sekce **Migrace databází**:
   - **Stav migrací (red|auth|events)** — co je v žurnálu, co je pending.
   - **Baseline 2025 bez SQL** — zapíše marker `2025` do `schema_migrations` **té připojené DB**, nespouští ALTER.
   - **Spusť migrace** — vykoná pending SQL soubory a zapíše jejich verze.

Po baseline 2025 na DB s produkčním schema typicky zbývají jen migrace z roku 2026+ (pokud v repo jsou).
U **events** jsou historické `alter26` (včetně `CREATE company_version`) očíslované jako `2025*`, protože je produkční dump už obsahuje — po Baseline 2025 tedy **ne**zůstanou pending.

Auth: verzujeme **od teď** — na „schema jak je“ stačí Baseline 2025 bez historických skriptů.

---

## 5. Multi-server a žurnál per DB

Žurnál žije **uvnitř databáze** (`schema_migrations`), ne na app serveru.

- Více app serverů → **jedna** DB = jeden žurnál (v pořádku).
- Více kopií DB (prod, váš Docker, kolegův Docker) = **více žurnálů**. Baseline/migrate na každé kopii zvlášť.
- Docker MariaDB u vás je jedna instance; stav se nesdílí s produkcí, dokud neimportujete dump (nebo ručně nenastavíte marker).

Proto status v Build panelu vždy říká stav **právě připojené** DB z site konfigurace.

---

## 6. Cursor self-hosted worker

Cloud Agent v Cursor cloudu **nemá** váš Docker Desktop. Aby agent mohl bez interakce spouštět `docker compose` a (případně) sahat na lokální Build, musí běžet **self-hosted worker na vašem stroji**.

### Co nainstalovat / spustit

1. **Docker Desktop** — musí běžet (ikona Docker aktivní), jinak `docker compose` z agenta selže.
2. **Cursor Agent CLI** — příkaz `agent` (Windows je v pořádku; samotný editor Cursor CLI `agent` do PATH nepřidá).

#### Windows (PowerShell) — když `agent` není v PATH

V **PowerShell** (ne cmd):

```powershell
irm 'https://cursor.com/install?win32=true' | iex
```

Pak **zavřete a otevřete nový terminál** (PATH se načte až v nové session), ověřte a přihlaste se:

```powershell
agent --version
agent login
```

Z kořene repo spusťte worker a **nechte okno otevřené**:

```powershell
cd C:\cesta\k\web
agent worker start --name "web-migrations"
```

> **Known bug (Windows native, CLI 2026.10.01):** `agent worker start` může spadnout na `better-sqlite3` (NODE_MODULE_VERSION **127 vs 137**). Reinstalace CLI typicky nepomůže. Workaround: spusťte worker ve **WSL** (`agent worker start` z linuxové session), nebo ověřujte Compose/Build panel **ručně** bez lokálního workera.

#### macOS / Linux / WSL

```bash
curl https://cursor.com/install -fsS | bash
# nový terminál
agent --version
agent login
cd /cesta/k/web
agent worker start --name "web-migrations"
```

(Na stroji bez prohlížeče: `agent worker start --api-key "$CURSOR_API_KEY" --name "web-migrations"`.)

**Finální příkaz (oficiální Agent CLI):** `agent worker start`  
Alternativa ze stejného CLI: `cursor agent worker start` (ekvivalent).

**Nepoužívejte** `cursor worker start` — to je editor CLI, Cursor se jen otevře a **worker se nespustí** ([forum](https://forum.cursor.com/t/worker-start-does-not-start/173384), [My Machines](https://cursor.com/docs/cloud-agent/self-hosted/my-machines)).

Dokumentace: [Self-Hosted Machines](https://cursor.com/docs/cloud-agent/self-hosted) / [My Machines](https://cursor.com/docs/cloud-agent/self-hosted/my-machines).  
Team pool: `agent worker --pool start` + service account klíč.

### Důležité podmínky

| Podmínka | Proč |
|---------|------|
| Stroj **zapnutý**, worker proces **běží** | Agent posílá tool cally na worker; po uspání notebooku / ukončení terminalu worker zmizí |
| Docker Desktop **běží** | Compose a MariaDB healthcheck |
| Worker startovaný z **repo web** (nebo `--worker-dir`) | Agent vidí stejné soubory / compose |
| Outbound HTTPS | Worker se připojuje ven; inbound porty netřeba |

S tímto setupem může agent např. spustit `docker compose up -d`, zkontrolovat `ps`, případně spustit `docker compose exec -T web php scripts/db-rebuild.php ...`.

---

## 7. Rebuild CLI (baseline 2025 + migrate)

Po přepnutí git větve (nebo když žurnál „předbíhá“ soubory) použijte **CLI**, ne UI login — drop DB/auth často panel `/build` znefunkční.

Baseline dumpy: `docker/migrations/{site}/baseline/2025/{localDb}.sql` (např. `najdisi/najdisi.sql`, `single_login.sql`, `events.sql`)  
(Zdrojové produkční dumpy: gitignore `docker/migrations/{site}/dumps/` se stejnými jmény souborů.)

Skript můžete spustit přímo uvnitř kontejneru `web` (doporučeno — nepotřebuje PHP na hostu, přes `socat` míří na `db:3306`), nebo z hostitelského PHP na `127.0.0.1:3306`:

```bash
# destruktivní: drop všech tabulek targetu → import baseline → žurnál 2025 → migrate pending
docker compose exec web php scripts/db-rebuild.php --target=all --yes
docker compose exec web php scripts/db-rebuild.php --target=red --yes

# explicitní site (když app/Site/active-site.php zatím není NajdiSi)
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --target=all --yes

# jen drift (ahead / behind / ok) — exit 1 při nesouladu
docker compose exec web php scripts/db-rebuild.php --drift-check
```

Guard: při `PES_RUNNING_ON_PRODUCTION_HOST` rebuild **odmítne**, dokud nedáte `--force-prod`.

**Import sanitizace:** `DatabaseRebuilder` před `executeSequence` prožene dump přes `BaselineDumpSanitizer` — strip `--` komentářů (Manipulator dělí podle `;` i uvnitř nich), sandbox direktivy `/*M!999999\- enable the sandbox mode */`, `DEFINER=…`, přepis `SQL SECURITY DEFINER` → `INVOKER`, `utf8mb4_uca1400_ai_ci` → `utf8mb4_unicode_ci`, `GRANT`/`SET DEFAULT ROLE`/`mysql.*`, orphan `@OLD_*` epilogu. Build DBA **nepotřebuje** `SYSTEM_USER` / `SUPER`. App granty (`docker/migrations/{site}/grant-auth-events.sql`) stačí; root jen když zakládáte DB/users.

**Obnova po failed rebuildu** (typicky zbude jen `schema_migrations`, Build ukazuje vše pending): znovu spusťte `docker compose exec web php scripts/db-rebuild.php --target=all --yes` (drop tabulek → čistý baseline → žurnál 2025 → migrate). Není potřeba `down -v`, pokud DB users/granty žijí.

**Drift check (HTTP):** middleware `MigrationDriftMiddleware` (web stack) — read-only, cache ~60 s. Dev: `error_log` + hlavička `X-Migration-Drift`. Prod: hard fail při ahead/behind. **Žádný** auto-drop v request path.

Regenerace commitnutých baseline dumpů z `docker/migrations/{site}/dumps/`:

```bash
docker compose exec web php scripts/prepare-baseline-dumps.php --site=NajdiSi
```

(Header komentáře **nesmí** obsahovat `;` — jinak je `Manipulator::sqlExplode` rozseká na ne-SQL. Skript + sanitizer to hlídají.)

## 8. Rychlá kontrolní sekvence

```text
Docker Desktop zapnutý
  → docker compose up -d
  → docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --target=all --yes
    (nebo ruční import dumpu + /build Baseline 2025 + migrate)
  → http://localhost/  /  /build → Stav migrací
  → docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --drift-check
```

Pro agenta navíc: `agent worker start` (ne `cursor worker start`) v repo + běžící Docker.
