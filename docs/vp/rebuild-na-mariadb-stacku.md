# Rebuild na plném Docker stacku (MariaDB) — opakovatelný návod

Platí po merge #216 do `master` a po sloučení `master` → `master-vp`.  
Jeden stack: `docker-compose.yml` → Apache + PHP 8.4 + **MariaDB 11.4** + smtp4dev.  
Samostatný `docker-compose.migrations.yml` / kontejner `mysql-migrations` už nepoužívej.

`{site}` = `strtolower(ActiveSite)`, výchozí `najdisi`. Lokální jména DB z konfigurace site: typicky `najdisi`, `single_login`, `events`.

---

## A. Jednorázově na každém stroji (po merge / pull)

### 1. Aktualizuj kód

Na větvi `master-vp` (nebo větvi, kde už je merge hotový):

```powershell
cd C:\Apacheroot\web   # nebo tvoje cesta
git pull origin master-vp
```

Ověř, že v kořeni **není** `docker-compose.migrations.yml` a že existuje `docker/migrations/najdisi/`.

### 2. Odstraň starý MySQL migrations kontejner

V Docker Desktop smaž kontejner `grafia-web-mysql-migrations` (Stop → Delete), nebo v PowerShellu z kořene repo:

```powershell
docker rm -f grafia-web-mysql-migrations
```

Volume `grafia_web_mysql_migrations_data` můžeš smazat v Docker Desktop → Volumes (už se nepoužívá).  
**Nemaž** volume `grafia_web_db_data`, pokud chceš zachovat data plného stacku — viz bod 3.

### 3. Rozhodni: čistý start DB, nebo jen restart webu

| Situace | Co udělat |
|---------|-----------|
| Poprvé po #216 / starý init mount byl špatně / chceš jistotu prázdných DB | **Reset volume** (smaže data v Docker DB) |
| DB už máš v pořádku, jen kód | `docker compose up -d --build` bez `-v` |

**Čistý start (doporučeno při prvním průchodu rebuildem na stroji):**

```powershell
docker compose down -v
docker compose up -d --build
```

`-v` smaže named volume MariaDB. Při prvním startu MariaDB spustí SQL z  
`docker/migrations/najdisi/init/` (vytvoří DB + uživatele).  
To **není** ještě import baseline ani migrace — jen prázdné schéma účtů.

Počkej, až `db` je healthy:

```powershell
docker compose ps
```

### 4. Composer (pokud ještě není)

Když je do kontejneru namountovaná (= namapovaná) lokální složka projektu, se kterou se pracuje v IDE (např. NetBeans), **Composer v Dockeru není potřeba**. `composer install` a `composer update` dělá vývojář v NetBeans; adresář `vendor/` je v kontejneru vidět hned, protože je součástí namountovaného projektu.

Ve stacku MariaDB je právě tento případ: služba `web` (Compose projekt `grafia-web`, kontejner `grafia-web-apache`) má namountovaný kořen repa (`./` → `/var/www/html`). Composer do obrazu ani do kontejneru nedávejte a nespouštějte `docker compose exec web composer install`.

### 5. Aktivní site

Lokálně (necommittovat): `app/Site/active-site.php` → `return 'NajdiSi';`.

---

## B. Opakovatelný Rebuild (jádro procesu)

**Rebuild** = pro každou cílovou DB (`red`→lokální `najdisi`, `auth`→`single_login`, `events`→`events`):

1. **drop** všech tabulek v dané DB  
2. **import** sanitizovaného baseline dumpu `docker/migrations/{site}/baseline/2025/{localDb}.sql`  
3. zápis **baseline žurnálu** do `schema_migrations` (stav „baseline 2025 už aplikován“)  
4. **migrate** všech pending souborů z `migrations/{red|auth|events}/`

CLI to dělá najednou. Neprováděj na produkčním hostu bez `--force-prod`.

### Předpoklady

- Běží `web` + `db` (`docker compose up -d`).
- Existují soubory baseline, např.:
  - `docker/migrations/najdisi/baseline/2025/najdisi.sql`
  - `docker/migrations/najdisi/baseline/2025/single_login.sql`
  - `docker/migrations/najdisi/baseline/2025/events.sql`
- PHP v kontejneru čte stejnou konfiguraci DB jako web (`db` hostname v Docker síti).

### Příkazy

```powershell
# Destruktivní rebuild všech tří DB
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --target=all --yes

# Jen jedna DB (např. events)
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --target=events --yes

# Kontrola: žurnál vs soubory migrací (ahead/behind)
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --drift-check
```

`--site=NajdiSi` přepne ActiveSite v CLI (jinak bere `active-site.php`).  
`--yes` je povinné u destruktivního rebuildu.  
`--migrate` (jen pending, bez drop) zůstává z `master-vp` — použij, když baseline už máš a chceš jen dohnat migrace:

```powershell
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --migrate --target=all
```

### Co očekávat na výstupu

Pro každý target řádky typu DB, Dump, Dropped tables, Baseline, Migrated, Pending after.  
`Pending after: (ok)` = hotovo.  
Chyba při importu často = špatný dump, DEFINER, collations — baseline má projít přes `prepare-baseline-dumps.php`.

### Ověření v DB

```powershell
docker compose exec db mariadb -uroot -proot -e "SHOW DATABASES;"
docker compose exec db mariadb -uroot -proot najdisi -e "SHOW TABLES;"
docker compose exec db mariadb -uroot -proot najdisi -e "SELECT * FROM schema_migrations ORDER BY version;"
```

Totéž pro `single_login` a `events`.

Web: `https://localhost/` (nebo `WEB_PUBLIC_HOST`), panel `/build` pro stav migrací.

---

## C. Nové dumpy z produkce → baseline → rebuild (nasazení / refresh dat)

Až na produkci uděláš nové dumpy (struktura = baseline 2025, data nová):

### 1. Produkce (krátký výpadek dle vašeho plánu)

1. Zastav provoz / zapiš údržbu.  
2. Dump každé relevantní DB nástrojem hostingu (nebo `mysqldump`/`mariadb-dump`).  
3. Stáhni `.sql` na vývojový stroj.

### 2. Vlož raw dumpy

```text
docker/migrations/najdisi/dumps/najdisi.sql
docker/migrations/najdisi/dumps/single_login.sql
docker/migrations/najdisi/dumps/events.sql
```

Jména **musí** sedět s lokálními DB z konfigurace site.  
Složka `dumps/` je v gitignore — v projektu jde o `docker/migrations/najdisi/dumps` (site NajdiSi). Necommituj osobní data.

### 3. Připrav baseline (sanitize)

```powershell
docker compose exec web php scripts/prepare-baseline-dumps.php --site=NajdiSi
```

Výstup přepíše / vytvoří soubory v `docker/migrations/najdisi/baseline/2025/`.  
Sanitizer mimo jiné odstraní problematické collations / DEFINER / MariaDB sandbox direktivy.

Commit baseline **jen** když jde o týmově schválenou regeneraci (ne osobní produkční data s PII, pokud to politika zakazuje — u VP baseline s daty už v historii je; řiď se domluvou).

### 4. Rebuild na Dockeru

Stejně jako sekce B (`--target=all --yes`), ideálně po čistém volume, pokud chceš jistotu:

```powershell
docker compose down -v
docker compose up -d
```

Až je `db` healthy (`docker compose ps`), zkopíruj druhý blok:

```powershell
# počkej na healthy db
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --target=all --yes
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --drift-check
```

### 5. Export z Docker DB → import na produkci

1. Z Dockeru vyexportuj už **migrované** DB (`mariadb-dump` z kontejneru `db`).  
2. Na produkci import administrací hostingu.  
3. Spusť produkci.

Rebuild **neběží na produkci** — běží lokálně v Dockeru; na produkci jde hotový stav.

---

## D. Jiný site než NajdiSi

1. `active-site.php` / `--site=Grafia` (atd.).  
2. Složka `docker/migrations/{site}/` se stejnou strukturou (`init`, `dumps`, `baseline/2025`).  
3. Jména `*.sql` = lokální DB z konfigurace **té** site.  
4. Init mount v `docker-compose.yml` je teď navázaný na `najdisi/init` — pro jiný site buď dočasně uprav mount, nebo DB/účty založ ručně přes `grant-*.sql` / SQL konzoli. (Rozšíření compose na dynamický site = budoucí úprava.)

---

## E. Více strojů (tým)

Na každém PC:

1. Stejná větev s mergem (`git pull`).  
2. Smazat orphan `mysql-migrations`, pokud zůstal.  
3. Jednou `docker compose down -v && docker compose up -d --build` (nebo aspoň `--build web`, když se měnil image).  
4. Baseline soubory bere z gitu (`baseline/2025/`). Raw `dumps/` si každý drží lokálně.  
5. Stejný příkaz rebuildu (sekce B).

Konflikt portu 3306 = lokální MySQL/WAMP, ne druhý migrations kontejner. Zastav MySQL Notifier / změň port v `.env`.

---

## F. Rychlá kontrolní karta

```text
[ ] git pull (master-vp s #216)
[ ] smazán grafia-web-mysql-migrations
[ ] docker compose up -d (--build; -v jen při resetu DB)
[ ] db healthy, SHOW DATABASES → najdisi, single_login, events
[ ] baseline/*.sql na místě (nebo prepare-baseline-dumps z dumps/)
[ ] db-rebuild.php --site=NajdiSi --target=all --yes
[ ] --drift-check OK
[ ] web /build odpovídá očekávání
```

Podrobnosti: [docker/migrations/README.md](../../docker/migrations/README.md), [migrace-db-docker.md](../migrace-db-docker.md), [DOCKER-WINDOWS.md](DOCKER-WINDOWS.md).
