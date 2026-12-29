# Deploy souborů na hosting (balík DEP)

PHP CLI nástroj pro nahrání aplikace na hosting (FTP provoz teď; SFTP kód připraven).
Mimo webový runtime a mimo Build panel — Build zůstává pro migrace DB po uploadu.

## Přehled souborů a návazností

### Kořen repa (konfigurace)

| Soubor | Účel |
|---|---|
| `deploy.example.php` | Šablona konfigurace (default profil, multi-site profily, remote root, include/exclude/protect, credentials placeholdery). Zkopírovat na **`deploy.local.php`** (gitignore) a doplnit credentials. |
| `deploy.local.php` | Lokální provozní config (necommituje se). `ConfigLoader` načte nejdřív ji, jinak spadne na example. |
| `.env.deploy.example` | Šablona credentials přes env (`DEPLOY_FTP_*`, volitelně `DEPLOY_SFTP_*`, per-profil `DEPLOY_NAJDISI_TEST_*`). Zkopírovat na **`.env.deploy`** (gitignore) a načíst do shellu, nebo credentials doplnit přímo do `deploy.local.php`. |
| `deploy.example.yaml` | Dokumentační zrcadlo PHP configu (stejné profily). **Provozní načítání je jen z PHP** — bez závislosti na YAML parseru. |
| `deploy.local.yaml` | V `.gitignore` jako alternativa pro secrets; tool ji nečte. Použijte `deploy.local.php`. |
| `deploy.vendor-lock.json` | Lokální stav hashe `composer.lock` po úspěšném nahrání `vendor/` na testovací cíl. Vedle `deploy.local.php`, v `.gitignore`, na hosting se neposílá. |

### Skript a kód

| Cesta | Účel |
|---|---|
| `scripts/deploy.php` | CLI / IDE Run vstup: nasazení souborů (FTP/SFTP). Bez args = default profil + dry-run. Používá `deploy.local.php` (nebo example) + credentials; volá namespace `Deploy` ve `src/Deploy/`. |
| `src/Deploy/` | Vrstvy nástroje: `ConfigLoader` / `DeployProfile` / `DefaultPathSets`, `DeployPlan` + `FileManifest`, `DeployRunner`, transporty (`FtpTransport` provoz teď; `SftpTransport` kód připraven, provozní config odložena), `DeployReport`. |
| `src/Deploy/Cli/ProgressOutput.php` | Průběžný stdout (connecting…, nahráno N/M) s `fflush` — ostrý běh nevypadá jako hang po hlavičce. |
| `src/Deploy/Config/DefaultPathSets.php` | Výchozí include + exclude/protect; mapování site slug → složky; exclude ostatních per-site adresářů. |
| `src/Deploy/Plan/PathRules.php` | Rozhoduje include/exclude/protect vůči relativní cestě. |
| `src/Deploy/Plan/FileManifest.php` | Sestaví seznam lokálních souborů k uploadu podle `PathRules`. Manifest zůstává celý i když se `vendor/` v tomto běhu přeskakuje. |
| `src/Deploy/Plan/VendorUploadPlanner.php` | Na testu rozhodne, zda nahrát `vendor/`, podle hashe `composer.lock` a uloženého stavu cíle. Produkce `vendor/` vždy nahrává celý. |
| `src/Deploy/Plan/VendorLockStore.php` | Čte a zapisuje `deploy.vendor-lock.json` (profil, host, port, `remote_root`, hash). |

### Mapa site složek (profil = jedna site)

| Strom | Společné (všechny profily) | Per-site (jen zvolený profil) |
|---|---|---|
| `app/` | soubory přímo v `app/` a `app/Site/`; `app/Site/Common/` | `app/Site/<PascalCase>/` (jako v `active-site.php`: `Grafia`, `NajdiSi`, …) |
| `local/` | soubory přímo v `local/` a `local/site/`; `local/site/common/` | `local/site/<slug>/` (`grafia`, `najdisi`, …) |
| `public/` | soubory přímo v `public/` a `public/site/`; `public/site/common/`; **`public/assets/`** | `public/site/<slug>/` (+ legacy `public/site/oa/` jen u `otevreneateliery`) |

Ostatní per-site složky profil **nezahrnuje** (`DefaultPathSets::commonExcludes($site)`).

### Kde je další info

- **Zbytek tohoto dokumentu** — rychlý start, sync-delete, remote root, include/exclude/protect, transporty, IDE Run, kroky po uploadu.
- **Zadání** [`zadani/DEP.md`](zadani/DEP.md) — rozsah, rozhodnutí, stav balíku (issue [#311](https://github.com/grafiaware/web/issues/311)).
- **Docblocky** v `deploy.example.php`, `scripts/deploy.php` a třídách ve `src/Deploy/` — usage, chování loaderu a transportů.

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

### Migrace starého `deploy.local.php` (po #315)

`DefaultPathSets::commonExcludes($site)` **vyžaduje** slug site (stejný jako klíč `site` v profilu).
Volání bez argumentu spadne (`Too few arguments…`).

```php
// špatně (šablona před #315):
'exclude' => DefaultPathSets::commonExcludes(),
// správně — slug z profilu, např. najdisi / grafia:
'exclude' => DefaultPathSets::commonExcludes('najdisi'),
```

Nebo klíč `exclude` vynechte — `ConfigLoader` doplní `commonExcludes($site)` z profilu.

Ověření site filtru v dry-run výstupu (profil `najdisi-test`):

- **má být** v plánu: `app/Site/Common/…`, `app/Site/NajdiSi/…`, `local/site/common/…`, `local/site/najdisi/…`, `public/site/common/…`, `public/site/najdisi/…`, `public/assets/…`
- **nemá být**: `app/Site/Grafia/…`, `local/site/grafia/…`, `public/site/otevreneateliery/…`, `public/site/oa/…`, …

Ostrý upload (FTP credentials v `deploy.local.php` nebo env z `.env.deploy.example`):

```bash
php scripts/deploy.php --profile=najdisi-test
```

Po hlavičce profilu uvidíte řádek `Vendor: nahraje se` nebo `Vendor: přeskočí se` a důvod, pak `Připojuji se k FTP …` a `Nahráno N/M` (každých 25 souborů). `N` je počet souborů, které se v tomto běhu opravdu nahrávají.
Finální `=== Deploy report ===` přijde až po dokončení — do té doby je průběh v těchto řádcích.

**Tip při „visí po počtu souborů“:** nejdřív `--dry-run` (ověří manifest bez FTP). První ostrý běh a běh po změně `composer.lock` pořád nahrává celý `vendor/` a trvá dlouho. Další testovací běh se stejným hashem locku `vendor/` přeskočí.

FTP timeout (default 90 s) nastavíte v credentials profilu klíčem `timeout`.

## Vendor na testu (hash composer.lock)

Jen profil s `environment` = `test` (například `najdisi-test`). Produkční profil včetně `najdisi-production` nahrává `vendor/` celý jako dřív.

1. Spočítá se SHA-256 souboru `composer.lock`. Obsah `vendor/` se nehashuje.
2. Cíl je profil, host, port a `remote_root`. Jiný cíl znamená žádný minulý přenos a `vendor/` se nahraje celý.
3. `vendor/` se na testu přeskočí jen když v `deploy.vendor-lock.json` je hash pro tento cíl a shoduje se s aktuálním `composer.lock`.
4. Hash se zapíše až po ostrém běhu bez chyby `put`, ve kterém se `vendor/` opravdu nahrál. Dry-run stav nezapisuje. Po chybě nebo přerušení další běh `vendor/` nahraje znovu celý.
5. Zbytek manifestu se nahrává celý, včetně `vendor/.htaccess`. Sync-delete porovnává remote s celým manifestem, takže přeskočený `vendor/` není orphan.

Vynucení plného nahrání vendoru na testu (oprava `vendor/` bez změny locku, nebo po zásahu na hostingu):

```bash
php scripts/deploy.php --profile=najdisi-test --force-vendor
```

Bez `vendor/autoload.php` skript skončí před uploadem. Shodu nainstalovaného `vendor/` s `composer.lock` tool zvlášť neověřuje: před deployem spusťte `composer install --no-dev`. Když se lock změní a vendor ne, nahraje se to, co ve `vendor/` leží.

## Sync-delete (opt-in)

| Prostředí | Příkaz | Chování |
|---|---|---|
| test | `--sync-delete` | jen vypíše kandidáty na smazání |
| test | `--sync-delete --execute` | skutečné mazání |
| production | `--sync-delete` | vypíše kandidáty, status confirm-required |
| production | `--sync-delete --execute --confirm` | skutečné mazání |

Bez `--sync-delete` se na remote nic nemaže.

## Remote root a hosting mapa

**Remote root** profilu = **doménová složka** webu (test: `revoluce.org`), ne rodič FTP s `data` / `.ssh` / `bin` / …

### Jak se `remote_root` vyhodnocuje (FTP)

Po FTP loginu je CWD = login adresář serveru. `FtpTransport` z něj udělá `ftp_chdir` na remote root; další upload cesty jsou relativní k tomuto CWD (uvnitř doménové složky).

| Situace po loginu (ověř `PWD` / listing, ne jen strom ve FileZille) | Hodnota `remote_root` v `deploy.local.php` |
|---|---|
| Login CWD **obsahuje** složku `revoluce.org` (sourozenec `data`, `.ssh`, …) | `'revoluce.org'` |
| Relativní chdir selže, ale složka je od FTP rootu/chrootu | `'/revoluce.org'` (leading `/` se **zachová**) |
| Login CWD **už je** app root (uvnitř doménové složky) | `'.'` (žádný chdir) |

Tool zkouší kandidáty v tomto pořadí: jak je v configu (relativní nebo absolutní) → druhý tvar (`/` navíc nebo bez) → spojení s `PWD` po loginu. Při chybě vypíše CWD, zkoušené cesty a položky v login CWD.

Špatně: nastavit rodiče FTP (`''`, `/`, `home`, …) — sync by sahal na systémové sourozence.  
Správně pro běžný test hosting: `'remote_root' => 'revoluce.org'`.

- Systémové sourozence FTP (`.ssh`, `bin`, `data`, `lib`, …) tool **neprochází**.
- `CRON.*` = optional/later oddělený cíl (až bude CRON v projektu); app sync-delete je nepovažuje za orphan webu.

## Include / exclude / protect

### Include (výchozí)

Kořenové entry (`.htaccess`, `index.php`, `robots.txt`), celé stromy `app/`, `src/`, `local/`, `public/`, `migrations/`, `vendor/` — výběr site řeší exclude.

Kořenový `.htaccess` se nahrává z nasazované větve a přepíše soubor na hostingu. Sync-delete ho nikdy nesmaže.
V `master-vp` má `RewriteBase "/web/"`, proto nasazujte z hostingové větve (např. `master-vp-all-flags-revoluce`)
a před deployem v ní nastavte `RewriteBase "/"` a seznam povolených cest (Z16).

Vnořené `.htaccess` v těchto stromech (`app/`, `src/`, `local/`, `public/`, `migrations/`) se nahrávají běžně.
Z úložiště kampaní `_sendmail/` se nahrává jen `_sendmail/.htaccess`; data kampaní deploy nenahrává ani nemaže.

### Zákazy přístupu mimo include

`ConfigLoader` ke každému profilu doplní `DefaultPathSets::denyFiles($site)`. Tyto soubory se nahrají i přes exclude a protect:

| Na hostingu | Lokální zdroj |
|---|---|
| `vendor/.htaccess` | `src/.htaccess` (`vendor/` vytváří Composer) |
| `sqlite/.htaccess` | `sqlite/.htaccess` |
| složka logů zvolené site, např. `_www_na_logs/.htaccess` pro `najdisi` | tentýž soubor v repozitáři |

Data v `sqlite/` a ve složce logů deploy nenahrává ani nemaže. Složky logů ostatních sites se nezakládají.
`vendor/.htaccess` se nahraje i v běhu, který `vendor/` přeskakuje, a sync-delete ho ponechá.
`.htaccess` přibalené v balících Composeru (`vendor/*/.htaccess`) jsou vyloučené.

### Exclude (výchozí + per site)

V configu: `DefaultPathSets::commonExcludes($site)` — `$site` = slug z klíče `site` profilu (viz migrace výše).

Obecné: `.git/`, `tests/`, `node_modules/`, secrets / `*.local.php`, `active-site.php`, logy, dumpy, `_files/`, …

Lokální asset toolchain (jako Composer — běží jen na vývojářském stroji):

| Vyloučeno | Proč | Co se nahrává místo toho |
|---|---|---|
| `**/semantic/**` a `local/site/<slug>/semantic/` (všechny site) | Gulp / Fomantic UI source (~desítky MB) | `public/site/<slug>/semantic-ui/` + `public/site/common/semantic-ui/` (zbuildované CSS/JS) |
| `*.less` (včetně `site-name.less`, `site-definitions.less`, `local/site/*/less/…`) | LESS se kompiluje lokálně (`npm run less:build`) | výsledné `.css` v `public/` |
| `node_modules/` | už excluded; gulpfile leží uvnitř `semantic/` | — |

Per profil: všechny cizí site složky podle mapy výše (`app/Site/<jiná>/`, `local/site/<jiná>/`, `public/site/<jiná>/`; `public/site/oa/` mimo profil `otevreneateliery`).

### Protect (upload i sync-delete)

Chráněná cesta se **nenahrává** (i když je v include) a sync-delete ji **nesmaže**, ani když lokálně chybí:
`active-site.php`, `*.local.php`, secrets, `_files/`, `sqlite/`, `Sessions/`, logy, dumpy, …
Výjimkou jsou zákazy přístupu z `denyFiles()` popsané výše (Z16, [#220](https://github.com/grafiaware/web/issues/220)).

Vzor platí pro celou relativní cestu i pro samotný název souboru v libovolné hloubce (`*.local.php`).
`.htaccess` chráněný není.

Pokud máte v `deploy.local.php` vlastní seznamy, odeberte z `protect` vzor `.htaccess`
a do `include` přidejte `.htaccess` a `_sendmail/.htaccess`.

## Transporty

| Transport | Stav |
|---|---|
| FTP | provoz teď (`ext-ftp`, passive) |
| SFTP | kód `SftpTransport` ve stejné PR; vyžaduje `ext-ssh2`; **provozní config odložena** |
| SSH | později |

### Kontrola po nahrání

`DeployRunner` po každém `put()` ověří, že soubor na serveru existuje a má stejnou velikost jako lokální
(FTP `SIZE` přes `ftp_size`, SFTP `stat`). Chybějící soubor nebo jiná velikost je chyba `Upload …`
a soubor se nevypíše mezi nahranými (`↑`). Soubory `.htaccess` se ověří ještě jednou na konci běhu,
po případném sync-delete. Neúspěšná kontrola se jednou zopakuje na novém spojení, než se ohlásí jako chyba.
Chybějící soubor se hlásí jen tehdy, když server na funkčním spojení odpoví `550`. Jiná odpověď nebo výpadek
spojení je chyba spojení a závěrečná kontrola v takovém případě skončí hláškou, že ji nelze provést.
Kontrola přidá jeden dotaz na server za každý nahrávaný soubor.

Podporu `SIZE` zjistí `FtpTransport` jednou po prvním nahrání zkušebním `SIZE` a dotazem `FEAT`.
Když ji server nepodporuje, report obsahuje jedno upozornění a kontrola se v tom běhu přeskočí.
Náhradní kontrola výpisem složky se nepoužívá, protože některé FTP servery ve výpisu skrývají soubory začínající tečkou.

### Obnova spojení

Když nahrání souboru selže, `DeployRunner` naváže nové spojení a soubor zkusí ještě jednou.
Když selže i druhý pokus, zapíše chybu a pokračuje na novém spojení. Běh se zastaví, pokud se spojení
nepodaří obnovit, selžou 3 soubory po sobě nebo se vyčerpá limit 20 obnovení. Po zastavení se neprovádí
sync-delete ani závěrečná kontrola `.htaccess`.

## IDE Run

Bez argumentů: default profil z configu (`najdisi-test`) + `--dry-run`.
Dry-run spočítá hash `composer.lock` a vypíše, zda by se `vendor/` nahrál. Stav `deploy.vendor-lock.json` nezapisuje.
V IDE nastavte Working directory na kořen repa a Run File na `scripts/deploy.php`.
Plné nahrání vendoru na testu: argument `--force-vendor`.

## Po uploadu

1. Na hostingu diagnostika (`$deploy=true` → `deploy-diagnostics` → false).
2. `/build` → migrace dle potřeby.
3. Feature flags dle vydání.

Zadání: [`zadani/DEP.md`](zadani/DEP.md). Issue: [#311](https://github.com/grafiaware/web/issues/311).
