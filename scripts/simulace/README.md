# Simulace veletrhu – pomocné skripty

Jen pro testovací doménu, ne pro produkci. Všechny skripty běží na MySQL 8 i MariaDB 10.2+.

## Sada testovacích návštěvníků

Losování, stánky a přehledy potřebují „dav“ registrovaných návštěvníků. Skripty založí účty `sim_navstevnik_001` …
(výchozí 30) s rolí `visitor`, bez hesla, s potvrzenou registrací, profilem a volitelně souhlasem C1 a zapojením
do losování.

Přihlášení za takového návštěvníka (např. výherce v S6):
1. Přihlášení → „Poslat přihlašovací odkaz“ na `sim.navstevnik.NNN@example.test`.
2. Otevřít `…/authmail/schranky` (operátor, nebo při zapnutém testovacím režimu účet testera), schránku `sim.navstevnik.NNN@example.test` a v ní poslední zprávu; po použití ji zaškrtnout „zpráva přečtena“.
3. Zkopírovat adresu odkazu a vložit ji do adresního řádku prohlížeče na panelu s už otevřeným webem.

| Pořadí | Skript | DB |
|---|---|---|
| 1 | `navstevnici-1-auth-vytvorit.sql` | auth |
| 2 | `navstevnici-2-events-vytvorit.sql` | events |
| smazání 1 | `navstevnici-smazat-events.sql` | events |
| smazání 2 | `navstevnici-smazat-auth.sql` | auth |

Parametry jsou na začátku skriptů (`@pocet`, `@se_souhlasem`, `@verze_souhlasu`, `@losovani_id`, `@los_dni`).

- **Stejné hodnoty v obou DB:** `@pocet` a `@se_souhlasem` musí být v obou skriptech stejné.
- **Verze souhlasu:** `@verze_souhlasu` musí odpovídat `ConfigurationConsent` → `purposes.visitor_data.version`.
- **Los na celé kolo testů:** `@los_dni = 14` vydá los od dneška na 14 dní – návštěvníci hrají ve všech kolech, která si testeři v různé dny vytvoří, a skript se nespouští každý den.
- **Opakované spuštění:** založení lze spustit znovu, např. s jiným `@losovani_id` nebo pro další kolo testů (platnost se nastaví znovu od dneška; los vydaný nebo prodloužený obsluhou skenem se nemění).
- **Co smaže mazání:** všechno, co návštěvníci `sim_` během simulace vytvořili (profily, dokumenty, zájmy, skeny, kontakty u stánků, losy, výhry, souhlasy). Ostatní účty se nezmění.

## Losování na jeden den (2. a 3. 1. 2027)

| Pořadí | Skript | DB | Co dělá |
|---|---|---|---|
| 0 | `navstevnici-1-auth-vytvorit.sql`, `navstevnici-2-events-vytvorit.sql` | auth, events | účty davu (`@pocet = 50`, `@losovani_id = NULL`) – jen když ještě nejsou |
| 1 | `den-losovani-vytvorit.sql` | events | pro `@den` ostré losování „Losování návštěvníků D. M. RRRR“ (zapojit se jen ten den): kola každou hodinu 10–23 s 3 cenami „1. cena v 10 hodin“ …, kola hry stánků 10–23 s cenami „1. cena hry stánků v 10 hodin“ …, anketa Pohlaví / Chcete vyhrát?, dav zapojený s losem na celý den a 1–3 losy do hry |
| 2 | administrace | – | detail losování → Papírové lístky → Nová sada (60) → PDF |
| 3 | `den-listky-vydat-los.sql` | events | los na `@den` lístkům davu 0049–0060 |

Spouští se pro každý den zvlášť (změnit `@den`). Opakované spuštění nic nezdvojí. Ověřeno na MariaDB 10.11: dva dny,
opakované spuštění, účastníci kol návštěvníků i hry stánků (50 návštěvníků, 101 losů do hry).

## Velikost davu

Výchozí dav je malý: **30 návštěvníků** a **12 lístků** (0049–0060). Tester s 12 vlastními lístky (3 strany A4) je
tiskne a skenuje z papíru. V malém davu vyhraje papírový lístek asi každé třetí losování (S6.8), takže se nelosuje dlouho.
Každý účastník vyhraje v losování nejvýš jednou: 42 účastníků davu stačí zhruba na 5 průchodů S6 (asi 8 losování
na průchod). Když moderátor ukáže málo „Účastníků s platným losem“, spusťte `dav-zmensit.sql` s odkomentovanou
částí 2 (smaže výhry davu) a pak `listky-vydat-los.sql`.

- **Nové losování:** `navstevnici-1-auth-vytvorit.sql` (jen když účty `sim_` nejsou), `navstevnici-2-events-vytvorit.sql`,
  `listky-vydat-los.sql` – výchozí hodnoty, doplnit `@losovani_id` a `@los_dni`.
- **Losování s dřívějším velkým davem (200 + 0101–0150):** nejdřív `dav-zmensit.sql`, pak oba skripty výše.

## Losy papírových lístků (návštěvník bez mobilu)

V losování S6 mají být mezi účastníky i papírové anketní lístky (D1c), aby moderátor vyvolal „Lístek č. …“
a výdej výher naskenoval útržek. Sadu lístků vytvoří organizátor v S0 (aspoň 60), skript jen vydá los na `@los_dni` dní.

| Skript | DB | Co dělá |
|---|---|---|
| `listky-vydat-los.sql` | events | los na `@los_dni` dní lístkům `@od_cisla` … (výchozí 14 dní, 0049–0060, `@papirovych_listku = 12`) |
| `listky-zrusit-los.sql` | events | zruší jen tyto losy (`issued_by = 'simulace'`); lístky, skeny a výhry zůstanou |
| `dav-zmensit.sql` | events | v losování s dřív větším davem nechá los jen `sim_navstevnik_001` … `@pocet` a lístkům `@od_cisla` … (výchozí 30 a 0049–0060); volitelně smaže výhry davu, aby mohl vyhrát znovu |

- Čísla pod `@od_cisla` (0001–0048, 12 na testera) zůstávají testerům pro S3 a S8; lístek s už vydaným losem by u vchodu jen ohlásil, že platí.
- Spustit jednou na začátku kola testů (po vytvoření sady lístků v S0). Los, který mezitím vydala nebo prodloužila obsluha, skript nezmění.
- Kontrolní výpis: `skript_platne` menší než `@papirovych_listku` znamená, že sada má méně lístků.

Ověřeno lokálně na MariaDB 10.11 (schéma z migrací): založení, opakované založení (posun platnosti losu na dnešek), smazání se zachováním jiného účtu; losy lístků: vydání, opakované vydání, lístek vydaný obsluhou beze změny, zrušení.
