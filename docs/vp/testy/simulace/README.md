# Simulace veletrhu – scénáře pro testery

Testeři s telefonem v ruce projdou práci návštěvníka, zástupce firmy, obsluhy a organizátora tak, jak ji budou dělat
na veletrhu (27. 1. 2027). Netestuje se, jestli funkce fungují – to pokrývají testy v `docs/vp/testy/` –, ale jestli
se v nich člověk bez návodu vyzná. Každé váhání, bloudění a použitá nápověda je **nález**, ne chyba testera.

Návrh a rozhodnutí: dokument projektu „Simulace veletrhu – návrh testovacích scénářů“ (28. 12. 2026),
záznam průchodu: [`docs/vp/zadani/T3.md`](../../zadani/T3.md), data: [`scripts/simulace/`](../../../../scripts/simulace/README.md).

| Scénář | Kdo | Zařízení | Doba |
|---|---|---|---|
| [S0](S0-organizator-priprava.md) | organizátor připraví veletrh (jednou za kolo testů, Petr nebo jeden tester) | PC + telefon | 45 min |
| [S1](S1-navstevnik-pred-veletrhem.md) | návštěvník před veletrhem | T-A, PC jako monitor s QR | 1 h |
| [S2](S2-zastupce-pred-veletrhem.md) | zástupce firmy před veletrhem | T-A nebo PC | 1 h |
| [S3](S3-obsluha-vchod-infostanek.md) | obsluha vchodu a infostánku | T-A obsluha, T-B návštěvník, PC kartičky a lístky | 1 h |
| [S4 + S5](S4-S5-navstevnik-a-zastupce-na-stanku.md) | návštěvník u stánku a zástupce na stánku | T-A zástupce, T-B návštěvník, T-C obsluha, PC kartičky a lístky | 1 h |
| [S6](S6-kolo-losovani.md) | jedno kolo losování (kolo i promítání si připravíte sami) | PC organizátor a promítání, T-A moderátor, T-B výdej, T-C výherce | 1 h |
| [S7](S7-organizator-behem-a-po.md) | organizátor během a po veletrhu | PC nebo T-A | 45 min |
| [S8](S8-navstevnik-bez-mobilu.md) | návštěvník bez mobilu s útržkem | T-A obsluha, T-B zástupce, PC kartičky a lístky | 30–45 min |

Doporučené pořadí: S0 (jednou za kolo testů) → S2.1–S2.5 a S2.8 → S1 → S2.6–S2.7 → S3 → S4 + S5 → S6 → S4.6–S4.7 → S8 → S7.
Scénáře na sebe navazují daty (S2 zveřejní firmu, S1 vytvoří profil a zájem, se kterými pracují další). Mezi scénáři
lze přestat a pokračovat jiný den – s omezeními v oddílu Přestávky a prodlevy.

### Proč se nepostupuje podle čísel

Čísla scénářů jsou podle **role** (S1 návštěvník, S2 zástupce, S4 návštěvník na stánku …), ale data mezi rolemi
vznikají v jiném pořadí, než jsou čísla:

- **S2.1–S2.5 a S2.8 před S1:** návštěvník v S1.7 projevuje zájem o pozici vaší firmy. Pozici ve veřejné nabídce uvidí,
  až ji zástupce v S2.2–S2.4 převezme do letošního ročníku, zveřejní ji a zveřejní i firmu. S2.8 (kamera skeneru)
  s daty nesouvisí, jen se hodí udělat na stejném telefonu hned po S2.5.
- **S2.6–S2.7 po S1:** zástupce v nich prohlíží a posílá si zájem uchazeče. Ten existuje až po S1.7 (a S1.9 ho doplní
  o druhý dokument).
- **S4.6–S4.7 až po S6:** výsledek losování a výdej výhry existují až po vylosování kola v S6. Před S6 by S4.6 ukázal
  „zatím nic“ a S4.7 nemá co předat. Tyto dva kroky dělejte po S6 (nebo je přeskočte, když váš návštěvník nevyhrál).
- **S3 aspoň 30 minut před časem kola v S6:** los vydaný u vchodu (S3.4) hraje nejdřív v kole 30 minut po skenu.

### Přestávky a prodlevy

Přestávka uprostřed scénáře nevadí, pokud dodržíte tyto meze (dané nastavením webu):

| Mezi čím | Nejvýš / nejméně | Co se stane po překročení | Co udělat |
|---|---|---|---|
| S3.4 (los u vchodu) → čas kola v S6 | **nejméně 30 min**; nejvýš do 2. nejbližšího kola, které je v rozpisu v době skenu – když jsou v rozpisu jen kola 18:00 každý den: sken 2. 1. do 17:30 = kolo nejpozději 3. 1. 18:00, sken 3. 1. do 17:30 = kolo 3. 1. do 18:00; kola, která už dřív přidali jiní testeři, mez zkracují | váš návštěvník v kole nehraje (dav ano) | u vchodu znovu naskenovat (nový los) a dát kolo aspoň 30 min po skenu |
| S3.4 → S3.6 (návrat z oběda) | **nejméně 3 min** (do 2 min jen „Už zaznamenáno“) | – | počkat |
| S3.4 → kolo „Hra stánků“ | týž den | ve hře stánků nehraje | – |
| přihlašovací odkaz z e-mailu (S1.2, S5.1, S6.6) | **30 min** od odeslání; nejvýš 3 odkazy za 15 min | odkaz neplatí | poslat nový odkaz |
| odkaz na dokončení registrace (S1.1) | 14 dní (při zapnutém úklidu registrací) | registrace se smaže | zaregistrovat znovu |
| přestávka bez „Zůstat přihlášen/a“ | do zavření prohlížeče; při nečinnosti může server přihlášení ukončit dřív (podle nastavení PHP na hostingu, výchozí 24 min) | jste odhlášený/á | přihlásit se znovu (nehodnotí se) |
| přestávka s „Zůstat přihlášen/a“ (návštěvník, zástupce) | 30 dní | – | – |
| přestávka obsluhy, organizátora, moderátora | jako bez „Zůstat přihlášen/a“ | odhlášení ze stanoviště | znovu kartičkou nebo PINem (nehodnotí se) |
| sken bez signálu (S4.1) → zapnutí dat | **4 hodiny** | server sken odmítne | naskenovat znovu |
| záznam testu (T3) | 12 hodin od zahájení; krok nad 5 min se hodnotí jako „dlouhý“ | záznam přestane zapisovat | na přestávku dokončit krok (**Hotovo**) nebo zapsat **Poznámku** „přestávka“; po dlouhé přestávce nový záznam téhož scénáře a v panelu vybrat další krok |
| čas kola v S6.1 | „za 10–15 minut“ je jen realistické; losovat lze kdykoli později – účastníky určuje **plánovaný čas kola**, ne čas losování | – | čas kola dejte do mezí z prvního řádku |

## Pracoviště doma

V první fázi simulace pracuje každý tester sám doma, v jiný den než ostatní. Má několik telefonů a PC. Co by na
veletrhu bylo na papíře, na monitoru nebo na plátně, je na obrazovce PC:

| Na veletrhu | Doma na PC | Scénář |
|---|---|---|
| monitor nebo plakát s QR k registraci | stránka `<web>/auth/v1/qrimage/register` přes celou obrazovku | S1 (příprava) |
| kartičky stanovišť v ruce obsluhy | PDF kartiček (z S0), QR skenujete z obrazovky | S3, S4 + S5, S6, S7, S8 |
| papírové anketní lístky a ústřižky | PDF vašich 12 lístků (3 strany A4, z S0) – vytištěné, nebo ústřižek skenujete z obrazovky | S3, S5, S8; S6 lístky 0049–0060 |
| plátno s promítáním losování | okno promítání přes celou obrazovku; odkaz si vytvoříte sami účtem organizátora | S6 |
| organizátor, který připraví kolo losování | společný účet organizátora na PC – kolo a ceny si přidáte sami | S6 |
| třetí telefon (když ho nemáte) | **anonymní okno** prohlížeče – jiné přihlášení než běžné okno | S4 + S5, S6 |

Na začátku scénářů, kde PC potřebujete, je oddíl **Příprava na PC** – udělejte ho před zahájením záznamu,
nehodnotí se. Testovací schránku (`<web>/authmail/schranky`) můžete mít na telefonu i na PC.

## Jak scénář číst

Každý soubor má dvě části. **Vytiskněte je zvlášť** – nápovědy na druhý list, otočený textem dolů.

1. **Kroky** – tabulka s **cílem** (co máte dosáhnout, slovy uživatele, bez názvů tlačítek) a **kontrolou** (jak
   poznáte, že je hotovo). Pracujte jen podle cíle.
2. **Nápovědy** – pro každý krok **nápověda 1** (kde hledat) a **nápověda 2** (přesný postup). Otevřete je, až když
   nevíte jak dál. Nejdřív 1, pak 2.

Hodnocení kroku podle toho, kolik pomoci jste potřebovali:

| | Význam |
|---|---|
| **A** | došel/došla jsem sám/sama bez váhání |
| **B** | sám/sama, ale hledal(a) jsem (dlouho, návrat zpět, špatná stránka) |
| **C** | potřeboval(a) jsem nápovědu 1 |
| **D** | potřeboval(a) jsem nápovědu 2 |
| **E** | nepovedlo se ani s nápovědou 2 |

## Záznam průchodu (T3)

Na testovací doméně je zapnutý záznam testu. Na **každém telefonu**, který ve scénáři používáte:

1. Otevřete `<web>/events/v1/zaznam-testu`, vyplňte svůj kód testera (T1–T4), scénář a zařízení (T-A, T-B …) → **Zahájit záznam**.
2. Vlevo dole je malé tlačítko se scénářem. Klepnutím otevřete panel:
   - vyberte krok a stiskněte **Začínám krok**, po splnění **Hotovo** (panel přejde na další krok),
   - **Nápověda 1** / **Nápověda 2** stiskněte ve chvíli, kdy si nápovědu otevíráte na papíře,
   - **Nejde to** – krok se nepovedl (E); do poznámky napište proč,
   - **Poznámka** – cokoli, co vás zarazilo (lze diktovat do klávesnice).
3. Web sám zaznamená stránky, hlášky a čas. Hodnocení A/B navrhne podle času a odboček, C–E podle tlačítek.
4. Na konci scénáře **Ukončit záznam** (v panelu dole).

Když záznam nejde, pište hodnocení a poznámky do sloupce A–E na vytištěném scénáři a pošlete ho Petrovi.

## Společné pokyny

**E-maily.** Testovací web žádné e-maily neodesílá – ukládá je do testovací schránky:

> E-mail najdete na `<web>/authmail/schranky` ve schránce své adresy (otevřete ji na stejném telefonu v novém panelu).
> Při zapnutém testovacím režimu stačí společný účet testera (HTTP Basic). Přihlášení na webu v jiné záložce zůstane.
> Odkaz v e-mailu **neotvírejte klepnutím**. Podržte prst na odkazu → **Kopírovat adresu odkazu**, přepněte na panel
> s už otevřeným webem, vložte adresu do adresního řádku a potvrďte (Enter / Přejít).

Přečtenou zprávu ve schránce označte „zpráva přečtena“, ať se v nich vyznáte.

**Zařízení.** T-A, T-B, T-C = první, druhý, třetí telefon; PC = počítač. Každý telefon je samostatný záznam
průchodu se stejným kódem testera.

**Účty.** Každý tester má vlastní účet návštěvníka a vlastní účet zástupce své firmy. Účty organizátora
(`events_administrator`) a media manažera jsou společné – adresu a heslo dodá Petr. „Dav“ návštěvníků jsou účty
`sim.navstevnik.NNN@example.test` (001–030) bez hesla – přihlašují se odkazem z testovací schránky.

**Papírové lístky.** Každý tester má svá čísla lístků, aby se testeři v jednom dni nepotkali na stejném lístku:

| Tester | Čísla lístků (S3, S5, S8) |
|---|---|
| T1 | 0001–0012 |
| T2 | 0013–0024 |
| T3 | 0025–0036 |
| T4 | 0037–0048 |

Každý tester má 12 lístků (3 strany A4 po 4 lístcích) – vystačí na S3, S5 a S8 a dají se vytisknout a skenovat z papíru.
Lístky 0049–0060 hrají v losování za „dav“ (skript `listky-vydat-los.sql`) a používá je jen výdej výher v S6.
PDF lístků a kartiček stanovišť dodá Petr (nebo tester S0). Na veletrhu by byly vytištěné, doma je skenujete z obrazovky PC.

**Co se nehodnotí.** Pomalý internet, problém telefonu (jiný než zobrazení webu) a chyby v datech připravených
skripty zapište do poznámky, krok ale hodnoťte podle toho, jak se vám v něm pracovalo.

## Pro přípravu (Petr)

Kontrolní seznam předpokladů je v návrhu simulace (oddíl 6). Navíc ke scénářům:

- **server (T4):** do `app/Site/NajdiSi/ConfigurationRoot.local.php` na testovací doméně přidat sekci `simulace`
  (vzor v `ConfigurationRoot.local.php.example`, popis `docs/vp/zadani/T4.md`):
  ```php
  'simulace' => [
      'scan' => ['liveFrom' => null],                                      // všechny skeny ostré, útržek platí každý den
      'lottery' => ['game' => ['standsPerTicket' => 1, 'maxTickets' => 3]], // hra stánků: 1 navštívený stánek = 1 los do hry
  ],
  ```
  Bez ní platí `liveFrom` z gitu (27. 1. 2027): skeny před veletrhem jsou **zkušební** a vydávají los jen ve zkušebním
  losování – do ostrého losování z S0 se návštěvník u vchodu nezařadí a útržek lístku se bere jen jako zkouška.
  Soubor deploy nenahrává ani nemaže; na produkci sekci nedávat,
- hra stánků (D2): `vp.hra-stanku` zapnout; před tím v `/build` spustit migraci `20261230000001_d2_round_kind`,
- stanoviště **„Konec dne – T1“ … „T4“** (druh vchod), každý tester své, jen pro krok S7.6 – zneplatnění kartičky
  tak nezruší stanoviště ostatním testerům,
- losování v S0 **ostré** (nezaškrtnout „Zkušební losování“), otevřené, „zapojit se od – do“ přes celé kolo testů,
  v rozpisu kolo na **každý** den testů (i poslední). Pravidla platnosti losu (`ConfigurationEvents::lottery()['presence']`):
  los vydaný u vchodu hraje nejdřív v kole za 30 minut od skenu a nejvýš ve 2 nejbližších kolech, která v tu chvíli
  v rozpisu jsou; kolo přidané později (S6) se počítá, když leží mezi nimi. Opakovaný sken u vchodu nebo na infostánku
  prodlouží platnost o 60 minut,
- skripty `scripts/simulace/` spustit **jednou** na začátku kola testů s `@los_dni` na celé kolo (výchozí 14 dní):
  „dav“ (30 návštěvníků) i lístky 0049–0060 se pak losují v každém kole, které si testeři v S6 přidají,
- aby S7.5 ukázal registrace z QR na monitoru (S1), nastavit u `qrMonitor['register']['url']` v `ConfigurationAuth`
  trvalý odkaz F1 s cílem registrace (`events/v1/r/<kód>/qr`) – jinak se registrace z monitoru nepočítá k žádnému kanálu,
- společný účet organizátora testeři používají v S6 i pro přidání kola a odkaz na promítání.

Očekávané cesty a časové limity kroků pro záznam testu jsou v `app/Site/NajdiSi/ConfigurationTestRecord.php`
(cesty jen u kroků s vlastní adresou – stránky webu z menu nemají stálou adresu podle obsahu).
