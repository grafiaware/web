# Baseline dumpy 2025 — site `najdisi`

Společný start schématu (produkční roční verze **2025**) pro rebuild CLI / Docker.
Soubory pojmenované podle **lokálních (non-prod)** DB jmen z NajdiSi config.

| Soubor | Target | Obsah | Zdroj (lokálně, gitignore) |
|--------|--------|-------|----------------------------|
| `najdisi.sql` | red | struktura + **plná CMS data** (+ `DROP TABLE/VIEW IF EXISTS`) | `dumps/najdisi.sql` |
| `single_login.sql` | auth | struktura + seed | `dumps/single_login.sql` |
| `events.sql` | events | struktura + seed | `dumps/events.sql` |

## Pravidla

- **Bez** tabulky `schema_migrations` — žurnál zapisuje rebuild CLI (`Baseline 2025` + migrate).
- **Bez** schema kvalifikátorů (`db`.`table`) a bez `USE` / `CREATE DATABASE`.
- **Bez** `DEFINER=` / `SQL SECURITY DEFINER` / `GRANT` / `SET DEFAULT ROLE` / zápisů do `mysql.*` (Build DBA nemá `SYSTEM_USER`). Views: `SQL SECURITY INVOKER`.
- V `--` komentářích **žádný středník** — `Manipulator::executeSequence` dělí SQL podle `;` i uvnitř komentářů.
- Import path: `BaselineDumpSanitizer` v `DatabaseRebuilder` (stejná pravidla při runtime).
- `najdisi.sql` zahrnuje i views `fulltree` + `hierarchy_view` (INVOKER) a seed data z project-start dumpu.
- Raw produkční dumpy patří do `docker/migrations/najdisi/dumps/` (gitignore) — stejná jména souborů.

## Regenerace

```bash
php scripts/prepare-baseline-dumps.php
# nebo v kontejneru plného stacku:
docker compose exec web php scripts/prepare-baseline-dumps.php --site=NajdiSi
```

Vyžaduje `docker/migrations/najdisi/dumps/{najdisi,single_login,events}.sql`.

## Použití

```bash
docker compose exec web php scripts/db-rebuild.php --target=all --yes
docker compose exec web php scripts/db-rebuild.php --site=NajdiSi --target=all --yes
```

Viz `docker/migrations/README.md`, `docs/migrace-db-docker.md` a `migrations/README.md`.
