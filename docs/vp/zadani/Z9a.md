# Z9a Přístupy k DB mimo git: `ConfigurationCredentials.local.php`

- **Větev roadmapy:** Z Základ (viz [ROADMAP.md](../ROADMAP.md))
- **Issue:** #92 (souvisí #55 Z9)
- **Řešitel:** Claude
- **Stav zadání:** návrh (4. 12. 2026)

## Cíl

Produkční přístupy k databázím (host, název DB, uživatel, heslo) nejsou v gitu. Na serveru jsou v jednom souboru
mimo git, na vývoji platí výchozí hodnoty z gitu. Testovací nasazení na subdoméně (VYDANI.md) se napojí na své DB
jen tímto souborem, bez úprav `Configuration*.php`.

## Rozsah

- Patří sem:
  - nový soubor `app/Site/<Site>/ConfigurationCredentials.local.php` (v `.gitignore`), vzor `ConfigurationCredentials.local.php.example` v gitu,
  - načítání jednou při startu (vzor `Configuration\RootLocalConfiguration`) a přístup `Configuration\Credentials::db('<db>', '<klíč>', <výchozí>)`,
  - NajdiSi: všechny přístupy k DB –
    - auth (`ConfigurationAuth`: `auth.db.connection.*`, `auth.db.account.everyone.*`),
    - red / web (`ConfigurationRed`: `red.db.*`, `web.db.account.*`),
    - events (`ConfigurationEvents`: `dbEvents.db.connection.*`; účet `events.db.account.everyone.*` je dnes natvrdo
      ve sdíleném `src/Container/EventsModelContainerConfigurator.php` – přesunout do `ConfigurationEvents` a odtud do souboru),
    - build (`ConfigurationBuild`: `build.db.user.*`, `build.config.users.*`),
  - chování na produkci bez souboru nebo bez klíče: jasná chyba při startu (ne tichý pokus o připojení s vývojovými hodnotami),
  - dokumentace: `docs/vp/SETUP.md`, `docs/vp/VYDANI.md` (krok „Konfigurace pro subdoménu“ nahradí soubor), README u `.example`.
- Nepatří sem:
  - ostatní sites (Grafia, OtevreneAteliery, TydenZdravi, VeletrhPrace) – stejný postup později, každá site zvlášť,
  - přístupy k SMTP (heslo je dnes ve veřejném balíku `pes/pes-mail`, `Pes\Mail\ParamsTemplates`) – samostatně po úpravě `pes-mail`,
  - účty `roleGrantor` / `buildOperator` – zůstávají v `ConfigurationRoot.local.php` (dočasný soubor, po založení webu se maže),
  - `.env` a Docker – Z9b.

## Závislosti

Nic. Vhodné dokončit před 1. vydáním (#168): nové DB na subdoméně dostanou rovnou nové účty a hesla jen v souboru.

## Databáze

Bez změn schématu. **Provozní krok mimo kód:** hesla k produkčním DB jsou ve veřejném repozitáři i v jeho historii –
po nasazení Z9a je změnit (nové DB pro 1. vydání založit rovnou s novými účty).

## Rozhraní

Soubor (vrací pole, PHP – ani v dosahu prohlížeče se nevypíše):

```php
<?php
// app/Site/NajdiSi/ConfigurationCredentials.local.php – jen na serveru, nikdy do gitu
return [
    'db' => [
        'auth'   => ['host' => '127.0.0.1', 'name' => '…', 'everyone' => ['user' => '…', 'password' => '…']],
        'red'    => ['host' => '127.0.0.1', 'name' => '…',
                     'everyone' => [...], 'authenticated' => [...], 'administrator' => [...]],
        'events' => ['host' => '127.0.0.1', 'name' => '…', 'everyone' => [...]],
        'build'  => ['upgrader' => [...], 'everyone' => [...], 'authenticated' => [...], 'administrator' => [...]],
    ],
];
```

- `Configuration*.php`: místo `PES_RUNNING_ON_PRODUCTION_HOST ? '<produkční>' : '<vývojová>'` volání
  `Credentials::db('red', 'everyone.password', 'na_everyone')` – výchozí (vývojová) hodnota zůstává v gitu.
- Na produkci (`PES_RUNNING_ON_PRODUCTION_HOST`) se výchozí hodnoty nepoužijí: chybí-li soubor nebo klíč, start skončí
  výjimkou s textem, který soubor a klíč chybí (bez hodnot).
- Mimo produkci soubor volitelný – může přepsat výchozí hodnoty (např. WAMP s jinými účty).
- Proměnné prostředí soubor nepřepisují (Docker používá výchozí vývojové hodnoty jako dnes).

## Přepínač

Není (konfigurace, ne funkce webu). Na vývoji bez souboru se nic nemění.

## Akceptační kritéria

1. V `app/Site/NajdiSi/Configuration*.php` ani v `src/` nejsou produkční jména DB, uživatelé ani hesla.
2. Vývoj (Docker, WAMP) bez souboru funguje beze změny.
3. Produkce se souborem se připojí ke všem DB (auth, red, events) a Build panel ke svým účtům.
4. Produkce bez souboru nebo s chybějícím klíčem: chybová stránka / log s názvem chybějícího klíče, žádné připojení.
5. `.gitignore` obsahuje `app/Site/*/ConfigurationCredentials.local.php`; `.example` popisuje všechny klíče.
6. Ostatní sites se chovají jako dřív.

## Testy

- Unit: načtení souboru (chybí / neplatný formát / chybí klíč), výchozí hodnoty mimo produkci, výjimka na produkci;
  žádný produkční řetězec v `ConfigurationAuth|Red|Events|Build` (test procházející pole konfigurace s `PES_RUNNING_ON_PRODUCTION_HOST` = false a true).
- Ruční: Docker bez souboru (registrace, přihlášení, Build panel); testovací doména se souborem (N1 – krok nasazení).

## Stav a další krok

Návrh zadání (4. 12. 2026), čeká na schválení Petrem.

## Otevřené otázky

- Mají být v souboru i host a název DB (umožní subdoménu bez úprav kódu – navrhuji ano), nebo jen uživatel a heslo?
- Kdo kromě Petra soubor na serveru spravuje a jak se předává (mimo git, mimo e-mail)?
