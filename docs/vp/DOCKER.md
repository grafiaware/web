# Docker vývojové prostředí (Caddy + Apache + PHP + DB + SMTP)

Cíl: celý stack v **Docker Desktop**, zdrojáky dál na disku v git repu (IDE beze změny), web z prohlížeče na hostu i z **LAN / mobilu přes HTTP i HTTPS** (QR, WebView). Veřejný vstup je **Caddy** (`proxy`, HTTP/2); Apache+PHP zůstává služba `web`.

**Windows (PowerShell / NetBeans, cesta `C:\Apacheroot\web`) — podrobný návod:** [DOCKER-WINDOWS.md](DOCKER-WINDOWS.md)  
Související: [SETUP.md](SETUP.md) (Composer, site, dumpy), [migrace-db-docker.md](../migrace-db-docker.md) (jen DB), [rebuild-na-mariadb-stacku.md](rebuild-na-mariadb-stacku.md) (opakovatelný rebuild na MariaDB stacku).

## Co běží

| Služba | Kontejner | Porty (výchozí) | Účel |
|--------|-----------|-----------------|------|
| `proxy` | Caddy 2 | 80, 443 | Veřejný vstup: TLS + **HTTP/2**, reverse proxy na `web` |
| `web` | Apache + PHP 8.4 | (jen docker síť) | Aplikace, bind-mount `./`; interní HTTPS pro self-call |
| `db` | MariaDB 11.4 | 3306 | `najdisi`, `single_login`, `events` + účty z init SQL |
| `mail` | smtp4dev | 25 (SMTP), 5000 (UI/API) | Fake SMTP — maily se nedoručují |
| `playwright` | (profil `e2e`) | — | Klikací testy (`https://web` = přímý Apache) |

Konfigurace sites dál míří na `127.0.0.1:3306` a SMTP `localhost:25`. V kontejneru `web` je **socat** přesměruje na služby `db` a `mail`, takže `Configuration*.php` neměníte.

**HTTP/2:** oficiální image `php:*-apache` běží s **MPM prefork** (kvůli `mod_php`). `mod_http2` s preforkem HTTP/2 **neaktivuje** (Apache loguje `AH10034` — *mpm module (prefork.c) is not supported by mod_http2 … HTTP/2 protocol will be inactive*). Proto je na okraji stacku Caddy (`proxy`), ne `Protocols h2` přímo v Apache (to z PR #252 nestačilo — prohlížeč zůstal na HTTP/1.1 a často viděl `Upgrade: h2`).

## Rychlý start (Docker Desktop)

Na **Windows** raději celý postup podle [DOCKER-WINDOWS.md](DOCKER-WINDOWS.md) (PowerShell, certifikáty `.ps1`, mobil).

```bash
# 1) Env (volitelné)
cp .env.docker.example .env

# 2) TLS certifikáty (HTTPS pro mobil)
# Windows PowerShell:  .\docker\certs\generate-certs.ps1
./docker/certs/generate-certs.sh
# ideálně s mkcert: https://github.com/FiloSottile/mkcert

# 3) Stack
docker compose up -d --build

# 4) Composer / LESS (na hostu, nebo: docker compose exec web composer install)
composer install
npm install && npm run less:build

# 5) Aktivní site lokálně (necommittovat)
# app/Site/active-site.php → return 'NajdiSi';
# local/site/site-name.less → odpovídající @sitename
```

Ověření:

- http://localhost/ a https://localhost/
- smtp4dev UI: http://localhost:5000
- z telefonu ve stejné Wi‑Fi: `https://<LAN-IP>/` (po instalaci `docker/certs/ca.pem` na telefon)

```bash
docker compose ps
docker compose exec web php -v
docker compose exec db mariadb -uroot -proot -e "SHOW DATABASES;"
```

Import dumpů a `/build`: stejně jako v [SETUP.md](SETUP.md) / [migrace-db-docker.md](../migrace-db-docker.md), jen kontejner DB se jmenuje `grafia-web-db` (compose project `grafia-web`).

## HTTPS, vývojová jména a QR

V `.env` nastavte **jméno tohoto stroje** (výchozí sada: `ps.dev.local`, `vs.dev.local`, `ks.dev.local`):

```env
WEB_PUBLIC_HOST=ps.dev.local
WEB_PUBLIC_SCHEME=https
WEB_DEV_HOSTS=ps.dev.local,vs.dev.local,ks.dev.local
WEB_CERT_HOSTS=localhost,ps.dev.local,vs.dev.local,ks.dev.local
```

- `WEB_PUBLIC_HOST` — jde do QR, PDF a absolutních odkazů v e-mailech (`Web\Service\PublicBaseUrl`), i když prohlížíte přes `localhost`. PHP bere hodnotu z env kontejneru a jako zálohu ze souboru `.env` v kořeni repo.
  (Záložní parser `.env` v `PublicBaseUrl` **smazat po #92**, až bude centrální bootstrap env / tajemství.)
- `WEB_DEV_HOSTS` — všechna jména týmu v Apache `ServerAlias` a (pokud není `WEB_CERT_HOSTS`) v TLS SAN.
- Mapování jména → LAN IP: DNS/DHCP, nebo aplikace na telefonu.
- `WEB_AUTH_SYNC_BASE_URL` (výchozí `http://127.0.0.1/` v `docker-compose.yml`) — adresa, na kterou events volá auth při synchronizaci účtů (Z1b, `ConfigurationEvents::loginSync`). Bez ní PHP volá adresu z prohlížeče (`https://ps.dev.local/…` přes Caddy), což z kontejneru selže (self-signed certifikát) → hláška „Spojení s auth serverem se nezdařilo…“.
- Po změně `.env`: `docker compose up -d --force-recreate web proxy` a ověření `docker compose exec web printenv WEB_PUBLIC_HOST`.

1. Certifikáty: `generate-certs.ps1` / `.sh` (načte `.env`, preferujte **mkcert**).
2. Na telefon **nainstalujte** `docker/certs/ca.pem` jako důvěryhodnou CA — [DOCKER-WINDOWS.md](DOCKER-WINDOWS.md) §11.
3. Notebook: `https://ps.dev.local/` · Mobil totéž (po DNS) · nouzově `https://<LAN-IP>/`.

Bez důvěryhodné CA mobilní prohlížeče a WebView často HTTPS odkazy z QR odmítnou.

Porty 80/443 jsou mapované na všechna rozhraní PC (`0.0.0.0` = bind, ne URL) — firewall musí LAN povolit. Na veřejný internet stack nevystavujte.

## Varianty PHP a DB

| Varianta | Příkaz |
|----------|--------|
| PHP 8.4 + MariaDB 11 (výchozí) | `docker compose up -d --build` |
| MySQL 8 | `DB_IMAGE=mysql:8.0 docker compose -f docker-compose.yml -f docker-compose.mysql.yml up -d --build` |
| PHP 8.3 (experiment) | `docker compose -f docker-compose.yml -f docker-compose.php83.yml up -d --build` |

Verze: `.env` → `PHP_VERSION`, `DB_IMAGE` (viz `.env.docker.example`).

**Migrace a rebuild běží přímo na tomto stacku** (MariaDB 11.4, služba `db`): `docker compose exec web php scripts/db-rebuild.php --target=all --yes` — není potřeba žádný samostatný migrations kontejner ani přepínání portu 3306 (viz [migrace-db-docker.md](../migrace-db-docker.md), krok za krokem [rebuild-na-mariadb-stacku.md](rebuild-na-mariadb-stacku.md)).

## Fake SMTP a testy mailů

- UI: http://localhost:5000
- Aplikace: `mail.paramsname => smtp4dev` (už v sites)
- PHPUnit mail integrace: stejně jako dřív (SMTP :25, API :5000)
- Tenký compose jen pro mail: `docker compose -f docker-compose.mail-test.yml up -d` (když neběží plný stack)

## Klikací testy (Playwright)

Adresář `tests/e2e/` — kouřový test + příklad kontroly mailů ve smtp4dev.

Na hostu (stack už běží):

```bash
cd tests/e2e
npm install
npx playwright install chromium   # jednou
PLAYWRIGHT_BASE_URL=https://localhost SMTP4DEV_API_URL=http://localhost:5000 npm test
```

V Dockeru:

```bash
docker compose --profile e2e run --rm playwright
```

(`PLAYWRIGHT_BASE_URL` výchozí v compose míří na službu `web`; upravte v `.env` podle potřeby.)

Scénáře „klikáním“ jsou v `tests/e2e/specs/`. Mail se kontroluje přes smtp4dev API (`/api/Messages`), ne přes UI. První vlna Z14 (fixture odděleně od klikání, kouř a registrace A1–A3, A5–A9, C1, C4):

```bash
bash tests/e2e/fixture/prepare.sh
cd tests/e2e && npm install && npx playwright install chromium
bash fixture/run-wave1.sh
```

`prepare.sh` samo Playwright nespouští. `--reset` smaže volume DB. Přepínače `vp.registrace-emailem` a `vp.prihlaseni-odkazem` skript na čas běhu zapne a na konci vrátí; v gitu zůstávají `false`.

## PROJECT_PATH v Dockeru

Na Linuxu v kontejneru by klasický výpočet z `DOCUMENT_ROOT` dal `/` a rozbil include šablon (issue Z11).  
`index.php` respektuje `WEB_PROJECT_PATH` (compose + Apache `SetEnv` → `/var/www/html/`).  
Hostí XAMPP s `RewriteBase /web/` se nemění — v kontejneru je overlay `docker/apache/htaccess.dev` (`RewriteBase /`).

## Užitečné příkazy

```bash
docker compose logs -f web
docker compose exec web composer install
docker compose exec web vendor/bin/phpunit -c tests/phpunit.xml --testsuite unit
docker compose down          # data DB zůstanou
docker compose down -v       # smaže volume DB (init SQL znovu)
```

## Build panel (`/build`) a cesta `/web/`

Formuláře migrací používají relativní `action` a tag `<base href="…">`. V Dockeru musí být base `/`
(stejně jako `RewriteBase /` v `htaccess.dev`), ne natvrdo `/web/` — jinak POST jde na
`/web/build/migrations/…` a skončí 404. Routy migrací jsou **jen POST**; ruční GET v adresním řádku
(i po smazání `/web`) je 404.

## Apache se restartuje

- `WARN: chybí docker/certs/cert.pem…` — jen vypne HTTPS; samotné to Apache nespadí. Spusťte `generate-certs` a `docker compose up -d`.
- `ServerAlias only used in <VirtualHost>` — fatální: `ServerAlias` nesmí být v globálním conf. Oprava je v entrypointu + `IncludeOptional` ve vhostech.
- Po pulli na Windows (druhý stroj): **ne kopírovat příkazy z chatu** (CRLF), ale `.\docker\recreate-web.ps1` z gitu — doplní certy pokud chybí, `build web`, `--force-recreate web proxy`.

## HTTP/2 — ověření (Docker)

Po `docker compose up -d --build` (Windows: `.\docker\recreate-web.ps1`):

```bash
# Apache v `web` musí být prefork (očekávané u mod_php) — h2 neřeší Apache
docker compose exec web apachectl -V | grep -i mpm
# Server MPM: Prefork

# Starší / špatný setup: AH10034 = HTTP/2 na Apache neaktivní
docker compose logs web | grep AH10034 || true

# Prohlížeč / host jde na Caddy (`proxy`) — očekávejte HTTP/2
curl -kI --http2 https://localhost
# HTTP/2 200   (ne HTTP/1.1)
```

V Chrome/Edge DevTools → Síť → sloupec **Protokol** = `h2` (ne `http/1.1`).  
Pokud vidíte `Upgrade: h2` a pořád HTTP/1.1, jdete přímo na Apache bez Caddy, nebo běží starý compose bez služby `proxy`.

## Výkon na Windows (Docker Desktop)

Měření HAR (stránka + „Nabídka pracovních pozic“ / cascade): TTFB PHP v Dockeru typicky
**~3,5×** pomalejší než WAMP na stejném PC, první HTML dokument až **~19×**; lokální CSS/fonty
**~8–10×** pomalejší (absolutně desítky ms). Hlavní příčina je **bind-mount z NTFS** do
kontejneru — ne Xdebug (v image není). Cascade.js pak násobí pomalý TTFB sériovými vlnami
a frontou HTTP/1.1 (`blocked` v DevTools).

**Doporučené pořadí:**

1. **Repozitář uvnitř WSL2** (`git clone` ve WSL), `docker compose` z WSL — největší zisk (PHP i statika).
2. Image má **opcache** (`docker/php/php.ini`); na veřejném HTTPS je **HTTP/2 přes Caddy** (`proxy`) —
   méně fronty u desítek paralelních cascade GET. Po změně image/compose/Caddyfile:
   `docker compose up -d --build` (na Windows po pullu `.\docker\recreate-web.ps1`).
3. Agregace cascade API / méně vln requestů — až jako změna aplikace.

Podrobnosti pro Windows: [DOCKER-WINDOWS.md](DOCKER-WINDOWS.md) (sekce Výkon).

## Soubory

| Cesta | Účel |
|-------|------|
| `docker-compose.yml` | Plný stack (`proxy` + `web` + `db` + `mail`) |
| `docker-compose.mysql.yml` | Override MySQL 8 |
| `docker-compose.php83.yml` | Override PHP 8.3 |
| `.env.docker.example` | Vzor pro `.env` |
| `docker/php/` | Dockerfile, entrypoint (socat), php.ini |
| `docker/apache/` | vhost HTTP/HTTPS, htaccess.dev |
| `docker/caddy/` | Caddyfile (TLS + HTTP/2 edge) |
| `docker/certs/` | generování TLS (`generate-certs.ps1` / `.sh`; necommitovat PEM) |
| `docker/recreate-web.ps1` | Windows: po pullu build + recreate `web` + `proxy` (+ certy pokud chybí) |
| `docs/vp/DOCKER-WINDOWS.md` | Podrobný Windows / PowerShell / mobil návod |
| `tests/e2e/` | Playwright |
