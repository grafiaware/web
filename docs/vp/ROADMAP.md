# Roadmapa změn webu – Veletrh práce

Stav k 12. 10. 2026, aktualizováno 22. 10. 2026 (PES z Packagistu, kontrola testů). Z obou návrhů změn akce potřebuje vývoj webu 51 změn. Jsou rozdělené do 16 větví roadmapy
nad technickým základem Z. Větve V1–V12 jdou do produkce samostatně (potřebují jen Z), V13–V16 začínají až za uzlem,
kde se spojí jejich předpoklady.

Větve roadmapy nejsou git větve, ale skupiny balíků (štítky `vp:Z`, `vp:V1` … na GitHubu).
Každý balík (kód jako `A1`, `D1`) se vyvíjí ve vlastní git větvi a do `master-vp` jde samostatně.

## Větve a balíky

| Větev | Balíky | Závisí na | Samostatně do produkce |
|---|---|---|---|
| **Z Základ** | Z1 automatická synchronizace účtu auth → events při potvrzení registrace (místo tlačítka Synchro); Z2 plánovač úloh (cron); Z3 sdílené e-mailové šablony, odesílatel v konfiguraci; Z4 migrace DB events na hostingu (tabulka `login` a cizí klíče na ni; oprava pro MariaDB v PR #57); Z5 přístupnost (WCAG) a mobil; Z6 *(později)* hashovat heslo hned při registraci, neposílat ho e-mailem, mazat nepotvrzené registrace; Z7 testy v CI (PES je od 10/2026 na Packagistu, CI už nic neblokuje; nejdřív opravit stávající chyby testů, viz níže); Z8 přepínače funkcí; Z9 produkční přístupy do DB mimo repozitář (#55): Z9a `ConfigurationCredentials.local.php` (#92), Z9b Docker do `docker/`, baseline k migracím, aplikace bez `.env` (#219); Z10 anonymizované dumpy DB z aktuální produkce (#58); Z11 PROJECT_PATH (#60); Z12 *(později)* adresa auth serveru / SSO (#68); Z13 *(později)* produkční nastavení mimo nasazovací větve (#69); Z16 `.htaccess` – přístup jen do potřebných složek (#220) | — | ano |
| **V1 Registrace** | A1 registrace e-mailem a heslem, přihlášení e-mailem nebo jménem, `login_name` (vnitřní klíč) z části e-mailu před zavináčem; A2 přihlašovací odkaz místo zapomenutého hesla; A6 zakládání interních účtů administrátorem (API + formulář, #72); A3 úklid nepotvrzených registrací po 14 dnech; A4 *(později, #73)* zásady a texty o ochraně dat; A5 mobilní formuláře; A7 Google/Seznam/MojeID (2. fáze) | Z1, Z8 | ano |
| **V2 Losování** | D1 losy vázané na účet, losy navíc podle pravidel v konfiguraci, losování projektorem i telefonem, výherci; D1b online kategorie; revize procesů s organizátorem (#74) | Z1, Z8 | ano |
| **V3 Souhlasy** | C1 granulární souhlasy v DB (text, verze, čas); C2 smazání účtu a doba uchování; C3 export vlastních dat | Z1, Z2 | ano |
| **V4 QR vstupenka** | B1 osobní QR token, vstupenka e-mailem a v profilu; B2 odbavení na vstupu, evidence vstupů, role obsluha | Z1 | ano |
| **V5 Stánky** | S1 číslo stánku a zóna (company_parameter); S2 QR stánku a pozice k tisku; S3 navštívené stánky v profilu; S4 mapa haly s filtrem | — (S3: Z1) | ano |
| **V6 Program** | G0 převod programu z array modelů do DB events (event, event_content, institution, enroll) s administrací; G1 tematické linie a bloky; G2 hlasování o tématech; G3 hodnocení přednášek; G4 záznamy a materiály jen po přihlášení | — (G1, G3, G4 po G0) | ano |
| **V7 Rezervace** | jádro slotů s kapacitou; R1 sloty pro školy; R2 schůzky u stánku; R3 kontrola CV, fotokoutek, poradna, pitch; R4 online slot s odkazem na hovor | Z1 | ano |
| **V8 Firmy** | I1 rozšířený profil (benefity, fotky, praxe); I1b mzdové rozpětí a příznaky pozic + filtry; I2 balíčky účasti a zvýrazněné pozice; I3 prodloužená online fáze (+ pohled `pocet_pozic` bez pevného ročníku) | — | ano |
| **V9 Měření** | F1 zdroj registrace (UTM, kód odkazu); F2 vlastní odkazy a promo kit; F3 QR plakáty s měřením; F4 přehled KPI a trychtýř | Z1, Z8 | ano |
| **V10 Reakce** | H5 stav reakce v profilu; I3r správa reakcí u vystavovatele; I4 export kandidátů CSV; H6 souhrnný e-mail po veletrhu | Z3 | ano |
| **V11 Profil** | H2 strukturovaný profil; H2b ukazatel úplnosti; H1 oblíbené = osobní plán; H3 doporučení; H4 upozornění na nové pozice | Z1; H4 + V3, Z2; přednášky v H1 po G0 | ano |
| **V12 Na místě** | J1 PWA; J4 živé obrazovky | — | ano |
| **V13 Leady** | B3 sken QR návštěvníka zástupcem firmy, předání CV se souhlasem; B3b zkrácená registrace u stánku; I4b export leadů; I5 report pro zaměstnavatele; D2 losy za stánky; I14 pozvánka během dne | uzel U1: V4 + V3 | ne |
| **V14 Studenti** | E1 studentský účet, kód třídy, role učitel, souhlas zákonného zástupce; E2 studentská mise; E3 žebříček a report pro školu; E4 převod na plný profil | uzel U2: V5 + V2 + V3 | ne |
| **V15 Vitrína** | I8 vitrína kandidátů; C4 diskrétní režim; I7 matching a pozvánka ke stánku | uzel U3: V11 + V3 + V7 | ne |
| **V16 Online** | K2 tematické online veletrhy; K3 videohovory; I13 chat; I12 API pro ATS; H7 předvyplnění z CV; H8 kontrola CV | uzel U4: V7 + V11 + V6 | ne |

## Pořadí

Všechny úpravy jdou v jedné vlně; větve nemají prioritu, pořadí určují jen technické závislosti.

1. **Bez závislostí, hned a souběžně:** Z8 přepínače, Z3 e-mailové šablony, Z7 oprava testů + CI, Z2 plánovač, Z4 (PR #57), Z10 anonymizované dumpy.
2. **Po Z4:** Z1 automatická synchronizace účtů.
3. **Samostatné větve V1–V12** souběžně, každý balík jakmile má své závislosti (Z1, Z8, Z3…); v V6 nejdřív G0, pak G1, G3, G4.
4. **Uzly:** U1 → V13 (po V3 + V4), U2 → V14 (po V2 + V3 + V5), U3 → V15 (po V3 + V7 + V11), U4 → V16 (po V6 + V7 + V11).

**Později (mimo tuto vlnu):** Z6 – heslo je v `registration` do potvrzení záměrně dočasně v čitelné podobě, aby šlo
ručně dokončit nepovedenou registraci vystavovatele; Z9 – přístupy do DB mimo repozitář (v produkci je DB dostupná jen z PHP skriptů). Z11 – výpočet `PROJECT_PATH` bez závislosti na `DOCUMENT_ROOT` (#60). Z12 – konfigurovatelná adresa auth serveru,
směr SSO na subdoménách (#68). Z13 – produkční nastavení (`mail.paramsname`, `.htaccess`, base path, aktivní site)
dnes ručně upravené v nasazovacích větvích (např. `najdisi_published`) převést do konfigurace prostředí (#69).
A1 (registrace bez hesla) se ukládání hesla netýká.

## Zjištění ze struktur DB (12. 10. 2026)

| Zjištění | Dopad | Balík |
|---|---|---|
| Heslo leží v `registration.password_hash` nehashované do potvrzení; e-mail Grafii o zástupci vystavovatele ho obsahuje čitelně | záměrný dočasný stav kvůli ručnímu dokončení registrace vystavovatele; řešit později | Z6 |
| `events.login` na hostingu má jen `login_name` varchar(50), cizí klíče RESTRICT; vývojová DB a kód mají `created`, `updated`, `deleted_due_to_auth`, varchar(100), `ON UPDATE CASCADE` | synchronizace na produkci selže do migrace | Z4, Z1 |
| E-mail je jen v `registration`, bez unikátního indexu | přihlášení e-mailem vyžaduje unikátní e-mail | A1, A2 |
| Jedna role na účet (`credentials.role_fk`) | role obsluha a učitel | B2, E1 |
| CV a dopisy jako `mediumblob`, reakce nesou kopii profilu | mazání a retence musí zahrnout kopie | C2 |
| Cizí klíče na `login` bez `ON DELETE` | smazání účtu v pořadí nebo anonymizace přejmenováním | C2 |
| Firmy po ročnících (`company.version_fk`) | stánek a balíček do `company_parameter` | S1, I2 |
| Pohled `pocet_pozic` s pevným ročníkem '2026' | ruční změna každý rok | I3 |
| Tabulky programu (event…) na produkci nepoužité, program běží z array modelů | nejdřív převod G0 | G0 |

## Stav testů (15. 11. 2026, větev `master-vp`)

Inventura `*Test.php` (bez `NoTests_Tools_and_Devs`): **117** souborů — Unit **36**, Integration Auth **19** / Event **49** / Red **11** / Mail **1**, Functional **1**.
CI (Z7): na PR do `master` / `master-vp` běží `phpunit --testsuite unit` (PHP 8.4). Integrace v CI až po Z10 (dumpy).
Skupina `mail-integration` je v `tests/phpunit.xml` defaultně vyloučená. RowData unit testy jsou mimo web (Pes / `pes-model`).

| Sada / oblast | Stav | Poznámka |
|---|---|---|
| Unit (Z7) | zelená v CI | Mail: 1 skip (kampaň 2021, chybí šablona); dříve: PSR-4 `Form\\`, HtmlMessage kontext, fixtures |
| Unit Auth (A1–A9) | hotovo | `LoginNameGenerator`, `LoginTokenService`, `UnconfirmedRegistrationCleaner`, `AccountServiceRoles`, `DisplayNameService`, `RoleGrantPolicy`, `LoginThrottle` + Access/Firewall/SessionUnlock |
| Unit Build/Migration | hotovo (9) | scanner, runner, drift, baseline dump/gate, schema normalizer |
| Auth integrace / flow | hotovo pro A1–A9 | `RegistrationByEmailFlow`, `AccountFlow`, `DisplayNameFlow`, `RoleChangeFlow`, `AccountA9Flow`, `UnconfirmedRegistration`, `LoginTokenDao` + Login/Password/Confirm |
| Events Dao/Repo | silné CRUD + workflow | včetně Network/CompanyVersion/Info/Parameter/ToNetwork, `EnrollWorkflow`, `CompanyArchive`; **kontrolery bez testů** |
| Red Dao/Repo | částečně | Paper/Asset/ItemAction/…; část skip bez seedu „Tests Integration“; **kontrolery bez testů** |
| Functional | otevřené | `AppRunnerTest` stále rozbitý assert; chybí login/403 E2E |
| Ruční VP | `docs/vp/testy/` | A1–A2; A3+A6+A8+A9 správa účtů (HTTP ověřeno 13. 11. 2026) |

**Zbývá z dřívějšího návrhu P1–P3:** `OpravneniDaoTest`, Red/Events kontrolery, Functional HTTP; integrační CI po Z10.

## Změny akce → balíky webu

Zdroj: **S** = Návrh rozšíření služeb, **R** = Návrh zvýšení registrací, číslo = kapitola.

| Změna akce | Zdroj | Balík | Větev |
|---|---|---|---|
| Registrace ve 30 s (jméno + e-mail) | R 2, R 10 | A1 | V1 |
| Přihlášení bez hesla | R 2 | A2 | V1 |
| Přihlášení přes Google, Apple, Seznam, MojeID | R 2 | A7 | V1 |
| Jasný text o ochraně dat, mobil na prvním místě | R 2, R 8 | A4, A5 | V1 |
| Losování jen pro registrované, losy za profil, losování v aplikaci | R 3.1, R 4, S 5 | D1 | V2 |
| Online losování pro nepřítomné | R 7 | D1b | V2 |
| Oddělené souhlasy, smazání účtu, doba uchování | R 8, S 6.4 | C1–C3 | V3 |
| Reaktivační kampaň minulých ročníků | R 5.5 | Sendmail + C1 | V3 |
| Osobní QR, vstupenka, rychlý vstup | R 3.1, S 2.1 | B1, B2 | V4 |
| Podíl registrovaných mezi návštěvníky | R 9, S 6.6 | B2 | V4 |
| QR stánku, nástěnka pozic s QR | S 5 | S2 | V5 |
| Mapa haly s filtrem oborů | S 6.5, S 2.2 | S1, S4 | V5 |
| Seznam navštívených stánků | S 2.2, S 5 | S3 | V5 |
| Tematické linie a časové bloky | S 0, S 4.1 | G0, G1 | V6 |
| Hlasování o tématech předem | S 4.3 | G2 | V6 |
| Hodnocení přednášek | S 4.3 | G3 | V6 |
| Záznamy, stream a materiály jen po přihlášení | R 3.2, R 7, S 4.3 | G4 | V6 |
| Časové sloty pro školy | S 3.2, S 7 | R1 | V7 |
| Rezervace schůzky u stánku | S 1.1, R 3.1 | R2 | V7 |
| Rezervace kontroly CV, fotokoutku, poradny, pitche | R 3.1, S 2.2 | R3 | V7 |
| Videohovor se stánkem | R 7 | R4 | V7 |
| Balíčky účasti, zvýrazněné pozice | S 1.1, S 6.3 | I2 | V8 |
| Rozšířený profil firmy | S 1.1 | I1, I1b | V8 |
| Označení pro skupiny (úvazky, cizinci, OZP, 50+, okamžitý nástup), studentská zóna | S 2.4, S 3.2 | I1b | V8 |
| Prodloužená online fáze | S 1.3 | I3 | V8 |
| Promo kit a vlastní odkazy firem, škol, ÚP | R 5.1, R 5.3 | F1, F2 | V9 |
| QR plakáty | R 4, R 5.4 | F3 | V9 |
| Trychtýř registrací, KPI | R 9, S 6.6 | F4 | V9 |
| Stav reakce v profilu | R 3.2, S 2.3 | H5 | V10 |
| Follow-up firem, export kandidátů | S 1.3 | I3r, I4 | V10 |
| Souhrnný e-mail po veletrhu | S 2.3, S 7 | H6 | V10 |
| Postupné doplňování profilu | R 2 | H2b | V11 |
| Doporučení firem, pozic, přednášek | S 2.1 | H2, H3 | V11 |
| Osobní plán návštěvy | S 2.1, R 3.1 | H1 | V11 |
| Upozornění na nové pozice | S 2.3, R 3.2 | H4 | V11 + V3 |
| Mobilní web / PWA | S 2.2 | J1 | V12 |
| Živá tabule „Dnes nabíráme“ | S 1.2, S 5 | J4 | V12 |
| Skenování QR návštěvníků firmou, CV jedním skenem | S 1.2, R 3.1 | B3 | V13 |
| Sken neregistrovaného → zkrácená registrace | R 4 | B3b | V13 + V1 |
| Report pro zaměstnavatele | S 1.3 | I5 | V13 |
| Losování vázané na návštěvu stánku | S 1.2, S 5 | D2 | V13 + V2 |
| Okamžitá pozvánka během dne | S 5 | I14 | V13 |
| Studentský účet, kód třídy, ochrana nezletilých | R 5.2, R 6, S 3.4 | E1 | V14 |
| Studentská mise, žebříček tříd | S 3.2, S 5 | E2, E3 | V14 |
| Portál a report pro školy | S 3.3 | E3 | V14 |
| Vitrína kandidátů | S 2.2, S 6.3 | I8 | V15 |
| Diskrétní režim | S 2.4, R 8 | C4 | V15 |
| Předběžný matching | S 1.1 | I7 | V15 |
| Tematické online veletrhy | S 6.1, R 7 | K2 | V16 |
| Chat se zaměstnavatelem, ATS | S 5, S 1.3 | I13, I12 | V16 |
| Předvyplnění z CV, kontrola CV | R 2, S 2.1 | H7, H8 | V16 |
