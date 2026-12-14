# Verzované SQL migrace

Inkrementální změny MySQL schématu pro cíle **red**, **auth** a **events**.

## Konvence

| Typ | Formát | Příklad |
|-----|--------|---------|
| Release baseline | `YYYY` | `2025` (produkční výchozí) |
| Soubor | `{YYYYMMDDHHMMSS}_{slug}.sql` | `20260101000015_alter_menu_item_pretty_uri` |

- SQL **bez** schema kvalifikátorů (`events.table` / `` `events`.`table` ``); connection z site config vybere cílovou DB. Target = složka `red/` | `auth/` | `events/`.
- Žurnál: tabulka `schema_migrations` **v cílové DB** (stav per DB instance, ne per app server).
- Baseline `2025` pokryje soubory s rokem ≤ 2025; novější zůstanou pending.
- Spuštění: Build panel (`/build`) — Stav → Baseline 2025 bez SQL → Spusť migrace (per target).
  Hosting s existující DB: viz `docs/vp/MIGRACE.md` § „První baseline na hostingu“.
- Rebuild bez UI: `php scripts/db-rebuild.php --target=all --yes` (baseline dumpy per site, viz níže).
- Drift: `php scripts/db-rebuild.php --drift-check` (dev warn / prod error v HTTP middleware; bez auto-drop).

## Cíle

| Adresář | Databáze (site config) | Poznámka |
|---------|------------------------|----------|
| `red/` | `ConfigurationRed::dbUpgrade()` | počáteční sada z AlterRedDatabase |
| `auth/` | `ConfigurationAuth::dbOld()` | **od teď** — bez dohánění historie |
| `events/` | `ConfigurationEvents::dbEvents()` | alter (`2024*`) + company_version/info (`2025*` — už v prod / SqlSources baseline 09–10); pending: `alter_login_pro_synchro` (`2026*`) |

## Site-specific dumps / baseline / init

Verzované migrace výše zůstávají **globální** (`migrations/{red,auth,events}/`).

Site-specific (dumps, baseline, grant, init) žijí pod:

```text
docker/migrations/{site}/
  dumps/                 # raw prod dumpy (gitignore) — jména = lokální DB
  baseline/2025/         # commitnuté sanitizované baseline dumpy
  init/                  # docker-entrypoint CREATE DATABASE + users
  grant-auth-events.sql  # obnova účtů na běžícím volume
```

`{site}` = `strtolower` hodnoty z `app/Site/active-site.php` (např. `NajdiSi` → `najdisi`).

Soubory dumps/baseline = **lokální (non-prod) DB jména** z konfigurace site, ne `red|auth|events`:

| Target | NajdiSi (local) soubor |
|--------|-------------------------|
| red | `najdisi.sql` |
| auth | `single_login.sql` |
| events | `events.sql` |

CLI volí site přes `ActiveSite` (`active-site.php`) nebo `--site=NajdiSi`.

```bash
php scripts/prepare-baseline-dumps.php [--site=NajdiSi]
php scripts/db-rebuild.php --target=all --yes [--site=NajdiSi]
```

## Opakovatelný postup: prod → baseline → rebuild → import zpět

Funguje pro více sites (každá má vlastní `docker/migrations/{site}/`).

1. **Test deploy nejdřív** (staging / lokál) — ověřit rebuild + migrate před produkcí.
2. **Zastavit produkční app** (maintenance), která zapisuje do DB.
3. **Dump** produkčních DB (red / auth / events instance dané site).
4. Uložit raw dumpy do `docker/migrations/{site}/dumps/` pod **lokálními** jmény souborů
   (`najdisi.sql`, `single_login.sql`, `events.sql` pro NajdiSi) — citlivá data necommitujte.
5. Lokálně (Docker MariaDB stack): `php scripts/prepare-baseline-dumps.php --site=…`
   → vznikne / aktualizuje `docker/migrations/{site}/baseline/2025/*.sql`.
6. `docker compose exec web php scripts/db-rebuild.php --site=… --target=all --yes`
   → drop → import baseline → žurnál `2025` → pending migrace větve.
7. Ověřit (`--drift-check`, Build panel `/build`, smoke test).
8. **Import** připravených DB (nebo jen schema+žurnál podle politiky) do produkce
   přes DB admin nástroj (Workbench / phpMyAdmin / …).
9. **Spustit produkční app**.

**Lokální ověření (plný Docker stack MariaDB + Build panel + self-hosted worker):**  
viz [`docs/migrace-db-docker.md`](../docs/migrace-db-docker.md) a [`docker/migrations/README.md`](../docker/migrations/README.md).

Historické `SqlSources/` zůstávají archivem.

Strategický plán projektu: Agent Store `docs/migrace-db.md`.
