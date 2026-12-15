# Z1b Úplná synchronizace účtů auth → events pro administrátory, role v events

- **Větev roadmapy:** Z Základ (viz [ROADMAP.md](../ROADMAP.md)); navazuje na Z1 (#41)
- **Issue:** #249
- **Řešitel:** Claude
- **Stav zadání:** schváleno (Petr, 9. 12. 2026)

## Cíl

Administrátor events vidí v seznamech účtů (přiřazení zástupce firmě, zapojení testerů do zkušebního losování…) i účty,
které se po registraci ještě nepřihlásily, a seznam zástupců obsahuje jen účty s rolí `representative`.

## Výchozí stav (9. 12. 2026)

- Řádek v `events.login` vzniká v middleware `ValidateUser` jen pro **přihlášeného** uživatele při jeho vlastním požadavku
  do modulu events (Z1). Ostatní účty se do `events.login` dostanou jen po stisku tlačítka **Synchro**
  (`POST events/v1/synchro` → `POST auth/v1/synchro`): auth vrátí `addItems` / `remItems`, events chybějící přidá
  a přebývající označí `deleted_due_to_auth = 1` (a přejmenuje). Logika je v kontroléru `Events\…\SynchroControler::synchro`.
- A6 (`Auth\Service\EventsLoginWriter`) zapisuje účet založený administrátorem do `events.login` přímo z auth – přímý
  zápis do DB events (v rozporu s rozhodnutím 6. 12.: moduly do cizí DB nesahají).
- `events.login` nemá roli; `events/admin/admin-representative` nabízí v selectu všechny účty z `events.login`.
- `auth/v1/synchro` a `auth/v1/validuser` přijmou volání od kohokoli – `synchro` vrátí seznam všech přihlašovacích jmen.
  `validuser` spadne pro neexistující účet (`getLoginName()` na `null`).
- Nález z testu P1 (9. 12.): zástupce, který se nepřihlásil, nešel přiřadit firmě.

Poznámka k počtu požadavků: synchronizace neznamená další požadavek prohlížeče. Během jednoho požadavku (GET stránky)
server events zavolá server auth (`file_get_contents`) a teprve pak stránku sestaví – prohlížeč dělá pořád jeden request.

## Rozsah

- Patří sem:
  1. **Služba:** logika Synchro z kontroléru do `Events\Service\LoginService::synchronizeWithAuth(): SyncResult`
     (přidané, označené, změněné role, chyba spojení). Tlačítko Synchro ji jen volá.
  2. **Automaticky pro administrátory:** middleware `ValidateUser` po ověření přihlášeného uživatele zavolá
     `synchronizeWithAuth()`, když má uživatel roli ze seznamu „administrátorských“ rolí (konfigurace, zatím jen
     `events_administrator` – rozhodnutí Petra 9. 12.), a to nejvýš jednou za
     `syncIntervalSeconds` (konfigurace, výchozí 60 s; čas poslední synchronizace v session – `Security::setInfo`).
     Ostatní uživatelé beze změny (jen vlastní účet, Z1).
  3. **Role v events:** `auth/v1/synchro` vrací úplný seznam `{login_name: role}` (rozdíl si spočítá events); events
     ukládá roli do `events.login.auth_role` a při synchronizaci ji aktualizuje. `ValidateUser` aktualizuje roli
     přihlášeného uživatele (z odpovědi `validuser`).
  4. **Seznam zástupců:** `admin-representative` nabízí jen účty s `auth_role = representative` a `deleted_due_to_auth = 0`.
  5. **`auth/v1/validuser`:** vrací i roli; pro neexistující účet `invalidUser` bez pádu.
  6. **Ochrana rozhraní – sdílené tajemství:** náhodný řetězec (32 bajtů, hex) v konfiguraci auth i events (soubory
     `.local.php` mimo git; se Z9a v `ConfigurationCredentials.local.php`). Events ho posílá při volání ze serveru na
     server v hlavičce `X-Auth-Sync-Key` (HTTPS); auth porovná `hash_equals`, při neshodě 403 bez dat. Hodnota chybí:
     na produkci auth odmítne vše, ve vývoji / Dockeru volání pustí. Tajemství nikdy do logu ani odpovědi. Výměna =
     nová hodnota v obou konfiguracích. Se Z12 (auth na jiné doméně) lze bez změny rozhraní zpevnit na HMAC z těla
     a času (ochrana proti zopakování zachyceného požadavku).
  7. **Výpadek auth:** stránka se sestaví s dosavadními daty, administrátor uvidí upozornění (jako dnes
     `reportFailedHttpSync`); další pokus až po intervalu.
- Nepatří sem:
  - push z auth do events (registrace, změna role) – se Z12 (#68),
  - odstranění přímého zápisu A6 `EventsLoginWriter` – se Z12 / #233 (po Z1b je zbytečný, stačí ho pak vypustit),
  - adresa auth z konfigurace, timeouty (Z12, #68).

## Závislosti

V `master-vp`: Z1, A6, B1 (zkušební losování používá `events.login`). Z9a (#92) není podmínkou – tajemství dočasně
v `.local.php` konfigurace modulů.

## Databáze

- events `migrations/events/YYYYMMDDHHMMSS_z1b_login_auth_role.sql`:
  `ALTER TABLE login ADD COLUMN auth_role VARCHAR(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NULL DEFAULT NULL`
  (MySQL i MariaDB, jen přidání). Stávající řádky NULL, doplní první synchronizace.
- Návrat zpět: sloupec zůstane nevyužitý; kód bez sloupce nefunguje (hydrátor) – migrace před kódem.

## Rozhraní

- `POST auth/v1/synchro` – vstup se nemění (seznam jmen z events se už nepotřebuje, může zůstat prázdný),
  výstup `{"logins": {"jmeno": "role", …}}`; hlavička `X-Auth-Sync-Key`.
- `POST auth/v1/validuser` – výstup `{"validFromAuth": "validUser"|"invalidUser", "role": "…"|null}`; hlavička `X-Auth-Sync-Key`.
- `POST events/v1/synchro` (tlačítko) – beze změny chování, volá službu, flash s počty (přidáno / označeno / role změněna).
- `Events\Model\Entity\Login` + hydrátor + Dao: `authRole`.
- `events/admin/admin-representative/template.php` – select jen zástupci.
- Konfigurace: `ConfigurationEvents::loginSync()` – `adminRoles`, `syncIntervalSeconds`; tajemství v konfiguraci auth i events.

## Přepínač

Bez nového přepínače: oprava chování stávající funkce (přiřazení zástupce) a ochrana rozhraní. Automatickou
synchronizaci pro administrátory lze vypnout prázdným seznamem `adminRoles`.

## Akceptační kritéria

1. Zaregistrovaný účet, kterému auth nastaví roli `representative` a který se nepřihlásil, uvidí administrátor events
   v selectu `admin-representative` nejpozději po `syncIntervalSeconds` (nebo hned po Synchro).
2. Účet s jinou rolí v selectu zástupců není; účet smazaný v auth je po synchronizaci `deleted_due_to_auth = 1`.
3. Návštěvník ani zástupce nespouští úplnou synchronizaci (jen ověření vlastního účtu jako dnes).
4. `auth/v1/synchro` a `auth/v1/validuser` bez správného tajemství na produkci vrátí 403; `validuser` s neexistujícím
   jménem vrátí `invalidUser`.
5. Při nedostupném auth se stránka administrátora zobrazí s dosavadními daty a upozorněním.

## Testy

- Unit: výpočet rozdílu (přidat / označit / změnit roli) v `LoginService`, interval synchronizace, kontrola tajemství.
- Integrační: `LoginService::synchronizeWithAuth()` s podvrženou odpovědí auth proti testovací DB events
  (přidání, označení, role, opakované spuštění beze změn).
- Ruční: P1 bod 2.x – zástupce, který se nepřihlásil, jde přiřadit firmě; scénář doplním do `docs/vp/testy/P1-…`
  nebo samostatně `docs/vp/testy/Z1b-…`.

## Stav a další krok

15. 12. 2026 – po nasazení #283 na revoluce.org zůstala na stránkách s kaskádou jedna chyba za minutu: první požadavek
kaskády volal auth, zatímco ostatní držely PHP procesy (ValidateUser běží před UnlockStatus, tedy se zámkem session).
Změna (Petr, varianta 1): následné požadavky stránky (`SessionUnlockPolicy::isFollowUpRequest()`, hlavička `X-Cascade`)
auth nevolají; ověření i synchronizaci administrátora dělá jen hlavní požadavek stránky. Rozpoznání v jednom
middleware pro všechny moduly: samostatné issue `architektura` (varianta 2).

14. 12. 2026 – doplněk po nasazení na testovací doménu (revoluce.org, Petr): volání events → auth vypršelo (10 s na
každý požadavek do events, série hlášek). Změny (pokyn Petra 14. 12.):
- ověření přihlášeného uživatele u auth (`auth/v1/validuser`) nejvýš jednou za `validateIntervalSeconds` (NajdiSi 60 s,
  výsledek v session, i po výpadku – další pokus a hláška až po intervalu); bez konfigurace jako dřív (každý požadavek);
- `timeoutSeconds` NajdiSi 3 s (výchozí beze změny 10);
- volitelná adresa auth `authBaseUrl` (+ hlavička `authHost`) v `ConfigurationEvents::loginSync()` – vnitřní adresa,
  když hosting nepustí volání sám na sebe, později samostatná doména auth; prázdná = adresa z požadavku (jako dřív).

9. 12. 2026 – zadání schváleno (Petr). Implementace ve větvi `vp/z1b-zadani` (PR #250):
- migrace events `20261209000002_z1b_login_auth_role` (`login.auth_role`),
- auth: `Auth\Service\AuthSyncService` (účty a role z `login` + `credentials`), `SynchroControler` (synchro vrací
  `logins` {jméno: role} + kvůli souběhu dřívější `addItems`/`remItems`; validuser vrací roli a nepadá), kontrola
  tajemství `Access\AuthSync\AuthSyncKey` (`ConfigurationAuth::auth()['authSync']`, na produkci NajdiSi povinné),
- events: `Events\Service\LoginSync\{LoginSyncConfig, AuthSyncClient}` (`ConfigurationEvents::loginSync()`, tajemství
  v hlavičce `X-Auth-Sync-Key`, timeout, port z adresy požadavku), `LoginService::synchronizeWithAuth()`,
  `ValidatingService` (role přihlášeného, úplná synchronizace pro `adminRoles` nejvýš jednou za 60 s, při výpadku
  upozornění), `SynchroControler` (tlačítko jen pro administrátora events, flash s počty),
- `admin-representative`: select jen platné účty s `auth_role = representative`,
- tajemství: sekce `authSync` v `ConfigurationRoot.local.php` (vzor `.example`), krok ve `VYDANI.md`,
- testy: unit `AuthSyncKeyTest`, `LoginSyncConfigTest`, `AuthSyncClientTest`, `LoginServiceSyncTest`, `ValidatingServiceTest`.
Další krok: ruční ověření v Dockeru (migrace, nový zástupce bez přihlášení → v selectu do minuty / po Synchro), revize PR.

## Rozhodnutí (Petr, 9. 12. 2026)

1. Automatická úplná synchronizace jen pro roli `events_administrator`. `supervisor` je role pro editaci celého stromu
   menu v modulu red (název historický), role `*_role_grantor` mají oprávnění jen k přidělování rolí v auth. Seznam
   zůstává v konfiguraci pro budoucí role.
2. Interval 60 s – synchronizace přihlášeného administrátora nejvýš jednou za 60 s (čas poslední v session); účty
   administrátorů se rychle nemění, tlačítko Synchro zůstává pro „hned“.
3. Sdílené tajemství zavést hned (bod 6 Rozsahu).
4. Role se ukládá do `events.login.auth_role`.
