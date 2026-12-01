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
2. **účet `global_build_operator` jen v konfiguraci** (pseudorole, nikdy v DB, nejde přidělit) –
   `app/Site/<Site>/ConfigurationRoot.local.php`, sekce `buildOperator`, hash `php scripts/global-account-hash.php`
   (stejný skript pro oba účty), po zásahu `enabled => false` nebo smazat soubor. **`'valid' => 'hh:mm'`** (povinné):
   účet platí jen tuto dobu od poslední změny souboru (čas souboru na serveru) – pojistka proti zapomenutí. Ověření jen proti hashi, bez DB a bez přepínačů:
   - **B2 – HTTP Basic auth:** na produkčním serveru (`PES_RUNNING_ON_PRODUCTION_HOST`) vždy, jinde při HTTPS;
   - **B1 – formulář `/build/login`:** jen mimo produkci bez HTTPS (např. WAMP); přihlášení se uloží do session jako
     pseudorole `global_build_operator`, odhlášení `POST /build/logout`.

Supervisor k `/build` přístup nemá.

Soubor `ConfigurationRoot.local.php` má sekce (čte `Configuration\RootLocalConfiguration`):

```php
return [
    'roleGrantor'   => ['enabled' => false, 'loginName' => 'global_role_grantor',   'passwordHash' => ''],
    'buildOperator' => ['enabled' => false, 'loginName' => 'global_build_operator', 'passwordHash' => '', 'valid' => '02:00'],
];
```

## Implementace

- `Build\Middleware\BuildAccess\BuildAccess` – místo `Firewall` ve stacku `/build` (před `UnlockStatus`).
- `Build\Service\Access\BuildAccessPolicy` – režim B1/B2, role ze session, čtení Basic auth (i z `HTTP_AUTHORIZATION` /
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

- **Ničivé akce na produkci zakázané:** `dropdb`, `droptables`, `dropusers`, `import`, `make`, `convert` vrátí na produkčním
  serveru (`PES_RUNNING_ON_PRODUCTION_HOST`) 403 pro všechny účty; panel tlačítka nezobrazí
  (`BuildAccessPolicy::FORBIDDEN_ON_PRODUCTION`, kontrola v `BuildAccess`). Platí i pro testovací subdoménu na produkčním
  serveru – konstanta se řídí jménem stroje, ne doménou.
- **Testovací e-mail v Build panelu:** `POST /build/testmail` (dřív `auth/v1/testmail` bez přihlášení) – stejný přístup
  jako ostatní akce `/build` (Basic auth na produkci a při HTTPS, jinak formulář). Příjemci: `testmail.to` v MailSettings.

## Další možné kroky (nerozhodnuto)

- Varování na webu, dokud je účet zapnutý (jako u `global_role_grantor`). Povolené IP adresy se nedělají (Petr, 30. 11.).
