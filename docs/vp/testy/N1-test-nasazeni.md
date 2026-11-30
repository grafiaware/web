# Test: nasazení na nový server (N1)

Celé nasazení webu na prázdný server: databáze a DB uživatelé, import baseline, účet `global_build_operator`
a Build panel (HTTP i HTTPS), migrace, účet `global_role_grantor` a první role. **Předpoklad pro test P1.**

- **Balíky:** ADR 003 – přístup k `/build` ([`docs/architektura/003-pristup-build.md`](../../architektura/003-pristup-build.md)),
  A9 (role), vydání #168 ([`VYDANI.md`](../VYDANI.md))
- **Dvě prostředí** – scénář projděte nejdřív v Dockeru, pak na serveru:
  - **D – Docker** podle [DOCKER.md](../DOCKER.md): `http://localhost/` i `https://localhost/`, smtp4dev
    (http://localhost:5000), MariaDB.
  - **S – server:** testovací doména na produkčním serveru (adresu, FTP a přístup do správy databází hostingu dodá Petr).
    Na serveru platí `PES_RUNNING_ON_PRODUCTION_HOST` – web bez proběhlých migrací **nefunguje** a Build panel
    přihlašuje vždy přes HTTP Basic auth. E-maily odcházejí na skutečné adresy – používejte jen vlastní.
- **Přepínače:** na začátku všechny vypnuté; v části 6 se zapínají přepínače správy účtů (kombinace K2 ze scénáře
  [A3–A9](A3-A6-A8-A9-test-sprava-uctu.md)) – `app/Site/NajdiSi/ConfigurationFeatures.php`, v Dockeru jen lokálně,
  necommitovat; na serveru v nahrané verzi (připraví Petr).
- U bodů se sloupcem **Prostředí** platí řádek jen pro D, nebo jen pro S; bez sloupce pro obě.

## Záznam testu

| Údaj                              | D – Docker                                | S – server |
| --------------------------------- | ----------------------------------------- | ---------- |
| Tester                            |                                           |            |
| Datum                             |                                           |            |
| Commit (`git log -1 --format=%h`) |                                           |            |
| Adresa webu                       | `http://localhost/`, `https://localhost/` |            |
| DB red / auth / events (jména)    | `najdisi` / `single_login` / `events`     |            |
| Adresa ADMIN CREDENTIALS          | (část 6)                                  |            |
| Adresa ADMIN ROLE                 | (část 6)                                  |            |

Výsledek u každého bodu: **OK** / **CHYBA** / **NEPROVEDENO** / **NEJASNÉ**, pro D a S zvlášť (např. „D OK, S CHYBA“);
u chyby do poznámky postup, hlášku, snímek obrazovky. Hlášení výsledků viz [README.md](README.md).

**Hesla** (`global_build_operator`, `global_role_grantor`, testovací účty) nikam nezapisujte – ani do protokolu.

## 1. Databáze a DB uživatelé

Jména DB a uživatelů musí odpovídat konfiguraci webu: v Dockeru lokální hodnoty z `ConfigurationRed`, `ConfigurationAuth`,
`ConfigurationEvents`, `ConfigurationBuild` (`app/Site/NajdiSi/`); na serveru hodnoty, které dodá Petr (jsou v konfiguraci nasazené verze).

| #   | Prostředí | Co udělat                                                                                                                                                                                                                                                                                                        | Očekávaný výsledek                                                                                                                 | Výsledek | Poznámka |
| --- | --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- | -------- | -------- |
| 1.1 | D         | Záloha stávajících DB (pokud v nich máte data): `docker compose exec db mariadb-dump -uroot -proot --databases najdisi single_login events > zaloha.sql` (z Git Bash / WSL; ne přes PowerShell pipe)                                                                                                             | Soubor zálohy existuje a není prázdný                                                                                              |          |          |
| 1.2 | D         | Smazat DB a uživatele: `docker compose exec db mariadb -uroot -proot -e "DROP DATABASE IF EXISTS najdisi; DROP DATABASE IF EXISTS single_login; DROP DATABASE IF EXISTS events; DROP USER IF EXISTS 'na_everyone'@'%','na_auth'@'%','na_admin'@'%','na_upgrader'@'%','single_login'@'%','events_everyone'@'%';"` | Bez chyby; `SHOW DATABASES;` je neukazuje                                                                                          | OK       |          |
| 1.3 | D         | Založit DB a uživatele: `docker compose exec -T db mariadb -uroot -proot < docker/migrations/init/01_create_databases.sql` (Git Bash / WSL; v PowerShell místo `<` použijte `docker cp` jako v [migrace-db-docker.md](../../migrace-db-docker.md))                                                               | `SHOW DATABASES;` ukáže `najdisi`, `single_login`, `events` (prázdné); `SELECT user FROM mysql.user;` ukáže 6 uživatelů ze skriptu | ok       |          |
| 1.4 | S         | Ve správě databází hostingu založit **3 nové databáze** (red, auth, events) s kódováním **utf8mb4** (`utf8mb4_unicode_ci`) a DB uživatele podle konfigurace; každému uživateli práva ke své DB, uživateli Build panelu (`build.db.user.name`) ke všem třem                                                       | Databáze a uživatelé existují; jména zapsaná do Záznamu testu. **Žádná z DB není produkční**                                       |          |          |
| 1.5 | S         | Zkontrolovat konfiguraci nahrané verze (Petr): `ConfigurationRed`, `ConfigurationAuth`, `ConfigurationEvents`, `ConfigurationBuild` ukazují na nové DB z 1.4                                                                                                                                                     | Jména DB a uživatelů v konfiguraci = 1.4; nikde produkční DB                                                                       |          |          |

## 2. Import baseline a web bez migrací

Baseline = `docker/migrations/baseline/2025/red.sql`, `auth.sql`, `events.sql` (struktura a základní data roku 2025).
Import vždy s kódováním **utf8mb4**.

| #   | Prostředí | Co udělat                                                                                                                                                                                                                | Očekávaný výsledek                                                                                                                                | Výsledek | Poznámka |
| --- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------- | -------- | -------- |
| 2.1 | D         | Import (Git Bash / WSL): `docker compose exec -T db mariadb -uroot -proot --default-character-set=utf8mb4 najdisi < docker/migrations/baseline/2025/red.sql`, totéž `auth.sql` → `single_login`, `events.sql` → `events` | Bez chyby; v `najdisi` tabulky `menu_item`, `paper`…, v `single_login` `login`, `credentials`, `role`; tabulka `schema_migrations` **neexistuje** | ok       |          |
| 2.2 | S         | Import tří souborů do tří nových DB ve správě databází hostingu (phpMyAdmin / Adminer), kódování souboru UTF-8 / utf8mb4                                                                                                 | Bez chyby; čeština v datech (např. názvy položek menu) bez otazníků                                                                               |          |          |
| 2.3 | D         | Otevřít `http://localhost/`                                                                                                                                                                                              | Web se zobrazí (v Dockeru je kontrola migrací jen varování v logu)                                                                                |          |          |
| 2.4 | S         | Otevřít úvodní stránku testovací domény                                                                                                                                                                                  | Web **nefunguje** – chyba kontroly migrací („Migration drift…“ / chybová stránka). Očekávané: migrace ještě neproběhly                            |          |          |

## 3. Účet `global_build_operator` a přihlášení do Build panelu

Konfigurace účtu je v `app/Site/NajdiSi/ConfigurationRoot.local.php` – soubor **jen na serveru / lokálně**, nikdy do gitu
(je v `.gitignore`). Vzor: `ConfigurationRoot.local.php.example` (sekce `roleGrantor` a `buildOperator`).

| #    | Prostředí | Co udělat                                                                                                                                                                                                                                              | Očekávaný výsledek                                                                                                                                                                                                         | Výsledek | Poznámka |
| ---- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------- | -------- |
| 3.1  |           | Hash hesla: `php scripts/global-account-hash.php` (v Dockeru `docker compose exec web php scripts/global-account-hash.php`; pro server stačí spustit v Dockeru). Heslo aspoň 12 znaků, dvakrát                                                         | Skript vypíše řádek `'passwordHash' => '…',`; kratší heslo nebo neshoda → chybová hláška                                                                                                                                   |          |          |
| 3.2  |           | Zkopírovat `ConfigurationRoot.local.php.example` jako `ConfigurationRoot.local.php`; v sekci `buildOperator`: `'enabled' => true`, hash z 3.1, `'valid' => '01:00'`. Sekce `roleGrantor` zatím `'enabled' => false`. Na serveru soubor nahrát přes FTP | `git status` soubor neukazuje (D)                                                                                                                                                                                          |          |          |
| 3.3  | D         | **HTTP:** otevřít `http://localhost/build`                                                                                                                                                                                                             | Přesměrování na `http://localhost/build/login` – formulář „Build panel“ (jméno, heslo); u textu „Přihlaste se účtem z konfigurace serveru (platí do …)“ čas o 1 h pozdější než uložení souboru                             |          |          |
| 3.4  | D         | Formulář: `global_build_operator`, **špatné** heslo                                                                                                                                                                                                    | Asi po 1 s „Neplatné přihlášení.“; panel se neotevře                                                                                                                                                                       |          |          |
| 3.5  | D         | Formulář: `global_build_operator`, správné heslo                                                                                                                                                                                                       | Panel s tlačítky „Vypiš konfiguraci“… a oddílem „Migrace databází“ (Stav / Spusť migrace / Baseline 2025 pro red, auth, events)                                                                                            |          |          |
| 3.6  | D         | V konzoli prohlížeče (F12) na panelu: `fetch('build/logout', {method: 'POST'}).then(r => console.log(r.status))`, pak obnovit stránku                                                                                                                  | Po obnovení zase přihlašovací formulář (odhlášeno)                                                                                                                                                                         |          |          |
| 3.7  | D         | **HTTPS:** v novém anonymním okně otevřít `https://localhost/build`                                                                                                                                                                                    | Prohlížeč se zeptá na jméno a heslo (dialog prohlížeče, ne formulář webu)                                                                                                                                                  |          |          |
| 3.8  | D         | Dialog zrušit (Storno)                                                                                                                                                                                                                                 | Text „Build panel: … Přístup má také uživatel webu s rolí build_operator.“ (stav 401)                                                                                                                                      |          |          |
| 3.9  | D         | Znovu `https://localhost/build`, `global_build_operator` a správné heslo                                                                                                                                                                               | Panel Build                                                                                                                                                                                                                |          |          |
| 3.10 | S         | **HTTP:** otevřít `http://<testovací doména>/build` (pokud hosting nepřesměruje na HTTPS)                                                                                                                                                              | Dialog prohlížeče na jméno a heslo (na serveru vždy Basic auth). **Heslo nezadávat** (po HTTP by šlo nešifrovaně) – Storno → text 401. Pokud hosting přesměruje na HTTPS, zapsat do poznámky                               |          |          |
| 3.11 | S         | **HTTPS:** `https://<testovací doména>/build`, `global_build_operator` a heslo                                                                                                                                                                         | Panel Build. Pokud se dialog opakuje i se správným heslem → hosting nepředává hlavičku Authorization: zkontrolovat `.htaccess` (řádek `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]`), zapsat do poznámky |          |          |
| 3.12 | D         | **Platnost:** v `ConfigurationRoot.local.php` `'valid' => '00:01'`, uložit; po 2 minutách v anonymním okně `http://localhost/build/login`                                                                                                              | „Platnost účtu z konfigurace serveru vypršela … – pro prodloužení soubor … znovu uložte“; přihlášení správným heslem neprojde                                                                                              |          |          |
| 3.13 | D         | `'valid' => '01:00'`, uložit, přihlásit znovu                                                                                                                                                                                                          | Přihlášení projde (platnost běží od nového uložení)                                                                                                                                                                        |          |          |
| 3.14 | D         | `'valid'` smazat (řádek odstranit), uložit, otevřít formulář                                                                                                                                                                                           | „… nemá platnost – doplňte 'valid' => 'hh:mm' …“; přihlášení neprojde. Pak `'valid' => '01:00'` vrátit                                                                                                                     |          |          |

## 4. Migrace

Build panel spouští migrace **po databázích** (red, auth, events): „Spusť migrace“ provede všechny čekající migrace dané
DB najednou – jednotlivě po funkcích je spustit nejde. Které migrace patří ke které funkci, ukazuje tabulka pod body;
funkce se pak zapínají přepínači.

| #   | Prostředí | Co udělat                                       | Očekávaný výsledek                                                                                                           | Výsledek | Poznámka |
| --- | --------- | ----------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | -------- | -------- |
| 4.1 |           | Panel: **Stav migrací (red)**, (auth), (events) | U každé DB: žurnál neexistuje / žádná migrace neproběhla; seznam čekajících souborů (2026…)                                  |          |          |
| 4.2 |           | **Baseline 2025 bez SQL** pro red, auth, events | Zapsáno `2025`; bez hlášky o rozdílu struktury. Hláška „…neodpovídá baseline…“ = CHYBA, opsat do poznámky a **nepokračovat** |          |          |
| 4.3 |           | **Stav migrací** pro všechny tři DB             | Žurnál existuje, `2025` zapsaný; čekají jen migrace 2026… (tabulka níže)                                                     |          |          |
| 4.4 |           | **Spusť migrace (auth)**                        | Všechny migrace auth provedené, bez chyby                                                                                    |          |          |
| 4.5 |           | **Spusť migrace (red)**                         | Bez chyby                                                                                                                    |          |          |
| 4.6 |           | **Spusť migrace (events)**                      | Bez chyby                                                                                                                    |          |          |
| 4.7 |           | **Stav migrací** pro všechny tři DB             | Žádná čekající migrace                                                                                                       |          |          |
| 4.8 |           | Otevřít úvodní stránku webu (D i S)             | Web funguje, menu se zobrazí; na S už bez chyby kontroly migrací                                                             |          |          |

| DB     | Migrace (soubor v `migrations/<db>/`)                                          | Funkce                                 |
| ------ | ------------------------------------------------------------------------------ | -------------------------------------- |
| red    | `20260101000013…17` (static, menu)                                             | redakční systém – statické stránky     |
| auth   | `20261102000001_login_token`                                                   | A2 přihlášení odkazem                  |
| auth   | `20261106000001_login_profile`, `20261106000002_registration_confirmed`        | A8 osobní jméno, A3 úklid registrací   |
| auth   | `20261110000001_role_grantors`, `20261110000002_login_profile_origin_throttle` | A9 role a přihlašování                 |
| auth   | `20261124000001_f1_media_manager`, `20261124000002_f1_registration_source`     | F1, F2 odkazy                          |
| auth   | `20261130000001_build_operator_role`                                           | ADR 003 role `build_operator`          |
| events | `20260104000003_alter_login_pro_synchro`                                       | Z4                                     |
| events | `20261116000001_d1_create_lottery`, `20261116000002_d1c_lottery_paper`         | D1, D1c losování                       |
| events | `20261117000001_g0_reset_event_data`                                           | G0 program (smaže stará data programu) |
| events | `20261122000001_r1_school_reservation`                                         | R1 rezervace                           |
| events | `20261124000001_f1_network_channel`, `20261124000002_f1_promo_link`            | F1                                     |
| events | `20261125000001_f3_promo_qr_svg`                                               | F3 QR plakáty                          |

## 5. Supervisor bez přístupu k Build panelu

| #   | Prostředí | Co udělat                                                                                                                                                                                         | Očekávaný výsledek                                               | Výsledek | Poznámka |
| --- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------- | -------- | -------- |
| 5.1 | D         | Na webu se přihlásit jako **supervisor** z baseline (heslo zná Petr, případně nastavit podle scénáře [A3–A9](A3-A6-A8-A9-test-sprava-uctu.md) P2) a v téže kartě otevřít `http://localhost/build` | Přihlašovací formulář Build panelu – supervisor přístup **nemá** |          |          |

## 6. Účet `global_role_grantor` a první role

Zapněte přepínače správy účtů (K2): `vp.registrace-emailem`, `vp.prihlaseni-odkazem`, `vp.uklid-registraci`,
`vp.zakladani-uctu`, `vp.osobni-jmeno`, `vp.sprava-roli` – bez `vp.sprava-roli` účet `global_role_grantor` neexistuje,
bez `vp.zakladani-uctu` chybí blok „Nový účet“. V Dockeru lokálně v `ConfigurationFeatures.php`; na serveru v nahrané
verzi (připraví Petr).

| #    | Prostředí | Co udělat                                                                                                                 | Očekávaný výsledek                                                                                                                                                                              | Výsledek | Poznámka |
| ---- | --------- | ------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------- | -------- |
| 6.1  |           | Hash hesla pro `global_role_grantor`: `php scripts/global-account-hash.php` (jiné heslo než v 3.1)                        | Řádek `'passwordHash' => '…',`                                                                                                                                                                  |          |          |
| 6.2  |           | V `ConfigurationRoot.local.php` sekce `roleGrantor`: `'enabled' => true`, hash z 6.1; uložit (na serveru nahrát přes FTP) | —                                                                                                                                                                                               |          |          |
| 6.3  |           | Otevřít web nepřihlášen                                                                                                   | Nahoře červený pruh „Web se nesmí používat: není vypnuté globální přidělování rolí (global_role_grantor).“                                                                                      |          |          |
| 6.4  |           | Přihlásit se na webu `global_role_grantor` se správným heslem                                                             | „Jste přihlášeni jako správce přidělování rolí z konfigurace serveru.“                                                                                                                          |          |          |
| 6.5  |           | Otevřít ADMIN ROLE přímou adresou (v DB z baseline `web/v1/page/item/695925b0b7391`); adresu zapsat do Záznamu            | Tabulka rolí obsahuje mimo jiné `auth_role_grantor`, `red_role_grantor`, `events_role_grantor`, `red_administrator`, `build_operator`; **ne** `global_role_grantor` ani `global_build_operator` |          |          |
| 6.6  |           | Otevřít ADMIN CREDENTIALS přímou adresou (baseline `web/v1/page/item/6780c42d2a6af`); adresu zapsat                       | Stránka správy účtů; v nabídce rolí je `build_operator`, není `global_role_grantor` ani `global_build_operator`                                                                                 |          |          |
| 6.7  |           | Blokem „Nový účet“ založit `t_auth_grantor` s rolí `auth_role_grantor` a vlastním e-mailem (heslo e-mailem)               | „Účet … je založený“; e-mail „Nastavení hesla“ (D: smtp4dev, S: vaše schránka); heslo nastavit                                                                                                  |          |          |
| 6.8  |           | Totéž `t_build` s rolí `build_operator`                                                                                   | Účet založen, heslo nastaveno                                                                                                                                                                   |          |          |
| 6.9  |           | Odhlásit se; přihlásit `t_auth_grantor` a otevřít ADMIN CREDENTIALS                                                       | Účty spravuje; v nabídce rolí je `build_operator`                                                                                                                                               |          |          |
| 6.10 |           | Přihlásit se na webu jako `t_build` a v téže kartě otevřít `/build`                                                       | Panel Build **bez dalšího přihlášení** (role `build_operator` ze session webu)                                                                                                                  |          |          |

## 7. Vypnutí účtů z konfigurace

| #   | Prostředí | Co udělat                                                                                                   | Očekávaný výsledek                                                    | Výsledek | Poznámka |
| --- | --------- | ----------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- | -------- | -------- |
| 7.1 |           | V `ConfigurationRoot.local.php` obě sekce `'enabled' => false`, uložit / nahrát                             | —                                                                     |          |          |
| 7.2 |           | Web nepřihlášen                                                                                             | Červený pruh o `global_role_grantor` zmizel                           |          |          |
| 7.3 |           | Přihlásit `global_role_grantor`                                                                             | „Neplatné přihlášení!“                                                |          |          |
| 7.4 |           | V anonymním okně `/build` (D: http – formulář; https / S – dialog), `global_build_operator` a heslo         | Přihlášení neprojde; text „Účet z konfigurace serveru není zapnutý …“ |          |          |
| 7.5 |           | Přihlášen `t_build` na webu → `/build`                                                                      | Panel Build (přístup zůstává uživateli s rolí)                        |          |          |
| 7.6 | S         | Soubor `ConfigurationRoot.local.php` na serveru: nechat s `'enabled' => false`, nebo smazat (rozhodne Petr) | Zapsat do poznámky, jak bylo naloženo                                 |          |          |

## 8. Úklid a předání pro P1

| #   | Prostředí | Co udělat                                                                                                                                       | Očekávaný výsledek                    | Výsledek | Poznámka |
| --- | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------- | -------- | -------- |
| 8.1 |           | Pro P1 nastavit přepínače jako 1. vydání: `vp.profil-dokumenty` a `vp.zajem-email` zapnuté, ostatní (i přepínače správy účtů z části 6) vypnuté | Web funguje; účty z části 6 zůstávají |          |          |
| 8.2 | D         | Zálohu z 1.1 si ponechat; DB po N1 nemazat – P1 navazuje                                                                                        | —                                     |          |          |
