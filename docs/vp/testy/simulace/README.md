# Simulace veletrhu – scénáře pro testery

Testeři s telefonem v ruce projdou práci návštěvníka, zástupce firmy, obsluhy a organizátora tak, jak ji budou dělat
na veletrhu (27. 1. 2027). Netestuje se, jestli funkce fungují – to pokrývají testy v `docs/vp/testy/` –, ale jestli
se v nich člověk bez návodu vyzná. Každé váhání, bloudění a použitá nápověda je **nález**, ne chyba testera.

Návrh a rozhodnutí: dokument projektu „Simulace veletrhu – návrh testovacích scénářů“ (28. 12. 2026),
záznam průchodu: [`docs/vp/zadani/T3.md`](../../zadani/T3.md), data: [`scripts/simulace/`](../../../../scripts/simulace/README.md).

| Scénář | Kdo | Zařízení | Doba |
|---|---|---|---|
| [S0](S0-organizator-priprava.md) | organizátor připraví veletrh | PC + telefon | 1 h |
| [S1](S1-navstevnik-pred-veletrhem.md) | návštěvník před veletrhem | T-A | 1 h |
| [S2](S2-zastupce-pred-veletrhem.md) | zástupce firmy před veletrhem | T-A nebo PC | 1 h |
| [S3](S3-obsluha-vchod-infostanek.md) | obsluha vchodu a infostánku | T-A obsluha, T-B návštěvník | 1 h |
| [S4 + S5](S4-S5-navstevnik-a-zastupce-na-stanku.md) | návštěvník u stánku a zástupce na stánku | T-A zástupce, T-B návštěvník | 1 h |
| [S6](S6-kolo-losovani.md) | jedno kolo losování | T-A moderátor, T-B výdej, T-C výherce, PC promítání | 1 h |
| [S7](S7-organizator-behem-a-po.md) | organizátor během a po veletrhu | PC nebo T-A | 45 min |
| [S8](S8-navstevnik-bez-mobilu.md) | návštěvník bez mobilu s útržkem | T-A obsluha, T-B zástupce | 30–45 min |

Doporučené pořadí: S0 (jednou za kolo, jeden tester) → S1 → S2 → S3 → S4 + S5 → S6 → S8 → S7. Scénáře na sebe
navazují daty (S1 a S2 vytvoří profil a firmu, se kterými pracují další). Mezi scénáři lze přestat a pokračovat jiný den.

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
> Odkaz v e-mailu **neotvírejte klepnutím**. Podržte prst na odkazu → **Kopírovat adresu odkazu**, přepněte na panel
> s už otevřeným webem, vložte adresu do adresního řádku a potvrďte (Enter / Přejít).

Přečtenou zprávu ve schránce označte „zpráva přečtena“, ať se v nich vyznáte.

**Zařízení.** T-A, T-B, T-C = první, druhý, třetí telefon; PC = počítač. Každý telefon je samostatný záznam
průchodu se stejným kódem testera.

**Účty.** Každý tester má vlastní účet návštěvníka a vlastní účet zástupce své firmy. Účty organizátora
(`events_administrator`) a media manažera jsou společné – adresu a heslo dodá Petr. „Dav“ návštěvníků jsou účty
`sim.navstevnik.NNN@example.test` (001–200) bez hesla – přihlašují se odkazem z testovací schránky.

**Papírové lístky.** Každý tester má svá čísla lístků, aby se testeři v jednom dni nepotkali na stejném lístku:

| Tester | Čísla lístků (S3, S5, S8) |
|---|---|
| T1 | 0001–0025 |
| T2 | 0026–0050 |
| T3 | 0051–0075 |
| T4 | 0076–0100 |

Lístky 0101–0150 hrají v losování za „dav“ (skript `listky-vydat-los.sql`) a používá je jen výdej výher v S6.
PDF lístků a kartiček stanovišť dodá Petr (nebo tester S0). Z domova lze QR naskenovat z obrazovky PC.

**Co se nehodnotí.** Pomalý internet, problém telefonu (jiný než zobrazení webu) a chyby v datech připravených
skripty zapište do poznámky, krok ale hodnoťte podle toho, jak se vám v něm pracovalo.

## Pro přípravu (Petr)

Kontrolní seznam předpokladů je v návrhu simulace (oddíl 6). Navíc ke scénářům:

- losy za stánky: `ConfigurationEvents::lottery()['standTickets']` nastavit na **1 stánek = 1 los** (tester má jen
  jeden účet zástupce, víc stánků nenavštíví),
- stanoviště **„Konec dne – test“** (druh vchod) jen pro krok S7.6, aby zneplatnění kartičky nezrušilo stanoviště
  ostatním testerům,
- odkaz na promítání (S0.8) a adresu monitoru s QR (S0.9) předat testerům S6 – odkaz na promítání web ukáže jen jednou.

Očekávané cesty a časové limity kroků pro záznam testu jsou v `app/Site/NajdiSi/ConfigurationTestRecord.php`
(cesty jen u kroků s vlastní adresou – stránky webu z menu nemají stálou adresu podle obsahu).
