# Testovací režim pošty

Návod pro toho, kdo nasazuje a zkouší web na hostingu. Popisuje chování, které je v `master-vp` po sloučení [#343](https://github.com/grafiaware/web/pull/343) a [#344](https://github.com/grafiaware/web/pull/344), včetně pozdějšího rozdělení na schránky podle příjemců.

Produkční Veletrh práce běží jako site **NajdiSi**. Soubor `app/Site/NajdiSi/ConfigurationMail.local.php` patří jen na **testovací kopii** webu. Na produkční složce musí režim zůstat vypnutý.

## Proč režim existuje

Testovací nasazení běží na stejném sdíleném hostingu jako produkce: jiná subdoména, tři nové databáze s **kopií aktuálních produkčních dat**. Adresy v té kopii jsou skutečné adresy návštěvníků, vystavovatelů a organizátorů.

Na tomto hostu nelze nainstalovat mail catcher ani poslouchat SMTP. Jakmile `mail.paramsname` ukazuje na funkční SMTP hostingu, zpráva odejde na adresy z databáze, pokud ji testovací režim nezachytí nebo nepřepíše.

Stávající ochrana `MailSettings` přepisuje jen **pevné** skupiny příjemců (`mail.recipients`) a jen když `PES_RUNNING_ON_PRODUCTION_HOST` je false. Testovací subdoména na produkčním stroji tuto konstantu zapne, takže i pevné skupiny jdou na skutečné adresy. Adresy z databáze a formulářů `MailSettings` nepřepisuje v žádném prostředí.

Testovací režim pošty proto zachytí nebo přepíše **každou** zprávu, kterou aplikace posílá přes společné odesílání. Cíl: projít toky s e-mailem a nedoručit nic na skutečné adresy z kopie databáze.

Přepínač je serverový soubor mimo git. Nezávisí na `PES_RUNNING_ON_PRODUCTION_HOST`.

## Kdy je režim vypnutý

Režim je vypnutý, dokud ho nezapne soubor na serveru:

- soubor `app/Site/NajdiSi/ConfigurationMail.local.php` **chybí**, nebo
- soubor existuje a má `'enabled' => false`.

V gitu je jen vzor `app/Site/NajdiSi/ConfigurationMail.local.php.example` s `'enabled' => false`. Samotný `ConfigurationMail.local.php` je v `.gitignore` (`app/Site/*/ConfigurationMail.local.php`). Deploy ho nenahrává (`*.local.php`). Na server ho nahrajte ručně, stejně jako `ConfigurationRoot.local.php`.

Při vypnutém příznaku jde pošta jako dřív: příjemci z databáze a z `MailSettings`, původní předmět a HTML. Schránka zachycení se neplní, allowlist se nespouští a na stránkách NajdiSi chybí žlutý pruh. Podrobnosti níže v části „Co zůstane, když je příznak vypnutý“.

## Zapnutí na testovací kopii

1. Zkopírujte `app/Site/NajdiSi/ConfigurationMail.local.php.example` jako `app/Site/NajdiSi/ConfigurationMail.local.php` **jen ve složce testovací kopie**.
2. Nastavte `'enabled' => true`. Ostatní klíče nechte, dokud nepotřebujete kontrolu SMTP a poštovního klienta.
3. Soubor musí vracet pole. Jinak odeslání skončí chybou a stránka `/authmail` hlásí chybu konfigurace.

Výchozí hodnoty ve vzoru:

| Klíč | Výchozí hodnota ve vzoru | Význam |
|---|---|---|
| `enabled` | `false` | Zapnutí režimu. Bez `true` se ostatní klíče nepoužijí. |
| `mode` | `capture` | Režim: `capture`, `rewrite-c`, nebo `rewrite-b`. |
| `rewriteDomain` | `digikurzy.cz` | Cílová doména pro `rewrite-b`. |
| `fixedTo` | `webtest@digikurzy.cz` | Jediná schránka pro `rewrite-c`. |
| `allowlist` | `[]` | Další povolené adresy. Prázdné pole = výchozí pravidlo daného režimu. |
| `replyTo` | `rewrite` | `rewrite` přepíše Reply-To stejně jako ostatní adresy; `clear` Reply-To vyprázdní a původní hodnotu nechá jen v banneru. |
| `maxMessages` | `200` | Kolik zachycených zpráv úložiště podrží, dohromady za všechny schránky. Starší se smažou. Hodnota menší než 1 se bere jako 200. |
| `captureDirectory` | zakomentováno | Volitelná absolutní cesta úložiště mimo `public/`. |
| `testerLoginName` | `mail_tester` | Společné přihlašovací jméno testerů ke schránkám. Platí jen při `'enabled' => true`. |
| `testerPasswordHash` | prázdné | Hash hesla testerů (`php scripts/global-account-hash.php`). Prázdný hash účet vypne. Heslo do gitu nepatří. |

Když `mode` ve zapnutém souboru chybí nebo je prázdný, použije se `capture`. Neznámý režim odeslání zastaví.

Na stránkách NajdiSi se při zapnutém režimu ukáže žlutý pruh: testovací režim je zapnutý, zpráva neodešla příjemci z databáze, zachycené zprávy jsou na `/authmail/schranky`.

## Výchozí režim `capture`

`capture` je výchozí zapnutý režim. Zpráva se **uloží do souborů a neodešle**. SMTP se nevolá. Aplikace po úspěšném zápisu pokračuje stejně jako po odeslaném mailu, takže tok (registrace, potvrzení, zájem o pozici) jde dokončit z odkazu v těle zprávy.

Ukládá se původní From, To, CC, BCC, Reply-To, předmět, HTML a přílohy. Jedna zpráva je složka s `meta.json`, `body.html` a přílohami `att-N`, po označení za přečtenou také `read.json`. Když zápis selže, odeslání spadne: aplikace nesmí hlásit úspěch, když zpráva nikde není.

Výchozí úložiště u NajdiSi je `_www_na_logs/MailCapture` (vedle logů webu). Jinou cestu zadáte klíčem `captureDirectory`. Úložiště nesmí ležet pod `public/`.

Tento režim ověří tok aplikace, obsah zprávy a odkazy v těle. Doručení přes SMTP hostingu a vzhled v poštovním klientovi ověříte až v `rewrite-c` nebo `rewrite-b`.

## Schránky `/authmail/schranky`

Zachycené a odmítnuté zprávy prohlížíte na `/authmail/schranky`. Odkaz je i na `/authmail`. Dřívější adresa `/authmail/schranka` na tuto stránku přesměruje.

`/authmail` slouží k testování a ke čtení zachycené pošty. Kampaně (`validate`, `campaign`, `send`) jsou na `/sendmail`
a zůstávají jen pro operátora.

Když je testovací režim **vypnutý**, přístup je stejný jako u `/build`:

- uživatel webu s rolí `build_operator`, nebo
- účet `global_build_operator` z `ConfigurationRoot.local.php` (na produkčním serveru HTTP Basic auth).

Operátor i tehdy může prohlížet dřív zachycené zprávy, mazat je a odeslat testovací e-mail. Účet testera v tomto stavu neplatí.

Když je testovací režim **zapnutý**, schránky otevře i společný účet testerů:

- HTTP Basic, jméno `testerLoginName` a heslo k `testerPasswordHash` z `ConfigurationMail.local.php`,
- realm dialogu prohlížeče je `Schránky testovací pošty`, jiný než u `global_build_operator`, aby prohlížeč nepoužil operátorské údaje,
- Basic nemění přihlášení na webu: v jiné záložce může zůstat účet návštěvníka nebo zástupce,
- tester smí otevřít `/authmail`, `/authmail/schranky`, schránku, HTML zprávy a přílohy a označit zprávu za přečtenou,
- tester nesmí mazat zprávy, odeslat testovací e-mail ani volat `/sendmail`.

Operátor má při zapnutém testování plný přístup včetně mazání. Bez operátora a bez platného účtu testera se schránky neotevřou.
POST dál vyžaduje stejný původ (ochrana proti požadavku z jiného webu).

### Rozcestník a schránky podle adres

Každá adresa příjemce má vlastní schránku. `/authmail/schranky` je jejich seznam: adresa, počet nepřečtených zpráv, počet všech zpráv a čas poslední zprávy. Schránky s nepřečtenou zprávou jsou tučně.

- Schránky vznikají z **původních** adres v To, CC a BCC. Platí to i pro zprávy odmítnuté allowlistem v režimu `rewrite-b` a `rewrite-c`.
- Zpráva pro více příjemců je ve schránce každého z nich. Stejná adresa ve více seznamech znamená jednu položku. Velikost písmen v adrese nerozhoduje.
- Zpráva bez jakéhokoli příjemce je ve schránce **Zprávy bez příjemce**, poslední v seznamu.
- Reply-To není příjemce a schránku nezakládá.
- Adresa schránky v URL je otisk, ne e-mail, takže se e-mailové adresy nedostanou do logu přístupů.

Ve schránce uvidíte seznam zpráv (přečteno, čas, předmět, původní To, režim a stav). Detail ukáže From / To / CC / BCC / Reply-To, HTML náhled v izolovaném rámci, zdroj HTML a přílohy. Přílohu stáhnete jen po tomto přihlášení. Cestu k souboru z URL prohlížeč nebere.

### Zaškrtnutí „zpráva přečtena“

U každé zprávy v seznamu i v detailu je zaškrtávací pole **zpráva přečtena**. Změna se uloží hned po kliknutí; bez JavaScriptu tlačítkem Uložit.

- Nová zpráva je nepřečtená. **Otevření zprávy ji za přečtenou neoznačí**, rozhoduje jen zaškrtnutí. Odškrtnutím je zpráva znovu nepřečtená.
- Stav platí pro **jednu schránku**. Zpráva pro dva příjemce označená v první schránce zůstane ve druhé nepřečtená.
- Stav je společný pro všechny operátory, není vázaný na přihlášeného uživatele.
- Ukládá se na serveru do `read.json` ve složce zprávy. Zprávy zachycené před zavedením této funkce soubor nemají a jsou nepřečtené.

### Mazání

Zpráva je v úložišti jen jednou. Tlačítko v detailu ji proto smaže **ze všech schránek**. Tlačítko na rozcestníku smaže všechny zachycené zprávy. Prázdná schránka ze seznamu zmizí.

Zachycená zpráva nese stejné údaje jako produkční e-mail: tokeny v odkazech, životopisy, osobní údaje. Po testu smažte všechny zachycené zprávy.

## Zachycené soubory nesmí jít stáhnout z webu

Soubory leží mimo `public/`. U NajdiSi je výchozí cesta `_www_na_logs/MailCapture`.

Kořenový `.htaccess` a `docker/apache/htaccess.dev` zakazují `_www_*_logs/` v pravidle pro interní složky (Z16).
Starší hostingová kopie `__hosting/.htaccess` obsahuje:

```
RewriteRule ^_www_na_logs/ - [F,L]
```

Požadavek na `_www_na_logs/` skončí zákazem (403). Při úpravě produkčního `.htaccess` tento zákaz zachovejte.

Úložiště si při prvním zápisu samo zapíše `.htaccess` se zákazem stažení. Přesto cestu `captureDirectory` volte mimo `public/` a mimo složku, kterou hosting servíruje jako statické soubory. Soubory v `_www_na_logs/` deploy nemaže.

## Přepis před kontrolou SMTP a klienta

Až budete chtít ověřit, že hostingové SMTP zprávu přijme a jak vypadá v poštovním klientovi, přepněte na testovací kopii:

1. V `ConfigurationMail.local.php` nastavte `'mode' => 'rewrite-c'` nebo `'mode' => 'rewrite-b'`.
2. V `app/Site/NajdiSi/ConfigurationWeb.php` nastavte `mail.paramsname` na SMTP hostingu (na produkci se používá `najdisi`). Se šablonou `smtp4dev` odeslání na hostingu spadne na `localhost`.
3. Doplňte cíl přepisu: u `rewrite-c` platné `fixedTo`, u `rewrite-b` neprázdné `rewriteDomain` a catch-all na celé cílové doméně.

Režim B i C volá skutečné odesílání. Testovací režim SMTP parametry nekontroluje. Při chybějícím SMTP nespadne zpět na „zachytit a zároveň odeslat“.

Po kontrole vraťte na testovací kopii znovu `capture`, pokud dál zkoušíte toky bez odesílání ven. Na produkční složce režim vypněte.

### `rewrite-c` — jedna schránka

Jednodušší volba. Každá zpráva má jediné To = `fixedTo`. CC a BCC se vyprázdní. Při `replyTo` = `rewrite` (výchozí) jde Reply-To také na `fixedTo`. Při `replyTo` = `clear` Reply-To ve zprávě není.

Původní příjemci zůstanou v předmětu (`[TEST pro …]`) a v žlutém banneru na začátku HTML: původní To, CC, BCC a Reply-To.

Schránka `fixedTo` musí být pod kontrolou stejné osoby, která smí vidět kopii produkce. Původní adresy jsou v předmětu a v banneru doručené kopie.

### `rewrite-b` — mapování na vlastní doménu

Každá adresa v To, CC i BCC se přemapuje na `rewriteDomain`. Příklad: `jan@firma.cz` → `jan.at.firma.cz@digikurzy.cz`. Při `replyTo` = `rewrite` se stejně mapuje i Reply-To.

Na cílové doméně musí catch-all přijmout adresy, které mapování vytvoří, včetně různých místních částí. Předmět a HTML banner s původními příjemci jsou stejné jako u `rewrite-c`.

Dlouhá nebo kolidující místní část se zkrátí a doplní krátkým otiskem, aby se vešla do limitu SMTP. Znaky mimo povolenou množinu se zakódují.

## Allowlist a Reply-To v testovacím režimu

Po přepisu musí každá zbývající adresa v **To, CC, BCC i Reply-To** projít allowlistem. Registrace posílá BCC, registrace zástupce vystavovatele posílá To i CC, proto se kontrolují všechny tyto seznamy. Reply-To není příjemce obálky; odpověď z klienta ale půjde na adresu v Reply-To, proto allowlist hlídá i ji.

Výchozí pravidlo při prázdném `allowlist`:

- `rewrite-c`: povoleno je jen `fixedTo`.
- `rewrite-b`: povolena je adresa končící na `@` + `rewriteDomain`.

Když `allowlist` není prázdný, ven smí jen adresy z toho seznamu. U `rewrite-c` zůstane povolené i `fixedTo`, i když v seznamu chybí.

Adresa mimo allowlist zprávu neodešle. Původní zpráva se uloží do stejného zachycení se stavem `refused` a odeslání skončí chybou. V detailu zprávy ve schránce původního příjemce uvidíte důvod.

V režimu `capture` se allowlist nespouští: zpráva host neopustí.

## Reply-To při ostrém odesílání

Závislost `pes/pes-mail` je `^8.30.4`. Při každém odeslání, tedy i na produkci s vypnutým testovacím režimem, se Reply-To z Party předá do odeslané zprávy. Předchozí Reply-To z dřívější zprávy v témže požadavku se předtím vymaže.

Živé kontroléry Reply-To zatím nenastavují (řádky jsou zakomentované). Jakmile Party Reply-To obsahuje, příjemce ho v klientovi uvidí a odpověď půjde na tuto adresu. Testovací režim Reply-To zachytí, přepíše nebo vyprázdní; ostré odeslání ho už nezahodí.

## Co zůstane, když je příznak vypnutý

- Zprávy jdou na adresy, které aplikace sestavila (databáze, formulář, `MailSettings`).
- Předmět a HTML zůstanou původní. Banner „TESTOVACÍ REŽIM“ se do zprávy nevkládá.
- Allowlist se nespouští.
- Soubory zachycení se nezapisují.
- Žlutý pruh na stránkách NajdiSi se neukáže. `/authmail` hlásí, že testovací režim je vypnutý.
- `mail.paramsname`, odesílatelé a pevní příjemci zůstávají v `ConfigurationWeb::mail()` jako dosud.
- Reply-To se při ostrém odesílání předá, protože to dělá `pes/pes-mail` 8.30.4 nezávisle na testovacím příznaku.

Na testovací kopii s kopií produkční databáze a s funkčním SMTP proto příznak **nesmí** zůstat vypnutý. Na produkční složce naopak **musí** zůstat vypnutý: soubor chybí, nebo má `'enabled' => false`. Zapnutý režim na produkci by zastavil doručení zákazníkům.

## Krátký postup

1. Na testovací kopii s kopií produkční DB před prvním tokem s e-mailem zapněte `ConfigurationMail.local.php` v režimu `capture`.
2. Projděte registraci a další toky. Zprávy čtěte na `/authmail/schranky` ve schránce příjemce (operátor, nebo při zapnutém režimu účet testera) a zpracované označte „zpráva přečtena“. Odkazy z těla otevírejte v prohlížeči.
3. Před kontrolou klienta přepněte na `rewrite-c` (nebo `rewrite-b`) a `mail.paramsname` na SMTP hostingu. Ověřte doručení do testovací schránky a allowlist (zpráva s cizí adresou skončí ve schránce původního příjemce jako `refused`).
4. Po testu smažte všechny zachycené zprávy. Ověřte, že `_www_na_logs/` z webu nejde stáhnout.
5. Produkční složka: testovací režim vypnutý, `mail.paramsname` na SMTP hostingu, Reply-To se při ostrém odesílání předá.
