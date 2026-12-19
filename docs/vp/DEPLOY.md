# Deploy souborů na hosting (balík DEP)

PHP CLI nástroj pro nahrání aplikace na hosting (FTP provoz teď; SFTP kód připraven).
Mimo webový runtime a mimo Build panel — Build zůstává pro migrace DB po uploadu.

## Rychlý start (bez secrets)

```bash
# 1. Závislosti pro hosting (bez dev)
composer install --no-dev

# 2. Konfigurace (bez hesel stačí example — dry-run upload plánu credentials nepotřebuje)
cp deploy.example.php deploy.local.php
# credentials doplňte až pro ostrý běh / sync-delete listing

# 3. Dry-run (i IDE Run File na scripts/deploy.php bez args)
php scripts/deploy.php
php scripts/deploy.php --profile=najdisi-test --dry-run
```

Ostrý upload (FTP credentials v `deploy.local.php` nebo env z `.env.deploy.example`):

```bash
php scripts/deploy.php --profile=najdisi-test
```

## Sync-delete (opt-in)

| Prostředí | Příkaz | Chování |
|---|---|---|
| test | `--sync-delete` | jen vypíše kandidáty na smazání |
| test | `--sync-delete --execute` | skutečné mazání |
| production | `--sync-delete` | vypíše kandidáty, status confirm-required |
| production | `--sync-delete --execute --confirm` | skutečné mazání |

Bez `--sync-delete` se na remote nic nemaže.

## Remote root a hosting mapa

- **Remote root** profilu = **doménová složka** (test: `revoluce.org`), ne rodič FTP.
- Systémové sourozence FTP (`.ssh`, `bin`, `data`, `lib`, …) tool **neprochází**.
- `CRON.*` = optional/later oddělený cíl (až bude CRON v projektu); app sync-delete je nepovažuje za orphan webu.

## Protected / exclude

Mimo upload a proti sync-delete: `active-site.php`, `*.local.php`, secrets, `_files/`, logy, dumpy, `.htaccess`, …

## Transporty

| Transport | Stav |
|---|---|
| FTP | provoz teď (`ext-ftp`, passive) |
| SFTP | kód `SftpTransport` ve stejné PR; vyžaduje `ext-ssh2`; **provozní config odložena** |
| SSH | později |

## IDE Run

Bez argumentů: default profil z configu (`najdisi-test`) + `--dry-run`.
V IDE nastavte Working directory na kořen repa a Run File na `scripts/deploy.php`.

## Po uploadu

1. Na hostingu diagnostika (`$deploy=true` → `deploy-diagnostics` → false).
2. `/build` → migrace dle potřeby.
3. Feature flags dle vydání.

Zadání: [`zadani/DEP.md`](zadani/DEP.md). Issue: [#311](https://github.com/grafiaware/web/issues/311).
