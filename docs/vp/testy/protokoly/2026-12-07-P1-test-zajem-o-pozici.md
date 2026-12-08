> **Archiv protokolu ručního testu.** Tester: vlse2610 · datum: 4.–7. 12. 2026 (1. průchod, jen Docker; části 1–2, dál nepokračováno) · testovaný kód: `master-vp` průběžně, naposledy `5d947190` (7. 12.) · zdroj: větev `vp/testy-n1-p1`, commit `03e8d798`.
> Výsledky ber s opatrností: během testu se opravovaly chyby bránící registraci, odkazy v e-mailech vedly na `vs.dev.local`, které v síti testerky ještě nebylo v DNS, a nebylo jasné, kdy použít HTTP (v této konfiguraci Dockeru port 8080) a kdy HTTPS. Test proběhl jen v Dockeru; zopakuje se podle upraveného scénáře (stejné soubory o úroveň výš).
> Text scénáře může být novější než testovaný kód. Nálezy jsou v issues (viz [README](README.md)); soubor se dál nemění.

# Test: proces návštěvník → firma, zájem o pozici (P1)

Celý proces, na kterém stojí 1. vydání: registrace návštěvníka a zástupce firmy, profil návštěvníka se životopisem,
přiřazení zástupce k firmě, úprava firmy a pozice zástupcem, zájem o pozici s e-maily a přílohami, přehled zájemců
a oprávnění (kdo co vidí).

- **Balíky:** #171 (kdo vidí zájemce), #172 (odeslání na e-mail zástupce), #173 (e-maily při zájmu), #174, #180
  (dokumenty), #188 (přiřazení zástupce); zastřešující #177. Podmínka vydání – [`VYDANI.md`](../../VYDANI.md), krok 1.
- **Předpoklad:** [N1](../N1-test-nasazeni.md) dokončený v tomtéž prostředí (DB po migracích, účty z N1 existují).
- **Prostředí:** Docker (smtp4dev http://localhost:5000), pak testovací doména na serveru (e-maily na vlastní adresy).
- **Přepínače (jako 1. vydání):** `vp.profil-dokumenty`, `vp.zajem-email` zapnuté, ostatní vypnuté
  (`app/Site/NajdiSi/ConfigurationFeatures.php`, v Dockeru jen lokálně – necommitovat). Část 8 je mění.
- **Soubory k testu:** `cv.pdf`, `dopis.pdf`, `nove-cv.pdf` (libovolné malé PDF), `virus.exe` (libovolný soubor s příponou .exe),
  `velky.pdf` (přes 10 MB).

## Záznam testu

| Údaj                                                                 | Hodnota                                     |
| -------------------------------------------------------------------- | ------------------------------------------- |
| Tester                                                               |                                             |
| Prostředí                                                            | Docker / server (adresa)                    |
| Datum                                                                |                                             |
| Commit (`git log -1 --format=%h`)                                    |                                             |
| Prohlížeč                                                            |                                             |
| Účet návštěvníka (část 1)                                            | `p1_navstevnik`                             |
| Účet zástupce (část 2)                                               | `p1_zastupce`                               |
| Firma a pozice (část 2–3)                                            | `P1 Testovací firma`, `P1 Testovací pozice` |
| Id pozice (`SELECT id FROM job WHERE nazev = 'P1 Testovací pozice'`) |                                             |

Výsledek u každého bodu: **OK** / **CHYBA** / **NEPROVEDENO** / **NEJASNÉ**; u chyby do poznámky postup, hlášku,
snímek obrazovky. Hlášení výsledků viz [README.md](../README.md). Hesla nezapisujte.

**Konzole prohlížeče:** F12 → Konzole, vložit příkaz; `.then(r => r.text()).then(t => console.log(t))` vypíše odpověď.

## 1. Návštěvník: registrace a profil

| #    | Co udělat                                                                                                       | Očekávaný výsledek                                                                                                                              | Výsledek    | Poznámka                                                                           |
| ---- | --------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- | ----------- | ---------------------------------------------------------------------------------- |
| 1.1  | Registrace na webu: přihlašovací jméno `p1_navstevnik`, heslo, vlastní e-mail; **bez** „zástupce firmy“         | Hláška o odeslání potvrzovacího e-mailu; e-mail přijde                                                                                          | ok          |                                                                                    |
| 1.2  | Potvrdit registraci odkazem z e-mailu                                                                           | „Potvrzeno, Vaše registrace byla dokončena.“; e-mail o dokončení registrace                                                                     | ok          | v adres.radku  vs.dev.local                                                        |
| 1.3  | Přihlásit se `p1_navstevnik`, otevřít Profil návštěvníka                                                        | Formulář osobních údajů; pod ním blok „Životopis a motivační dopis“ s textem „Soubory můžete nahrát, až uložíte údaje profilu“                  | **chyba**   | neplatne prihlaseni - **navstevnik neni v credentials**                            |
|      | **<u>Tento stav obesla tim, ze zapnuty  'vp.registrace-emailem' => true, 'vp.prihlaseni-odkazem' => true,</u>** |                                                                                                                                                 |             | tim se z toho stava prihlaseni /registrace mailem<br/><br/>radek pridala Selnerová |
| 1.4  | Vyplnit a uložit osobní údaje (jméno, příjmení, telefon, vzdělání, dovednosti)                                  | Údaje uložené; v bloku „Životopis a motivační dopis“ dvě části (Životopis, Motivační dopis) „Zatím nenahráno.“, povolené typy a „nejvýše 10 MB“ | ok          |                                                                                    |
| 1.5  | Životopis: vybrat `virus.exe` → Nahrát soubor                                                                   | „Soubor virus.exe má nepovolený typ… Soubor neuložen.“                                                                                          | neprovedeno | soubor .exe nelze vybrat, neni v nabizenych priponach                              |
| 1.6  | Životopis: `velky.pdf` (přes 10 MB) → Nahrát soubor                                                             | Hláška „… je příliš velký …“; nic se neuloží. (Na serveru s nižším limitem PHP může přijít „Nebyl vybrán žádný soubor“ – zapsat do poznámky)    | ok          |                                                                                    |
| 1.7  | Životopis: `cv.pdf` → Nahrát soubor                                                                             | „Uložen váš životopis: cv.pdf.“; v bloku „Uloženo: cv.pdf (… kB)“, tlačítka Vyměnit soubor a Smazat soubor                                      | ok          |                                                                                    |
| 1.8  | Motivační dopis: `dopis.pdf` → Nahrát soubor                                                                    | „Uložen váš motivační dopis: dopis.pdf.“                                                                                                        | ok          |                                                                                    |
| 1.9  | Životopis: Smazat soubor → potvrdit                                                                             | „Soubor smazán. Zájmů o pozici, které jste už odeslali, se to netýká.“; „Zatím nenahráno.“                                                      | ok          |                                                                                    |
| 1.10 | Životopis znovu `cv.pdf`                                                                                        | Uloženo                                                                                                                                         | ok          |                                                                                    |

## 2. Zástupce firmy: registrace, role, firma a přiřazení

| #   | Co udělat                                                                                                                                                 | Očekávaný výsledek                                                                                                                                                          | Výsledek                             | Poznámka                                                                                                                        |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------- |
| 2.1 | V jiném prohlížeči (nebo anonymním okně) registrace `p1_zastupce`, vlastní e-mail (jiný než v 1.1), **se** zaškrtnutým „zástupce firmy“; potvrdit odkazem | Registrace dokončena; role `visitor` (roli zástupce přidělí správce)                                                                                                        | **CHYBA**zastupce neni v credentials | maily ok,<br/>v adrese <br/> registrace dokoncena, ale  zastupce neni v credentials                                             |
|     | <u>******Tento stav obesla tim, ze zapnuty  'vp.registrace-emailem' => true, 'vp.prihlaseni-odkazem' => t**</u>rue,**                                     |                                                                                                                                                                             |                                      | tim se z toho stava prihlaseni /registrace mailem<br/><br/>radek pridala Selnerová                                              |
| 2.2 | Jako **supervisor** v ADMIN CREDENTIALS (adresa z N1) změnit roli `p1_zastupce` na `representative`                                                       | Role změněna                                                                                                                                                                | **chyba**                            | hlásí <br/>Stránka je určena pouze pro editaci v administraci.                                                                  |
|     | **jako events_administrator** totez                                                                                                                       | Role změněna                                                                                                                                                                | ok                                   | radek pridala Selnerová                                                                                                         |
| 2.3 | Jako **events_administrator** v administraci firem (events admin → firmy) založit firmu `P1 Testovací firma`                                              | Firma v seznamu                                                                                                                                                             | **chyba**                            | **Fatal error**: Uncaught PDOException: SQLSTATE[42S22]: Column not found: 1054 Unknown column 'registration_number' i          |
| 2.4 | Events admin → zástupci firem: přiřadit `p1_zastupce` k `P1 Testovací firma`                                                                              | „Zástupce p1_zastupce přiřazen k firmě P1 Testovací firma.“ a „E-mail o dokončení registrace odeslán na …“; e-mail přijde (text „Jste zástupcem firmy P1 Testovací firma…“) | **chyba**                            | **Fatal error**: Uncaught PDOException: SQLSTATE[42S22]: Column not found: 1054 Unknown column 'registration_number' in 'SELECT |
|     | **vykonala jsem pokus o prihlaseni  do Build panelu jako uzivatel build  s roli build_operator**<br/>http://localhost:8080/build/login                    | za  účelem provedení  dokončení migrací, jsou-li                                                                                                                            | "Neplatné přihlášení"                | radek pridala Selnerová                                                                                                         |
| 2.5 | Totéž přiřazení znovu                                                                                                                                     | „Zástupce p1_zastupce už je k firmě P1 Testovací firma přiřazen.“ – žádná chyba                                                                                             | neprovedeno                          |                                                                                                                                 |
| 2.6 | Pro část 6: založit druhou firmu `P1 Jiná firma` a druhého zástupce `p1_zastupce2` (postup 2.1–2.4)                                                       | Přiřazení hotové                                                                                                                                                            | neprovedeno                          |                                                                                                                                 |

## 3. Zástupce: úprava firmy a pozice

| #   | Co udělat                                                                                      | Očekávaný výsledek                                                                           | Výsledek | Poznámka |
| --- | ---------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- | -------- | -------- |
| 3.1 | Přihlásit `p1_zastupce`, otevřít Profil firmy, zapnout editaci                                 | Údaje firmy `P1 Testovací firma` v režimu úprav                                              |          |          |
| 3.2 | Upravit a uložit adresu, kontakt a popis firmy                                                 | Uloženo; po obnovení stránky údaje zůstanou                                                  |          |          |
| 3.3 | V pozicích firmy založit pozici `P1 Testovací pozice` (popis, požadavky, vzdělání) a zveřejnit | Pozice uložená a zveřejněná; id pozice zapsat do Záznamu (dotaz v DB)                        |          |          |
| 3.4 | Odhlásit; nepřihlášený otevřít Nabídku pracovních pozic                                        | `P1 Testovací pozice` je v nabídce; bez tlačítek „Mám zájem…“ a „Chci si prohlédnout údaje…“ |          |          |

## 4. Návštěvník: zájem o pozici

| #   | Co udělat                                                                                                                                                                 | Očekávaný výsledek                                                                                                                                                                                                                                                          | Výsledek | Poznámka |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------- | -------- |
| 4.1 | Přihlásit `p1_navstevnik`, Nabídka pracovních pozic → `P1 Testovací pozice` → „Mám zájem o tuto pozici“                                                                   | Formulář předvyplněný z profilu; e-mail jen pro čtení (z registrace)                                                                                                                                                                                                        |          |          |
| 4.2 | Formulář odeslat („Odeslat údaje zaměstnavateli“)                                                                                                                         | „Zájem o pozici P1 Testovací pozice odeslán.“                                                                                                                                                                                                                               |          |          |
| 4.3 | E-maily (smtp4dev / schránky)                                                                                                                                             | **Zástupce `p1_zastupce`:** „… zájemce o pozici P1 Testovací pozice“ – údaje návštěvníka a **2 přílohy** (Životopis – cv.pdf, Motivační dopis – dopis.pdf). **Návštěvník:** „… odeslaný zájem o pozici …“ – odeslané údaje a seznam přiložených souborů. `p1_zastupce2` nic |          |          |
| 4.4 | U pozice „Chci si prohlédnout údaje, které jsem odeslal/a“                                                                                                                | Vidí svůj odeslaný zájem                                                                                                                                                                                                                                                    |          |          |
| 4.5 | Formulář zájmu se u pozice už nenabízí; v konzoli `fetch('events/v1/job/<id pozice>/jobrequest', {method: 'POST'}).then(r => console.log(r.status))`, pak obnovit stránku | „Zájem o tuto pozici byl již odeslán dříve.“; žádný nový e-mail                                                                                                                                                                                                             |          |          |

## 5. Zástupce: přehled zájemců

| #   | Co udělat                                                                                                                                                                           | Očekávaný výsledek                                                                      | Výsledek | Poznámka |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- | -------- | -------- |
| 5.1 | Přihlásit `p1_zastupce`, Nabídka pracovních pozic → `P1 Testovací pozice` → „Chci si prohlédnout údaje, které zájemci odeslali“                                                     | Seznam zájemců s `p1_navstevnik`                                                        |          |          |
| 5.2 | U zájmu „Chci odeslat uložený zájem o pozici na svůj e-mail“                                                                                                                        | „Pracovní údaje pro pozici P1 Testovací pozice odeslány.“; e-mail s údaji a 2 přílohami |          |          |
| 5.3 | Zástupce u pozice nemá „Mám zájem o tuto pozici“; v konzoli `fetch('events/v1/job/<id pozice>/jobrequest', {method: 'POST'}).then(r => console.log(r.status))`, pak obnovit stránku | „Zájem o pozici může odeslat jen přihlášený návštěvník.“; v DB žádný nový zájem         |          |          |

## 6. Kdo co vidí

V konzoli: `fetch('events/v1/data/job/<id pozice>/jobrequest').then(r => r.text()).then(t => console.log(t))` –
vypíše HTML seznamu zájemců (v pořádku je i prázdný seznam / hláška bez údajů).

| #   | Kdo                                   | Očekávaný výsledek                                                                     | Výsledek | Poznámka |
| --- | ------------------------------------- | -------------------------------------------------------------------------------------- | -------- | -------- |
| 6.1 | Nepřihlášený                          | V odpovědi **žádné** jméno, e-mail ani telefon `p1_navstevnik`                         |          |          |
| 6.2 | `p1_zastupce2` (zástupce jiné firmy)  | Žádné údaje zájemců; u pozice není „Chci si prohlédnout údaje, které zájemci odeslali“ |          |          |
| 6.3 | Jiný návštěvník (nový účet nebo z N1) | Žádné údaje `p1_navstevnik`                                                            |          |          |
| 6.4 | `p1_navstevnik`                       | Jen vlastní zájem                                                                      |          |          |
| 6.5 | `p1_zastupce`                         | Údaje zájemce                                                                          |          |          |
| 6.6 | events_administrator                  | Údaje zájemce                                                                          |          |          |

## 7. Dokumenty zájmu jsou kopie

| #   | Co udělat                                                                                                                | Očekávaný výsledek                                                        | Výsledek | Poznámka |
| --- | ------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------- | -------- | -------- |
| 7.1 | `p1_navstevnik` v profilu smaže životopis a nahraje `nove-cv.pdf`                                                        | V profilu `nove-cv.pdf`                                                   |          |          |
| 7.2 | `p1_zastupce` znovu 5.2                                                                                                  | V e-mailu příloha **cv.pdf** (stav v době odeslání zájmu), ne nove-cv.pdf |          |          |
| 7.3 | Volitelně DB: `SELECT cv_document, letter_document FROM visitor_job_request` a `SELECT cv_document FROM visitor_profile` | Zájem ukazuje na jiné řádky `document` než profil                         |          |          |

## 8. Přepínače

| #   | Co udělat                                                                                         | Očekávaný výsledek                                                                       | Výsledek | Poznámka |
| --- | ------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- | -------- | -------- |
| 8.1 | Vypnout `vp.zajem-email`; nový návštěvník (nebo `p1_navstevnik` u jiné pozice firmy) odešle zájem | Hláška „Zájem o pozici … odeslán.“, **žádný** e-mail; zájem v přehledu zástupce (5.1) je |          |          |
| 8.2 | Vypnout `vp.profil-dokumenty`, otevřít profil návštěvníka                                         | Blok „Životopis a motivační dopis“ se nezobrazí; zbytek profilu beze změny               |          |          |
| 8.3 | Přepínače vrátit (oba zapnuté)                                                                    | —                                                                                        |          |          |
