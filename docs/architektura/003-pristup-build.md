# ADR 003: Přístup k Build panelu `/build` – role build_operator a účet z konfigurace

- **Stav:** přijato (Petr, 30. 11. 2026).
- **Týká se:** stack `/build` (`SelectorItems`), modul Build, A9 (konfigurace účtů jen na serveru), vydání (`docs/vp/VYDANI.md`).

## Kontext

- `/build` chránil `Firewall(HasRole(SUPERVISOR))` – dočasné řešení, které přežilo. Supervisor má zůstat jen pro editaci
  (včetně MenuSupervisor), ne pro správu DB.
- Přihlašovací formulář je jen na `/web`. Na produkčním serveru `MigrationDriftMiddleware` (`/web`, `/`) při čekající migraci
  nebo chybějícím žurnálu vyhodí výjimku → bez migrací není web, bez webu není přihlášení, bez přihlášení není `/build`.
- Přihlášení účtem z DB může selhat i samo – nový kód čte auth DB před migracemi.

Zvažované možnosti (návrh 30. 11.): dočasně vypnout Firewall (nebezpečné), účet jen v konfiguraci (zvoleno), přihlášení
supervisorem z DB v `/build` (závisí na auth DB), Basic auth v Apache `.htaccess` (závisí na hostingu), CLI (hosting má jen FTP).

## Rozhodnutí

Přístup k `/build` má:

1. **uživatel webu s rolí `build_operator`** (řádek v tabulce `role`, migrace `auth/20261130000001_build_operator_role.sql`);
   přiděluje ji `global_role_grantor` / `auth_role_grantor` (A9, přepínač `vp.sprava-roli`). Supervisor (matice A6) ji přidělit nesmí;
2. **účet `global_build_operator` jen v konfiguraci** (nikdy v DB; v session má roli `build_operator` – od 1. 12. 2026 bez vlastní pseudorole) –
   `app/Site/<Site>/ConfigurationRoot.local.php`, sekce `buildOperator`, hash `php scripts/global-account-hash.php`
   (stejný skript pro oba účty), po zásahu `enabled => false` nebo smazat soubor. **`'valid' => 'hh:mm'`** (povinné):
   účet platí jen tuto dobu od poslední změny souboru (čas souboru na serveru) – pojistka proti zapomenutí. Ověření jen proti hashi, bez DB a bez přepínačů:
   - **B2 – HTTP Basic auth:** na produkčním serveru (`PES_RUNNING_ON_PRODUCTION_HOST`) vždy, jinde při HTTPS;
   - **B1 – formulář `/build/login`:** jen mimo produkci bez HTTPS (např. WAMP); přihlášení se uloží do session s rolí
     `build_operator` (do 1. 12. 2026 pseudorole `global_build_operator`), odhlášení `POST /build/logout`.

Supervisor k `/build` přístup nemá.

Soubor `ConfigurationRoot.local.php` má sekce (čte `Configuration\RootLocalConfiguration`):

```php
return [
    'roleGrantor'   => ['enabled' => false, 'loginName' => 'global_role_grantor',   'passwordHash' => ''],
    'buildOperator' => ['enabled' => false, 'loginName' => 'global_build_operator', 'passwordHash' => '', 'valid' => '02:00'],
];
```

## Implementace

- `Firewall\Middleware\OperatorAccess\OperatorAccess` (do 1. 12. `Build\Middleware\BuildAccess\BuildAccess`) – místo `Firewall`
  ve stacku `/build` (před `UnlockStatus`); oblast popisuje `OperatorArea`.
- `Firewall\Middleware\OperatorAccess\OperatorAccessPolicy` (dřív `Build\Service\Access\BuildAccessPolicy`) – režim B1/B2, role ze session, čtení Basic auth (i z `HTTP_AUTHORIZATION` /
  `REDIRECT_HTTP_AUTHORIZATION`), kontrola původu POST.
- `Build\Service\Access\GlobalBuildOperator` – účet z konfigurace (`ConfigurationBuild::build()['buildOperator']`).
- `.htaccess`: `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]` – Apache s PHP jako CGI/FPM jinak hlavičku
  Authorization do PHP nepředá.
- Bezpečnost: POST do `/build` jen ze stejného webu (`Sec-Fetch-Site`, jinak `Origin` / `Referer`) – prohlížeč posílá
  Basic auth i na požadavky z cizích stránek (CSRF); neúspěšné přihlášení = záznam do `error_log` a zpoždění 1 s.

## Důsledky

- Na novém nasazení (nové DB bez žurnálu) lze migrace spustit přímo na serveru – bez funkčního webu.
- Ostatní sites: `/build` už nepustí supervisora; přístup má role `build_operator` (po migraci auth) nebo účet z konfigurace,
  pokud ho site v `ConfigurationBuild` načítá (zatím jen NajdiSi).
- Výpadek předání hlavičky Authorization na hostingu = `/build` na produkci jen pro uživatele s rolí `build_operator`
  přihlášeného na webu (funguje jen, když web běží).
- `.htaccess` je produkční soubor (Z13) – řádek pro Authorization zachovat při slučování.

## Doplnění 1. 12. 2026 (Petr, #201)

- **Jeden firewall pro oblasti operátora:** přístupový kód z Build přesunut do modulu Firewall –
  `Firewall\Middleware\OperatorAccess\{OperatorAccess, OperatorAccessPolicy, OperatorArea}`. Middleware dostane oblast
  (`OperatorArea::build()`, `OperatorArea::authMail()`): segment URL, název (realm Basic auth, nadpis formuláře, texty, log),
  roli a akce zakázané na produkci. Obě oblasti mají stejnou roli `build_operator`.
- **Jedna role `build_operator`:** pseudorole `global_build_operator` zrušena. Účet `global_build_operator` z konfigurace
  dostane v session roli `build_operator` stejně jako uživatelé z DB (`Build\Service\Access\GlobalBuildOperator` zůstává v Build
  a ověřuje heslo účtu z konfigurace). Na rozdíl od `global_role_grantor` tu není víc stupňů oprávnění.
- **Pořadí kontrol:**
  1. role `build_operator` v session (uživatel z DB přihlášený na webu nebo účet z konfigurace přihlášený formulářem) –
     požadavek projde beze změny, bez Basic auth i formuláře;
  2. jinak HTTPS nebo produkce: HTTP Basic auth účtem z konfigurace – ověřuje se v každém požadavku, **session se nemění**
     (přihlášení na webu zůstane);
  3. jinak HTTP mimo produkci: formulář `/<segment>/login` – přihlášení **nahradí uživatele v session**; je-li v session jiný
     uživatel, formulář upozorní, že se odhlásí z webu (Petr: rozdíl proti Basic auth je technický, ponechat).
  Přihlašování uživatelů webu tím není omezené na jméno a heslo: firewall se ptá jen na roli v session, Basic auth a formulář
  jsou záložní cesta pro účet z konfigurace.
- **E-maily – `/authmail` a kampaně `/sendmail`:** `GET /authmail` (formulář testovacího e-mailu a odkaz na schránky),
  `POST /authmail/v1/testmail` (`RegistrationControler::testMail`, dřív `POST /auth/v1/testmail` bez přihlášení – ověření HTML
  e-mailů auth v reálných poštovních klientech). Kampaně jsou znovu na `POST /sendmail/v1/{validate|campaign|send}/:campaign`
  (`Sendmail\…\MailControler`). Přístup ke kampaním je `OperatorAccess` (`OperatorArea::sendMail`, role `build_operator`
  nebo HTTP Basic `global_build_operator`). Starý firewall supervisor se nevrací – supervisor přístup nemá.
  `/authmail` při vypnutém testovacím režimu pošty hlídá stejný operátorský přístup jako dřív.
  Při zapnutém testovacím režimu (`ConfigurationMail.local.php`, `'enabled' => true`) smí společný účet testerů
  přes HTTP Basic (realm `Schránky testovací pošty`, jiný než operátor) číst schránky a označit zprávu za přečtenou.
  Tester nesmí mazat, posílat testmail ani volat kampaně. Účet testera při vypnutém režimu neplatí.
  Middleware `Auth\Middleware\AuthMail\AuthMail` a `Sendmail\Middleware\Sendmail\Sendmail`,
  katalogy `AuthMailRouteCatalog` a `SendmailRouteCatalog`.
  Stack `/authmail` musí být v `SelectorItems` **před** `/auth` (Selector vybírá první prefix, kterým cesta začíná).
- **Staré akce `/build` na produkci zakázané:** celý blok pod nadpisem „Panel“ až po „Migrace databází“ —
  `listconfig`, `createdb`, `dropdb`, `createusers`, `dropusers`, `droptables`, `import`, `make`, `convert` —
  vrátí na produkčním serveru (`PES_RUNNING_ON_PRODUCTION_HOST`) 403 pro všechny účty; panel tlačítka nezobrazí.
  Platí i pro testovací subdoménu na produkčním serveru – konstanta se řídí jménem stroje, ne doménou.
  Migrace (`/build/migrations/*`) zůstávají povolené.

## Další možné kroky (nerozhodnuto)

- Varování na webu, dokud je účet zapnutý (jako u `global_role_grantor`). Povolené IP adresy se nedělají (Petr, 30. 11.).
