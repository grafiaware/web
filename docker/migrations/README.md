# Docker migrace a baseline dumpy (`docker/migrations/`)

Migrace i CLI rebuild běží nad **jedním společným Docker stackem** z kořenového [`docker-compose.yml`](../../docker-compose.yml) (Apache + PHP 8.4 + **MariaDB 11.4** + smtp4dev).

Samostatný MySQL kontejner pro migrace (`docker-compose.migrations.yml`) je zrušený — není potřeba nic zastavovat ani přepínat kvůli portu `3306`.

## Soubory nejsou v gitu

SQL soubory v `docker/migrations/` (baseline, dumpy, `init/`, `grant-auth-events.sql`) obsahují data a DB účty,
proto nejsou v repozitáři (`.gitignore`). Získáte je mimo git od správce projektu a nakopírujete do struktury níže.
Bez `init/` MariaDB při prvním spuštění nezaloží databáze ani účty, bez `baseline/2025/` nejde rebuild ani tlačítko
„Baseline 2025“ v Build panelu.

## Struktura složky (per site)

```text
docker/migrations/{site}/
  init/                    # SQL při prvním vytvoření volume (DB + účty)
  grant-auth-events.sql    # obnova DB účtů na už běžícím volume
  dumps/                   # raw produkční dumpy (gitignore) — jména = lokální DB
  baseline/2025/           # sanitizované baseline dumpy pro rebuild CLI (mimo git)
```

`{site}` odpovídá `strtolower(ActiveSite)` (výchozí v compose: `najdisi`, soubory `najdisi.sql`, `single_login.sql`, `events.sql`).

## Rebuild a migrace na MariaDB stacku

```bash
# 1) Spustit plný stack (nebo jen DB: docker compose up -d db)
docker compose up -d

# 2) Rebuild (drop tabulek -> import baseline 2025 -> žurnál -> pending migrace)
#    Přidejte --site=NajdiSi, pokud app/Site/active-site.php ukazuje na jinou site.
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --target=all --yes

# 3) Kontrola driftu (žurnál vs soubory v migrations/)
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --drift-check
```

Regenerace baseline dumpů z `docker/migrations/{site}/dumps/`:

```bash
docker compose exec web php scripts/prepare-baseline-dumps.php --site=NajdiSi
```

> Poznámka: Pro jednorázové ověření kompatibility na MySQL 8 lze výjimečně použít override `docker-compose.mysql.yml` (vyžaduje `docker compose down -v`, protože datové soubory MariaDB a MySQL nejsou vzájemně kompatibilní).

Podrobný návod a manuální import dumpů: [`docs/migrace-db-docker.md`](../../docs/migrace-db-docker.md) a [`migrations/README.md`](../../migrations/README.md).  
Opakovatelný rebuild na plném MariaDB stacku: [`docs/vp/rebuild-na-mariadb-stacku.md`](../../docs/vp/rebuild-na-mariadb-stacku.md).
