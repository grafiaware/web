# Test: proces návštěvník → firma, zájem o pozici (P1) – server

Celý proces, na kterém stojí 1. vydání: registrace návštěvníka a zástupce firmy, profil návštěvníka se životopisem,
přiřazení zástupce k firmě, úprava firmy a pozice zástupcem, zájem o pozici s e-maily a přílohami, přehled zájemců
a oprávnění (kdo co vidí).

- **Balíky:** #171 (kdo vidí zájemce), #172 (odeslání na e-mail zástupce), #173 (e-maily při zájmu), #174, #180
  (dokumenty), #188 (přiřazení zástupce); zastřešující #177. Podmínka vydání – [`VYDANI.md`](../VYDANI.md), krok 1.
- **Prostředí: jen server** – testovací subdoména 1. vydání na produkčním serveru (`<web>` = `https://<subdoména>/`,
  adresu dodá Petr). Test v Dockeru je odložený do přepracování komponent (Petr, 9. 12. 2026); předchozí průchody
  v [protokolech](protokoly/README.md).
- **Předpoklad:** nasazení podle [`VYDANI.md`](../VYDANI.md) kroky 3–6 (migrace proběhly, web se zobrazí) – připraví Petr.
  Přepínače jako v 1. vydání: `vp.profil-dokumenty` a `vp.zajem-email` zapnuté, ostatní vypnuté (A1, A2 vypnuté –
  registrace je ta stará). Přepínače na serveru mění jen Petr.
- **Data jsou kopie produkce – skutečné firmy, zástupci a e-maily:**
  - zájem o pozici posílejte **jen** u `P1 Testovací pozice` – zájem u jiné pozice odejde e-mailem skutečné firmě,
  - u účtů zadávejte **jen vlastní e-mailové adresy** – každý účet jinou (potřeba 4: `p1_navstevnik`, `p1_navstevnik2`,
    `p1_zastupce`, `p1_zastupce2`),
  - nic jiného než testovací účty, firmy a pozice z tohoto scénáře neměňte.
- **Odkazy z e-mailů** otevírejte bez úprav adresy (nefunkční odkaz je nález) a v okně, kde **není nikdo přihlášený**
  (anonymní okno). V okně s přihlášeným uživatelem se po potvrzení ukáže jeho účet – to není chyba.
- **Stránka „Přehled všech pozic“** je jediná stránka s pozicemi a zájmem o pozici a načítá se dlouho. Po otevření
  **počkejte, až se načte celá** (v záložce prohlížeče se přestane točit kolečko) a teprve pak klikejte – před dokončením
  tlačítka nereagují. Dobu načtení zapisujte do poznámky (bod 3.4 vždy, jinde když je výrazně delší).
- **Synchronizace zástupce do events:** když registrovaný účet chybí v nabídce zástupců (2.4, 2.6) nebo se zástupce po
  přihlášení chová jako návštěvník (3.1, 5.1, 5.3), events_administrator stiskne tlačítko **Synchro** a krok se zopakuje.
  Do poznámky zapsat, zda bylo Synchro potřeba (známý problém, řeší Z1b – PR #250).
- **Soubory k testu:** `cv.pdf`, `dopis.pdf`, `nove-cv.pdf` (libovolné malé PDF), `virus.exe` (libovolný soubor
  s příponou .exe – stačí přejmenovat textový soubor), `velky.pdf` (přes 10 MB).

## Záznam testu

| Údaj | Hodnota |
|---|---|
| Tester | |
| Adresa (`<web>`) | |
| Datum | |
| Nasazená verze (commit – dodá Petr) | |
| Prohlížeč | |
| Účty | `p1_navstevnik`, `p1_navstevnik2`, `p1_zastupce`, `p1_zastupce2` |
| Firmy a pozice | `P1 Testovací firma` (`P1 Testovací pozice`), `P1 Jiná firma` |
| Id pozice `P1 Testovací pozice` (z DB – dodá Petr, `SELECT id FROM job WHERE nazev = 'P1 Testovací pozice'`) | |

Výsledek u každého bodu: **OK** / **CHYBA** / **NEPROVEDENO** / **NEJASNÉ**; u chyby do poznámky postup, hlášku,
snímek obrazovky. Hlášení výsledků viz [README.md](README.md). Hesla nezapisujte.

**Konzole prohlížeče:** F12 → Konzole, vložit příkaz; `.then(r => r.text()).then(t => console.log(t))` vypíše odpověď.
`<id>` v příkazech = id pozice ze Záznamu testu.

## 1. Návštěvník: registrace a profil

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 1.1 | V anonymním okně registrace: přihlašovací jméno `p1_navstevnik`, heslo, vlastní e-mail; **bez** „zástupce firmy“ | Hláška o odeslání potvrzovacího e-mailu; e-mail přijde | | |
| 1.2 | Potvrdit registraci odkazem z e-mailu (v anonymním okně, nikdo nepřihlášený) | „Potvrzeno, Vaše registrace byla dokončena.“; e-mail o dokončení registrace | | |
| 1.3 | Přihlásit se `p1_navstevnik`, otevřít Profil návštěvníka | Formulář osobních údajů; pod ním blok „Životopis a motivační dopis“ s textem „Soubory můžete nahrát, až uložíte údaje profilu“ | | |
| 1.4 | Vyplnit a uložit osobní údaje (jméno, příjmení, telefon, vzdělání, dovednosti) | Údaje uložené; v bloku dvě části (Životopis, Motivační dopis) „Zatím nenahráno.“, povolené typy a „nejvýše 10 MB“ | | |
| 1.5 | Životopis: `virus.exe` → Nahrát soubor (v dialogu přepnout filtr na „Všechny soubory (*.*)“) | „Soubor virus.exe má nepovolený typ… Soubor neuložen.“ | | |
| 1.6 | Životopis: `velky.pdf` → Nahrát soubor | „… je příliš velký … Soubor neuložen.“; nic se neuloží. Při nižším limitu PHP na serveru může přijít „Nebyl vybrán žádný soubor“ – zapsat do poznámky | | |
| 1.7 | Životopis: `cv.pdf` → Nahrát soubor | „Uložen váš životopis: cv.pdf.“; „Uloženo: cv.pdf (… kB)“, tlačítka Vyměnit soubor a Smazat soubor | | |
| 1.8 | Motivační dopis: `dopis.pdf` → Nahrát soubor | „Uložen váš motivační dopis: dopis.pdf.“ | | |
| 1.9 | Životopis: Smazat soubor → potvrdit | „Soubor smazán. Zájmů o pozici, které jste už odeslali, se to netýká.“; „Zatím nenahráno.“ | | |
| 1.10 | Životopis znovu `cv.pdf` | Uloženo | | |

## 2. Zástupce firmy: registrace, role, firma a přiřazení

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 2.1 | V jiném anonymním okně (nebo jiném prohlížeči) registrace `p1_zastupce`, jiný vlastní e-mail, **se** zaškrtnutým „zástupce firmy“; potvrdit odkazem | Registrace dokončena; role `visitor` (roli zástupce přidělí správce) | | |
| 2.2 | Jako **events_administrator** v ADMIN CREDENTIALS změnit roli `p1_zastupce` na `representative` | Role změněna | | |
| 2.3 | Jako events_administrator v administraci firem založit firmu `P1 Testovací firma` | Firma v seznamu | | |
| 2.4 | Events admin → zástupci firem: přiřadit `p1_zastupce` k `P1 Testovací firma` (když v nabídce chybí – Synchro, viz úvod) | „Zástupce p1_zastupce přiřazen k firmě P1 Testovací firma.“ a „E-mail o dokončení registrace odeslán na …“; e-mail „Jste zástupcem firmy P1 Testovací firma…“. V nabídce jen účty s rolí `representative` | | |
| 2.5 | Totéž přiřazení znovu | „Zástupce p1_zastupce už je k firmě P1 Testovací firma přiřazen.“ – žádná chyba | | |
| 2.6 | Pro část 6: firma `P1 Jiná firma` a zástupce `p1_zastupce2` (postup 2.1–2.4) | Přiřazení hotové | | |

## 3. Zástupce: úprava firmy a pozice

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 3.1 | Přihlásit `p1_zastupce`, otevřít Profil firmy, zapnout editaci | Údaje firmy `P1 Testovací firma` v režimu úprav | | |
| 3.2 | Upravit a uložit adresu, kontakt a popis firmy | Uloženo; po obnovení stránky údaje zůstanou. Název firmy zástupce měnit nemůže („Nemáte oprávnění.“ – mění ho administrátor) | | |
| 3.3 | V pozicích firmy založit pozici `P1 Testovací pozice` (popis, požadavky, vzdělání) a uložit | Pozice uložená; Petr doplní id pozice do Záznamu | | |
| 3.4 | Odhlásit; nepřihlášený otevřít **Přehled všech pozic**, počkat na úplné načtení | Doba načtení do poznámky (s); `P1 Testovací pozice` u firmy `P1 Testovací firma`; po rozkliknutí bez tlačítek „Mám zájem…“ a „Chci si prohlédnout údaje…“ | | |

## 4. Návštěvník: zájem o pozici

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 4.1 | Přihlásit `p1_navstevnik`, Přehled všech pozic (počkat na načtení) → `P1 Testovací pozice` → „Mám zájem o tuto pozici“ | Formulář předvyplněný z profilu; e-mail jen pro čtení (z registrace) | | |
| 4.2 | Formulář odeslat („Odeslat údaje zaměstnavateli“) | „Zájem o pozici P1 Testovací pozice odeslán.“ | | |
| 4.3 | E-maily ve schránkách | **`p1_zastupce`:** „… zájemce o pozici P1 Testovací pozice“ – údaje návštěvníka a **2 přílohy** (Životopis – cv.pdf, Motivační dopis – dopis.pdf). **`p1_navstevnik`:** „… odeslaný zájem o pozici …“ – odeslané údaje a seznam přiložených souborů. `p1_zastupce2` nic | | |
| 4.4 | U pozice „Chci si prohlédnout údaje, které jsem odeslal/a“ | Vidí svůj odeslaný zájem | | |
| 4.5 | Formulář zájmu se u pozice už nenabízí. V konzoli `fetch('events/v1/job/<id>/jobrequest', {method: 'POST'}).then(r => console.log(r.status))`, pak obnovit stránku | V konzoli číslo (stav odpovědi); po obnovení „Zájem o tuto pozici byl již odeslán dříve.“; žádný nový e-mail | | |

## 5. Zástupce: přehled zájemců

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 5.1 | Přihlásit `p1_zastupce`, Přehled všech pozic → `P1 Testovací pozice` → „Chci si prohlédnout údaje, které zájemci odeslali“ | Seznam zájemců s `p1_navstevnik` | | |
| 5.2 | U zájmu „Chci odeslat uložený zájem o pozici na svůj e-mail“ | „Pracovní údaje pro pozici P1 Testovací pozice odeslány.“; e-mail s údaji a 2 přílohami | | |
| 5.3 | Zástupce u pozice nemá „Mám zájem o tuto pozici“. V konzoli `fetch('events/v1/job/<id>/jobrequest', {method: 'POST'}).then(r => console.log(r.status))`, pak obnovit stránku | „Zájem o pozici může odeslat jen přihlášený návštěvník.“; Petr ověří v DB, že nevznikl nový zájem | | |

## 6. Kdo co vidí

V konzoli na `<web>`: `fetch('events/v1/data/job/<id>/jobrequest').then(r => r.text()).then(t => console.log(t))` –
vypíše HTML seznamu zájemců (v pořádku je i prázdný seznam nebo hláška bez údajů).

| # | Kdo | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 6.1 | Nepřihlášený | V odpovědi **žádné** jméno, e-mail ani telefon `p1_navstevnik` | | |
| 6.2 | `p1_zastupce2` (zástupce jiné firmy) | Žádné údaje zájemců; u pozice v Přehledu všech pozic není „Chci si prohlédnout údaje, které zájemci odeslali“ | | |
| 6.3 | `p1_navstevnik2` (nová registrace podle 1.1–1.2, vlastní e-mail) | Žádné údaje `p1_navstevnik` | | |
| 6.4 | `p1_navstevnik` | Jen vlastní zájem | | |
| 6.5 | `p1_zastupce` | Údaje zájemce | | |
| 6.6 | events_administrator | Údaje zájemce | | |

## 7. Dokumenty zájmu jsou kopie

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 7.1 | `p1_navstevnik` v profilu smaže životopis a nahraje `nove-cv.pdf` | V profilu `nove-cv.pdf` | | |
| 7.2 | `p1_zastupce` znovu 5.2 | V e-mailu příloha **cv.pdf** (stav v době odeslání zájmu), ne nove-cv.pdf | | |

## 8. Přepínače (jen po dohodě s Petrem – přepínače na serveru mění on)

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 8.1 | Petr vypne `vp.zajem-email`; `p1_navstevnik2` odešle zájem o `P1 Testovací pozice` | „Zájem o pozici … odeslán.“, **žádný** e-mail; zájem v přehledu zástupce (5.1) je | | |
| 8.2 | Petr vypne `vp.profil-dokumenty`; otevřít profil návštěvníka | Blok „Životopis a motivační dopis“ se nezobrazí; zbytek profilu beze změny | | |
| 8.3 | Petr přepínače vrátí (oba zapnuté) | — | | |

## 9. Po testu

| # | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
|---|---|---|---|---|
| 9.1 | Odhlásit všechny účty; zapsat, které testovací účty, firmy a pozice zůstaly | Seznam v poznámce – co s nimi před ostrým provozem, rozhodne Petr | | |
