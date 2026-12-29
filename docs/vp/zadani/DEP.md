# DEP Jednoduchý vlastní deployment (FTP + SFTP)

- **Větev roadmapy:** provozní nástroj (mimo VP feature balíky; viz [ROADMAP.md](../ROADMAP.md) jen jako odkaz na proces vydání)
- **Issue:** [#311](https://github.com/grafiaware/web/issues/311)
- **Řešitel:** *(přiřadit při startu implementace)*
- **Stav zadání:** schváleno (uživatel, 19. 12. 2026, Europe/Prague)

## Cíl

Správce projektu nahrává soubory aplikace na hosting vlastním PHP CLI nástrojem (konzola i IDE Run), bez Build panelu a bez závislosti na runtime webu. Nástroj přenáší manifest včetně celého `vendor/`, podporuje multi-site profily, FTP (provoz teď) + SFTP (kód ve stejné PR), opt-in sync-delete s bezpečnými defaulty a respektuje hosting mapu (app root = doménová složka).

## Rozsah

### Patří sem (MVP)

1. **Vstupní bod** `scripts/deploy.php` (preferováno — vedle stávajících `scripts/db-rebuild.php` apod.; případně `bin/deploy.php` jen pokud se při implementaci ukáže lepší):
   - spuštění z konzoly (`php scripts/deploy.php …`) i **IDE Run / Run File**;
   - rozumné defaulty bez args (viz Otevřené otázky — doladění default profilu);
   - mimo webový runtime, bez feature flagu `vp.*`, bez routy.
2. **Architektura vrstev** (návrh ze záměru):
   - `DeployPlan` — include/exclude, profil, dry-run, sync-delete režim;
   - `FileManifest` — lokální → relativní remote cesty;
   - `TransportInterface` — put, mkdir, exists?, list?, delete?;
   - `FtpTransport` — provozní transport MVP (PHP `ftp_*`, passive);
   - `SftpTransport` — **kód ve stejné PR** jako FTP; provozní SFTP config **odložena** (~2 týdny vývojové horečky);
   - `Report` — stdout: nahráno / smazáno / přeskočeno / chyba.
3. **Transporty:** FTP teď (provoz) + SFTP ve stejné PR; **SSH později** (mimo MVP). FTPS není hlavní předpoklad.
4. **`vendor/`** — nahrává se **celý** (po lokálním / CI `composer install --no-dev`); composer na hostingu nejde.
5. **Multi-site struktura profilů** od začátku (API/config ne hardcodovat na NajdiSi):
   - profil = `site` + `environment` (např. `najdisi-test`, `najdisi-production`);
   - společný include set + site-specific cesty;
   - credentials a remote root per profil, mimo git;
   - MVP ověřit nejdřív na NajdiSi / test profilu.
6. **Sync-delete opt-in** (test i produkce):
   - bez explicitního zapnutí jen upload (bez mazání);
   - **test:** při zapnutém sync-delete default **dry-run** (ukáže kandidáty na smazání); flagem skutečné mazání;
   - **produkce:** při zapnutém sync-delete default **potvrzení** (confirm); flagem skutečné mazání;
   - v obou prostředích musí jít flagem přepnout na skutečné sync-delete.
7. **Hosting mapa / remote root:**
   - remote root app profilu = **doménová složka** (test: `revoluce.org`), **ne** rodič FTP;
   - systémové sourozence FTP (`.ssh`, `bin`, `data`, `lib`, `lib64`, `dev`, `etc`, `pristupy`, `usr`, `var`, …) **nikdy** neprocházet (ani upload ani delete);
   - sync-delete jen uvnitř app rootu a jen ve „managed“ stromu.
8. **`CRON.*`** (`CRON.2hodiny`, `CRON.den`, `CRON.týden`, `CRON.měsíc`): **optional/later** — oddělený cíl/manifest, až bude CRON v projektu; app sync-delete je **nesmí** mazat jako orphan webu. MVP app sync CRON nevyžaduje.
9. **Secrets mimo git:** env a/nebo `deploy.local.*` v `.gitignore`; do gitu jen šablona (`deploy.example.yaml` / `.env.deploy.example`) + docs + kód.
10. **Smazat orphan složku `Deploy/`** (samostatný commit v balíku) — nefunkční, bez autoload/referencí.
11. **Protected / exclude** produkčního local configu: `active-site.php`, `*.local.php`, secrets, hostingové `.htaccess` úpravy — mimo upload manifest a v protect patterns proti sync-delete (Z13 mimo scope).
12. **Dokumentace:** krátký návod spuštění (konzola + IDE), šablona configu, odkaz z procesu vydání (`docs/vp/README.md` krok „deploy NajdiSi“) až po ověření toolu.
13. **Větev:** z **`master-vp`**, kód balíku **`DEP`** (např. `vp/DEP-deploy` nebo `vp/dep-ftp-deploy`); po ověření na `master-vp` sloučení do **`master`**. **Bez změny DB.**

### Nepatří sem

- Migrace DB / Build panel (zůstává `/build` po uploadu).
- Feature flags Z8, bootstrap diagnostika (ponechat `deploy-diagnostics.php`).
- Z13 (produkční env config mimo nasazovací větve) — oddělený budoucí balík.
- SSH transport (fáze 3, později).
- Provozně nakonfigurované SFTP/SSH credentials v MVP (kód SFTP ano, provozní config odložena).
- CI auto-deploy na každý push (volitelně později po ověření lokálního toolu).
- Obnova modelu „deploy z webu přes container“ (`DeployerAbstract`).
- Přepis / mazání systémových sourozenců FTP.

## Závislosti

Žádné VP balíky. Větev z aktuálního `master-vp`. Composer lokálně pro `vendor/` před deployem.

## Databáze

**Bez změn.** Žádné migrace, žádná změna schématu.

## Rozhraní

### CLI / IDE

```
php scripts/deploy.php --profile=najdisi-test --dry-run
php scripts/deploy.php --profile=najdisi-test
php scripts/deploy.php --profile=najdisi-test --sync-delete
php scripts/deploy.php --profile=najdisi-test --sync-delete --execute
# produkce: --sync-delete vyžaduje confirm; --execute (nebo ekvivalent) pro ostré mazání
```

Navrhované flagy (doladit při implementaci, musí splnit UX ze schváleného záměru):

| Flag | Význam |
|---|---|
| `--profile=<id>` | Cílový profil (site + environment) |
| `--dry-run` | Jen výpis plánu (upload i případný delete list), nic neměnit |
| `--sync-delete` | Zapne režim sync-delete (opt-in); default chování dle prostředí |
| `--execute` / `--force` | Skutečné mazání (přepne dry-run/confirm default na ostré sync-delete dle pravidel) |
| `--confirm` | Explicitní potvrzení (produkce; může být interaktivní prompt nebo flag) |
| `--transport=ftp\|sftp` | Volitelně přepsat transport z profilu (SFTP provozní config odložena) |

IDE Run: skript musí běžet i bez ručně sestaveného dlouhého příkazu — default profil / dry-run viz Otevřené otázky.

### Konfigurace (mimo git)

- Credentials: `DEPLOY_FTP_*` / SFTP ekvivalenty v env, nebo `deploy.local.php` / `deploy.local.yaml` (gitignore).
- Do gitu: `deploy.example.yaml` (nebo `.env.deploy.example`) s placeholdery: host, user, remote root (doménová složka), transport, protect patterns, include/exclude.
- Profil nese: remote root, include set, transport type, sync-delete / protect patterns per environment.

### Include (výchozí, přesný seznam v implementaci)

- Kořenové entry potřebné na hostingu (`index.php`, `robots.txt`, …)
- `app/`, `src/`, `local/`, `public/`, `migrations/`, **`vendor/` celý** (po `composer install --no-dev`)
- **Profil = jedna site:** Common/common + soubory přímo v `app`/`app/Site`, `local`/`local/site`, `public`/`public/site` + `public/assets` na všechny site; per-site jen složka zvoleného profilu (`app/Site/<PascalCase>/`, `local/site/<slug>/`, `public/site/<slug>/`). Ostatní site složky jdou do exclude (`DefaultPathSets`).

### Exclude / protect (výchozí)

- `.git/`, `.github/`, `tests/`, `node_modules/`, `docker/`, vývojářské docs dle potřeby
- `.env`, `*.local.php`, `deploy.local.*`, `ConfigurationRoot.local.php`, `app/Site/active-site.php`
- `**/semantic/**` / `local/site/<slug>/semantic/` — gulp/Fomantic source (build = `public/…/semantic-ui/`)
- `*.less` — LESS source (build lokálně přes `npm run less:build`)
- IDE / Cursor osobní experimenty; logy; dumpy DB; `_files/`; `_db_dumps/`; `_www_na_logs/`
- Hostingové `.htaccess` specifické pro produkci (pokud nejsou v managed manifestu)
- Systémové sourozence FTP — mimo scope toolu
- `CRON.*` — ne součást app sync; jen oddělený optional/later cíl

### Co se maže / ponechává v repu

| Položka | Akce |
|---|---|
| Složka `Deploy/` | **Smazat** (samostatný commit) |
| `deploy-diagnostics.php` | **Ponechat** |
| `Application\DeployComposition`, modul Build | **Ponechat** beze změny rozsahu |

### Workflow (lokálně, primární MVP)

1. checkout / pull cílové větve  
2. `composer install --no-dev`  
3. dry-run deploy profilu  
4. deploy (sync-delete opt-in dle UX)  
5. na hostingu diagnostika (`$deploy=true` → diagnostics → false)  
6. `/build` migrace dle potřeby  
7. feature flags dle vydání  

Frekvence: vývoj lokálně; na test typicky ~1× denně, ne po každé změně. Provozní transport zatím FTP.

## Přepínač

Není potřeba — provozní CLI nástroj, ne funkce site. Nemá routu ani `vp.*` flag.

## Akceptační kritéria

1. `php scripts/deploy.php --profile=najdisi-test --dry-run` vypíše plán uploadu bez změny remote; stejný skript jde spustit IDE Run File s rozumnými defaulty.
2. Ostrý běh (bez sync-delete) nahraje manifest včetně celého `vendor/` do remote rootu = doménová složka (test: `revoluce.org`); sourozence FTP (`.ssh`, `bin`, `data`, `lib`, …) tool neprochází.
3. Bez `--sync-delete` se na remote nic nemaže; s `--sync-delete` na testu default jen dry-run delete list; flagem skutečné mazání; na produkčním profilu default confirm a flagem skutečné mazání.
4. Protect patterns zabrání smazání / přepisu `active-site.php`, `*.local.php`, secrets, upload/cache/log cest dle protect listu; `CRON.*` app sync-delete nepovažuje za orphan webu.
5. Existuje `SftpTransport` (nebo ekvivalent) za stejným `TransportInterface` ve stejné PR; provozní SFTP config není povinná pro akceptaci MVP (provoz na FTP).
6. Konfigurace credentials není v gitu; je šablona example + dokumentace.
7. Složka `Deploy/` je odstraněna; žádné odkazy na ni; unit testy zelené; žádná změna DB.
8. Struktura profilů umožňuje přidat další site bez přepisu API (ověřeno alespoň druhým profile stub / example v config šabloně).

## Testy

- **Unit:** plánování manifestu (include/exclude), protect patterns (nikdy nesmazat protected), sync-delete režimy (test dry-run default vs execute; produkce confirm vs execute), mapování remote cest uvnitř app rootu.
- **Integrační / ruční:** proti testovacímu FTP (`najdisi-test` / `revoluce.org`) — dry-run, upload bez delete, sync-delete dry-run list, (volitelně) ostré sync-delete na testu po kontrole listu.
- **SFTP:** unit/mock transportu stačí pro MVP, pokud není provozní SFTP účet; živý SFTP test až po provozní config.
- **CI:** nepřidávat deploy job v tomto balíku.

## Stav a další krok

**Stav (20. 12. 2026, Europe/Prague):**  
- Záměr i zadání schváleny; issue [#311](https://github.com/grafiaware/web/issues/311).  
- Implementace MVP sloučena do `master-vp` (PR #313): `scripts/deploy.php`, vrstvy DeployPlan/FileManifest/TransportInterface, FtpTransport + SftpTransport, multi-site profily, sync-delete opt-in, smazán orphan `Deploy/`, docs `docs/vp/DEPLOY.md`, unit testy.  
- Doplněn přehled souborů a návazností na začátek `docs/vp/DEPLOY.md` (tracked **DEP-5**).  
- **DEP-8:** opraven bug v `DefaultPathSets` — dry-run/upload už nebere všechny site složky najednou; exclude cizích site + docs mapa v `DEPLOY.md`.  
- **DEP-9:** exclude `**/semantic/**` + `local/site/<slug>/semantic/` a `*.less` (gulp/LESS jen lokálně; na hostingu build v `public/…/semantic-ui/` a `.css`).  
- **DEP-10:** šablona/docs — `commonExcludes($site)` bere slug z profilu; migrace starého `deploy.local.php` v `DEPLOY.md`.  
- **DEP-11:** FTP `remote_root` — chdir kandidáti (relativní + absolutní + PWD), zachování leading `/`, lepší chybová hláška (CWD + listing); docs v `DEPLOY.md`.  
- **DEP-12:** ostrý běh po hlavičce vypadal jako hang — chyběl progress (`Připojuji se…`, `Nahráno N/M` + flush), report až na konci; FTP timeout konfigurovatelný (`credentials.timeout`, default 90); cache známých FTP složek při mkdir.
- **Vendor na testu:** `vendor/` se na testovacím profilu nahraje jen když chybí uložený hash `composer.lock`, nebo se hash liší od minulého úspěšného přenosu na tentýž cíl (profil, host, port, `remote_root`) z tohoto stroje. Hash se ukládá lokálně do `deploy.vendor-lock.json` až po úspěšném nahrání. Produkce nahrává `vendor/` dál celý. Vynucení: `--force-vendor`.
- **Kontrola po nahrání (29. 12. 2026):** `DeployRunner` po každém uploadu ověří existenci a velikost souboru na serveru (`TransportInterface::fileSize`) a `.htaccess` zkontroluje znovu na konci běhu. Chybějící nebo neúplný soubor je po jednom opakovaném dotazu chyba. Když FTP server `SIZE` nepodporuje, kontrola se s jedním upozorněním přeskočí.
- **Obnova spojení (29. 12. 2026):** po selhání přenosu `DeployRunner` naváže nové spojení a soubor zkusí znovu; při opakovaných chybách běh zastaví. Chybějící soubor hlásí jen odpověď `550` na funkčním spojení.

**Další krok:**  
1. Ruční ověření proti testovacímu FTP (`najdisi-test` / `revoluce.org`) — po DEP-11/12 zkusit `remote_root` = `revoluce.org` (případně `/revoluce.org`); dry-run, upload (sledovat progress), sync-delete dry-run list.  
2. Na testu ověřit druhý běh se stejným `composer.lock` (vendor se přeskočí) a `--force-vendor` (vendor se nahraje znovu). Produkční profil musí vendor nahrát celý.  
3. Provozní SFTP config (až po vývojové horečce); CRON.* oddělený cíl later.  
4. Po ověření na `master-vp` → sloučení do `master`.  
5. Na testu spustit deploy s kontrolou po nahrání a sledovat případné chyby u `src/.htaccess` a `migrations/.htaccess`.

## Otevřené otázky

1. ~~**Defaulty pro IDE Run**~~ — zvoleno: `najdisi-test` + `--dry-run` bez args.  
2. ~~**CLI flagy**~~ — `--sync-delete`, `--execute` (alias `--force`), `--confirm`.  
3. **Přesný protect list uvnitř app rootu** — doplnit po prvním ostrém běhu na testu.  
4. **Produkční remote root** — ověřit název doménové složky na produkčním FTP.  
5. **CRON manifest** — až bude CRON v projektu (mimo MVP app sync).

### Doporučené defaulty (zapracováno v implementaci)

- Vstupní bod: `scripts/deploy.php`
- IDE Run bez args: profil `najdisi-test` + `--dry-run`
- Ostré sync-delete: `--sync-delete --execute` (produkce navíc `--confirm`)
- Protect list MVP: obecné vzory ze záměru + doplnění při prvním ostrém běhu na testu

## Shrnutí klíčových rozhodnutí (musí platit)

Záměr schválen uživatelem 19. 12. 2026 (Europe/Prague). Klíčová rozhodnutí:

| Téma | Rozhodnutí |
|---|---|
| Spuštění | PHP CLI mimo runtime; konzola i IDE Run |
| Transport | FTP provoz teď + SFTP kód ve stejné PR; SSH později; provozní SFTP config odložena |
| Vendor | Celý `vendor/` se nahrává |
| Sites | Multi-site struktura profilů |
| Sync-delete | Opt-in; test dry-run default; prod confirm default; flag → skutečné mazání |
| Remote root | Doménová složka; sourozence FTP nedotýkat |
| CRON.* | Optional/later oddělený cíl; app sync-delete nesmí mazat |
| Úklid | Smazat orphan `Deploy/` |
| Větev | Z `master-vp`, kód `DEP`, bez změny DB |
| Secrets | Mimo git |
