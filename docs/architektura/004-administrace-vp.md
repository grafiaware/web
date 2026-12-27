# ADR 004: Administrace VP mimo Red menu a směr pro Components (příprava na API / React)

- **Stav:** navrženo (15. 12. 2026), rozhodnuto pro fázi 1 (Petr, 15. 12. 2026 – sekce 6–8); fáze 1 implementována (sekce 8), #284 samostatně.
- **Týká se:** #170, návaznost #111 (ADR 001/002), #90 (role), #163 (úklid šablon), #164 (formuláře), #171 (kdo co vidí),
  #284 (následné požadavky stránky v jednom middleware).

Dva cíle (Petr, 15. 12. 2026):

1. **Oddělit administraci od menu Red** – nedělat pro každou administrační stránku statickou položku menu.
2. **Analyzovat Components a navrhnout zlepšení** – případně jako přípravu na React (zatím nerozhodnuto).

---

## 1. Současný stav

### 1.1 Administrační stránky

| Kde | Stránky | Technologie |
|-----|---------|-------------|
| Statické šablony v Red menu (`local/site/najdisi/static/…`) | events/admin: `admin-company`, `admin-representative`, `admin-pozadovane-vzdelani`, `maintenance/*`, `reservation`, `promo`; `events/synchro`; vp: `event`, `event-content`, `event-content-type`, `event-link`, `event-link-phase`, `institution`, `institution-type` (G0); auth/admin: `admin-credentials`, `admin-role` | šablona dostane `$container`, sama si vezme repozitáře, sama kontroluje roli (`if ($role != EVENTS_ADMINISTRATOR) … return`) |
| Vlastní stránky mimo Red (ADR 002) | losování (`events/v1/lottery…`), odkazy/promo (`events/v1/promo`), Build (`/build`) | kontrolér + `Pages/*.php` + vlastní `_layout.php` bez menu webu |

Jak se dnes statická stránka zobrazí:

1. položka menu v Red (redakce ji založí, nastaví šablonu, viditelnost podle role),
2. hlavní požadavek → `web/v1/page/item/:uid` → layout site s menu,
3. kaskáda → `events/v1/static/:menuItemId` → `ComponentStaticControler` → registry (SQLite) → cesta šablony → šablona.

Důsledky: administrační stránka **existuje jen díky položce menu** (na každém prostředí ji musí někdo založit, #151),
kontrolér `static` pouští GET každému (AUTHENTICATED i ANONYMOUS) a **oprávnění hlídá až šablona** – opomenutý `if`
= únik dat. Logika (dotazy do DB, rozhodování podle role) je v šablonách.

### 1.2 Components (`src/Component`, `src/Module/Events/Component`)

Stavba: **Component** (View, šablona + plugin šablony) ← **ViewModel** (načte entity přes Repository, vrátí pole přes
`getIterator()`) ← **RouteSegment** (single / family, např. `company/131/job/354`) → **ComponentEventsControler**
(`dataList`, `dataItem`, `familyDataList`, `familyDataItem` – komponenta z kontejneru podle jména z URL).

Zjištění:

| # | Zjištění | Dopad |
|---|----------|-------|
| C1 | **Oprávnění ve třech vrstvách**: role v `getComponentPermissions()` (DISPLAY/EDIT), `AccessPresentation` v kontejneru (jen `hasAnyPermission`, EDIT se u položek nepoužije), záznam v ViewModelu (`isDataEditable()`, `RepresentativeTrait`, `JobRequestAccessTrait`). Zápis (POST) má **čtvrtou, vlastní** kontrolu v kontroléru (`JobControler::hasReprePermission`). | Kdo co vidí/edituje se nedá přečíst na jednom místě (požadavek #171); logika čtení a zápisu se může rozejít. |
| C2 | ViewModel vrací pole – dobrý základ. Ale do pole se míchá **prezentace**: cesty šablon (`beforeRenderingHook` přidá `fieldsTemplate`), `dataRedApiUri` pro kaskádu, texty nadpisů. Tvar pole není nikde popsán („viewmodel neodpovídá definici“). | Pole nejde přímo použít jako API; šablony závisí na nepopsaných klíčích. |
| C3 | **Kaskáda po jednotlivých položkách**: šablony stránek vypisují `div.cascade` pro každou firmu, pozici, zájem, tagy. Stránka „nabídka pracovních pozic“ = **~190 požadavků** (HAR revoluce.org 14. 12.), na produkci najdisi.cz čekání 2–5 s. Každý požadavek: celý stack middleware, kontejner events, session. | Pomalé stránky, zátěž hostingu (limit PHP procesů → 503), zámek session (#284). |
| C4 | Stránkové šablony (`static/events/nabídka pracovnich pozic/template.php`, `vp/event/template.php` …) si samy berou repozitáře z `$container` a skládají data. | Logika mimo ViewModel/službu, netestovatelné. |
| C5 | Jména služeb komponent se skládají z URL (`$parentName."Family".$childName."List"`), aliasy v kontejneru. | Funguje, ale překlep = chyba za běhu; přehled komponent chybí. |
| C6 | Mrtvý / zdvojený kód (`OLDCompanyJobsListComponent`, staré šablony, `tests/*` stránky v menu). | Souvisí s #163. |

---

## 2. Cíl 1 – administrace mimo Red menu

### Varianty

**A) Samostatné stránky s vlastním layoutem (ADR 002, jako losování)**
Kontrolér + `Pages/` + `_layout.php`; vlastní rozcestník „Administrace“ podle role.
\+ jednoduché, nezávislé na Red, už se používá. − vlastní layout bez hlavičky/menu webu (pro stolní administraci
spíš nevýhoda), každá stránka = kontrolér + šablona; dnešní statické šablony by se přepisovaly.

**B) „Obal“ stránky v layoutu webu bez položky menu (doporučuji)**
- Nová routa `GET /web/v1/page/app/:name` (název k diskusi): `PageControler` složí **stejný layout site** (hlavička, menu,
  přihlášení) jako dnes `searchResult()` – do obsahu vloží jen kaskádní `div` s `data-red-apiuri` na modul.
- Obsah: `GET /events/v1/admin/:name` (a `auth/v1/admin/:name`) – kontrolér vezme šablonu z **katalogu administrace**,
  ne z registry menu.
- **Katalog administrace** v konfiguraci site (např. `ConfigurationAdmin::pages()`):
  `klíč => [titulek, modul, šablona, role, přepínač vp.*]`. Jedno místo, kde je vidět, která stránka komu patří.
- **Oprávnění v kontroléru** podle katalogu (role + přepínač), ne v šabloně → zapomenutý `if` už nic nepustí;
  vypnutý přepínač = 404 jako u rout.
- **Navigace**: blok „Administrace“ (odkazy z katalogu filtrované rolí) – v hlavičce pro přihlášené s rolí, nebo
  rozcestník `/web/v1/page/app/admin`. Red menu zůstává jen pro veřejný obsah a stránky návštěvníka/vystavovatele.
- **Převod stávajících stránek**: šablona se zkopíruje beze změny (dostává `$container` stejně jako dnes), z menu se
  položka po ověření odstraní. Stránku po stránce.

\+ žádná položka menu, žádný ruční krok na prostředí, oprávnění na jednom místě, šablony se nepřepisují,
vypadá jako zbytek webu. − nová routa v `Web` (malá), katalog = nový konfigurační soubor (stejný vzor jako
`ConfigurationFeatures`).

**C) Zůstat v Red a automatizovat menu** (#170 1b)
Skript / krok v Build panelu, který zakládá a skrývá položky menu podle rolí a přepínačů.
\+ nic nového v architektuře. − závislost na Red a jeho DB zůstává, oprávnění dál v šablonách, automatizace
menu je křehká (pořadí, uid, různé DB prostředí).

### Doporučení

**B**, protože řeší oba problémy (menu i oprávnění) bez přepisu šablon a dá se převádět postupně. A zůstává pro
stránky pro telefon / offline (losování, skener). Dá se vrátit k původnímu vzoru: obsah `events/v1/admin/:name` může
místo šablony vrátit komponentu.

---

## 3. Cíl 2 – Components a příprava na React

### Co React (nebo jiný frontend) potřebuje od backendu

1. **API s daty** (JSON) místo HTML fragmentů,
2. **popsaný tvar dat** (co je pole, co akce, co smí uživatel),
3. **oprávnění na serveru** (frontend jen skrývá tlačítka, rozhoduje server),
4. **málo požadavků na stránku** (data stránky v jednom až několika voláních).

Zlepšení Components, která pomáhají hned (PHP šablony) **i** případnému Reactu:

| Krok | Co | Řeší |
|------|----|------|
| K1 | **Politiky přístupu na jednom místě**: `CompanyAccess`, `JobAccess`, `JobRequestAccess` … (`canView`, `canEdit`, `canSeePersonalData`) – služby, které používá ViewModel (čtení) i kontrolér (zápis). Nahradí `RepresentativeTrait`, `JobRequestAccessTrait`, `hasReprePermission`. Unit testy matice role × vlastník. | C1, #171 |
| K2 | **Tvar výstupu ViewModelu**: `['data' => …, 'actions' => ['save' => …, 'remove' => …, 'add' => …], 'can' => ['edit' => bool, …], 'children' => [jméno => uri]]`. Cesty šablon a texty patří komponentě/šabloně, ne do dat. Postupně, s adaptérem pro staré šablony. | C2 |
| K3 | **JSON výstup ze stejného ViewModelu**: `ComponentEventsControler` při `Accept: application/json` vrátí pole ViewModelu (po K2) místo HTML. Bez nového modelu, bez duplikace. Pilot na jedné komponentě jen pro čtení (např. firma / pozice). | API pro React nebo cokoli jiného |
| K4 | **Méně požadavků**: seznam vyrenderuje položky na serveru (list komponenta už dostává prototyp položky), kaskáda jen pro opravdu líné části (zájmy o pozici, editace). Cíl pro „nabídku pozic“: z ~190 na jednotky požadavků. | C3, výkon na hostingu |
| K5 | **Logika ze stránkových šablon do ViewModelů/služeb** (nabídka pozic, profil firmy, G0) – šablona jen vypisuje. | C4, #163 |
| K6 | Úklid: mrtvé komponenty, testovací stránky v menu, katalog komponent (seznam aliasů a rout na jednom místě). | C5, C6 |

### React – kdy a jak

- **Teď ne.** Do veletrhu (27. 1. 2027) by šlo o novou technologii, build (Node), nasazení přes FTP a dvojí údržbu.
- **Připravit ano**: K1–K3 dělají z Components datové API; React (nebo Vue/Svelte, „ostrůvky“ v místech dnešních
  `div.cascade`) pak může převzít jednotlivé části bez přepisu backendu. Build JS by běžel lokálně / v CI, na hosting jde
  jen výsledný soubor do `public/assets` (pravidla AGENTS.md).
- Rozhodnutí o frameworku po veletrhu, na pilotu jedné stránky (např. administrace pozic) nad JSON z K3.

---

## 4. Navržený postup

Větev `arch/170-administrace` z `master-vp`; dílčí PR do ní (nebo přímo do `master-vp`, pokud jsou samostatné
a za přepínačem `vp.administrace`, výchozí vypnuto). Každý krok jde vrátit.

| Fáze | Obsah | Kdy |
|------|-------|-----|
| 0 | Diskuse a rozhodnutí tohoto ADR (otázky níže) | teď |
| 1 | Obal `web/v1/page/app/:name`, `events/v1/admin/:name`, katalog administrace, oprávnění v kontroléru, rozcestník; převod 1–2 stránek (G0 `vp/event`, `admin-company`) | před veletrhem (malé) |
| 2 | Převod zbylých administračních stránek (events, vp, auth), odstranění položek menu | před / po veletrhu |
| 3 | K1 politiky přístupu (začít zájmy o pozici a pozicemi – osobní údaje) | po veletrhu, K1 pro zájmy dřív |
| 4 | K4 méně požadavků na „nabídce pozic“ (měřit HAR před/po) | po veletrhu, případně dřív kvůli hostingu |
| 5 | K2 + K3 pilot JSON, K5, K6 | po veletrhu |
| 6 | Rozhodnutí o frontendu (React ano/ne) na pilotu | po veletrhu |

## 5. Otázky k rozhodnutí

1. Administrace v **layoutu webu** (hlavička, menu) – varianta B, nebo vlastní layout bez menu – varianta A?
2. Navigace administrace: blok v hlavičce, rozcestník, nebo obojí?
3. Katalog administrace v konfiguraci site (`app/Site/NajdiSi/…`), nebo v kódu modulu?
4. Které stránky převést před veletrhem (návrh: G0 program + firmy), které nechat v menu do konce akce?
5. Priorita K4 (počet požadavků) – řešit před veletrhem kvůli hostingu?
6. Vztah k #284 (pořadí middleware) – udělat spolu s fází 1?

## 6. Rozhodnutí (Petr, 15. 12. 2026)

1. **Administrace ve vlastním layoutu bez menu Red** – varianta A (vzor ADR 002, jako losování). Obal v layoutu webu
   (varianta B) se nedělá. Stávající statické šablony se do vlastního layoutu převezmou beze změny (dostanou `$container`).
2. Navigace: vysvětleno, rozhodne se s fází 1 (návrh: navigace uvnitř layoutu administrace z katalogu + jeden odkaz
   „Administrace“ na webu pro role, které mají aspoň jednu stránku).
3. **Katalog administrace v konfiguraci site** (`app/Site/NajdiSi/…`).
4. Stránky fáze 1: návrh v sekci 7, čeká na potvrzení.
5. **Components – K4 se nedělá jako „méně komponent/kaskád“.** Zachovat:
   - „kdo co vidí + kdo co edituje“ na úrovni komponenty (needitační / editační zobrazení podle oprávnění),
   - kontrolu oprávnění v kontrolérech před zápisem **a zároveň** že kdo nemá právo zapisovat, nevidí editovatelný stav,
   - znovupoužití stejných komponent na více stránkách (stránka vystavovatele, přehled pozic s filtrem, profil zástupce,
     profil návštěvníka),
   - hierarchické vnořování komponent pro hierarchická data.
   Směr: zefektivnit kód komponent, cache dat na serveru, zrobustnit a sjednotit třídy; JSON výstup a oddělení
   prezentačních informací od zobrazovaných dat jsou žádoucí. **Vyžaduje další diskusi** – samostatně, mimo fázi 1.
   Administrace komponenty nepotřebuje (hierarchie omezeně).
6. **#284 (rozpoznání následného požadavku v jednom middleware, pořadí ValidateUser/UnlockStatus) se udělá spolu s fází 1.**

## 7. Návrh stránek pro fázi 1 (k potvrzení)

Převést do administrace (layout administrace, katalog, oprávnění v kontroléru), pak smazat položku menu:

| Skupina | Stránky (static) | Role |
|---------|------------------|------|
| Program (G0) | `vp/event`, `vp/event-content`, `vp/event-content-type`, `vp/event-link`, `vp/event-link-phase`, `vp/institution`, `vp/institution-type` | events_administrator |
| Firmy a zástupci | `events/admin/admin-company`, `events/admin/admin-representative`, `events/admin/admin-pozadovane-vzdelani` | events_administrator |
| Odkazy na hotové stránky (jen položka katalogu, šablona se nepřevádí) | losování `events/v1/lottery`, rezervace `events/v1/reservation`, odkazy/promo `events/v1/promo` – nahradí rozcestníky `events/admin/reservation`, `events/admin/promo` | events_administrator / media_manager, přepínače `vp.losovani`, `vp.rezervace`, `vp.odkazy` |

Nepřevádět ve fázi 1:

| Stránka | Návrh |
|---------|-------|
| `events/admin/maintenance/archive companies` | od ročníku 2027 se nepoužívá (I0) – odstranit z menu, nepřevádět |
| `events/admin/maintenance/edit companies`, `events/synchro` | nástroje údržby / vývoje – po veletrhu, případně do Build panelu |
| `auth/admin/admin-credentials`, `auth/admin/admin-role` | modul auth (vlastní politika A9, později jiná doména) – po veletrhu, vlastní katalog v auth |
| `events/přehled pro test`, `events/tests/*` | testovací stránky – odstranit z menu (#163), nepřevádět |

Doplněk (Petr, 15. 12. 2026): navigace jako kombinace (lišta v layoutu administrace + rozcestník, jeden odkaz
„Administrace“ na webu); seznam stránek podle sekce 7 platí **včetně auth** `admin-credentials` a `admin-role`.

## 8. Fáze 1 – jak je to uděláno

Úprava po prvním vyzkoušení (Petr, 16. 12. 2026): **jeden systém layoutu** – administrace používá layout webu a skládá
se z komponent jako ostatní stránky, stejný vzhled. Samostatný layout administrace se nepoužívá.
Samostatné stránky s vlastním layoutem (losování, odkazy/promo, rezervace, obsluha, souhlasy) se do stejného systému
převedou **po fázi 1** (samostatný krok).

- **Sekce = administrační menu podle role** (Petr, 16. 12. 2026), jako menu Red: *Přidělování rolí*
  (`MenuComponentRoleGrantor` – global/auth/events/red_role_grantor), *Administrace veletrhu*
  (`MenuComponentEventsAdmin` – events_administrator), *Administrace obsahu* (`MenuComponentRedAdmin` –
  red_administrator). Menu Red `menu role grantor`, `menu events admin`, `menu red admin`, `menu visitor`
  a `menu representative` jsou od 27. 12. 2026 zrušená (komponenty smazané), stránky jsou jen v oblastech. Oprávnění plyne ze **zařazení stránky do sekce**; další rozlišení (které role
  smí uživatel přidělit) dělá formulář a kontrolér stránky. Tlačítko „Administrace“ tak vede každou roli do jejího
  menu. Jemnější oprávnění po stránkách by vyžadovalo nejdřív přestavbu systému oprávnění – mimo fázi 1.
  Stránka může role sekce výjimečně nahradit (odkazy na hotové stránky, jejichž kontrolér pouští jiné role: obsluha,
  souhlasy, odkazy/promo).
- **Katalog**: `app/Site/NajdiSi/ConfigurationAdmin::admin()` (sekce se skupinami, stránky) → `ConfigurationCache::admin()` →
  `Application\Admin\AdminCatalog` (role – pole nebo funkce politiky modulu, přepínač stránky, adresy). Celé za
  přepínačem **`vp.administrace`** (výchozí vypnuto). Site bez `ConfigurationAdmin` administraci nemá.
- **Stránka** (Web `PageControler`): `GET web/v1/administrace` (rozcestník) a `GET web/v1/administrace/:page` – layout
  webu (`layout.php`, hlavička, přihlášení, styly). Místo svislého menu Red (`telo/svislemenu.php`) je
  `telo/svislemenuAdministrace.php` s proměnnou `$adminMenu`; obsah v `$content`. Obojí jsou komponenty načítané kaskádou:
  - menu administrace `GET events/v1/administracemenu[/:page]` – značky a třídy svislého menu Red (vzhled webu),
  - obsah rozcestníku `GET events/v1/administrace`,
  - obsah stránky `GET events/v1/administrace/:page` nebo `GET auth/v1/administrace/:page` – šablona ze static beze
    změny (`$container` modulu),
  - odkazy na hotové stránky s vlastním kontrolérem (losování, rezervace, odkazy/promo, obsluha, souhlasy) – jen položka
    katalogu, role z konstant `ADMIN_ROLES` jejich kontrolérů.
- **Oprávnění**: `FrontControler\AdminPageControlerAbstract` vrátí obsah jen roli z katalogu (jinak hláška místo
  obsahu); šablony si kontrolu ponechaly (druhá pojistka, včetně režimu A6/A9 u účtů a rolí).
- **Odkaz na webu**: „Administrace“ v nabídce přihlášeného (logout) – jen pro role, které mají v katalogu aspoň
  jednu stránku. Editace údajů firem: přepínač v bloku přihlášení webu jako na ostatních stránkách.
- **Menu Red**: položky převedených stránek se smažou ručně až po ověření se zapnutým `vp.administrace`
  (seznam v sekci 7). Statické šablony zůstávají na místě (sdílí je menu i administrace, dokud položky existují).

## 9. Fáze 2 a přepínání obsahu (Petr, 16. 12. 2026)

- **Přepínání jen obsahu (menuSwap.js)** jako v menu Red: loader menu administrace má `data-nav-target-id`
  (`src/Application/Admin/Pages/menuLoader.php`), položky menu mají stejné atributy jako driver položky Red
  (`Application\Admin\AdminMenuDriver`): `href` (pushState), `data-red-content` (obsah do `menu_target`),
  `data-red-driver`, `data-red-presenteddriver`. Drivery: `GET events/v1/administracemenu/driver/:page` a
  `…/presenteddriver/:page`; prezentovaný driver uloží adresu stránky jako last GET (cíl přesměrování po odeslání
  formuláře, jako Red presentedDriver #190). Položky sekcí a skupin vedou na rozcestník (klíče `s__{sekce}`,
  `g__{sekce}__{skupina}` – parametr routy smí obsahovat jen písmena, číslice, `-` a `_`). Karty rozcestníku mají
  `data-nav-item` (id položky menu) – `menuSwap.js` je zpracuje jako klik v menu. Odkazy na samostatné stránky (url) atributy kaskády nemají; `menuSwap.js` položku bez
  `data-red-content` nechá načíst normálně.
- **Fáze 2 – zbylé administrační stránky v menu** (podle rolí v šablonách static): převedena
  `red/admin/static-registry` do sekce *Administrace obsahu* (modul red: `GET red/v1/administrace/:page`).
  Ostatní zbylé šablony s kontrolou role nejsou administrační (`events/company`, profily, `vp/vp-profil-vystavovatele`)
  nebo se podle sekce 7 nepřevádějí (`maintenance/*`, `events/synchro`, testovací stránky).
- **Návrat na web** (Petr, 16. 12. 2026): první položka menu administrace „Zpět na web“ (bez `data-red-content`, načte
  celou stránku); v administraci místo banneru úzká hlavička „Administrace“ s tlačítkem „Zpět na web“
  (`telo/hlavicka.php`, podmínka `isset($adminMenu)`).

## 10. Profil návštěvníka a vystavovatele mimo menu Red (Petr, 17. 12. 2026)

Menu Red zůstane jen pro redakční obsah. Stránky profilu návštěvníka (dosud `menu visitor`) a profilu vystavovatele
(dosud `menu representative`) jdou do stejného systému jako administrace:

- **Oblasti katalogu** (`areas` v `ConfigurationAdmin`): `administrace` (`vp.administrace`), `navstevnik` a
  `vystavovatel` (`vp.profily`). Oblast = stránka webu `web/v1/{oblast}[/{klíč}]`, vlastní menu (sekce oblasti) a
  **tlačítko v panelu přihlášeného** (Můj profil, Profil vystavovatele, Administrace – podle toho, kde má role stránky).
- Rozcestník oblasti: obsah `events/v1/administrace/a__{oblast}`, menu `events/v1/administracemenu/a__{oblast}`.
  Obsahové a menu routy modulů nemají přepínač na routě – hlídá katalog (vypnutá oblast = hláška místo obsahu).
- **Profil návštěvníka** (visitor): Pracovní údaje a dokumenty (`events/pracovni-udaje-navstevnika` – balíček pracovních
  údajů, životopis a dopis); Souhlas, stánky a losování (`events/profil-navstevnika`); Program a rezervace
  (`vp/vp-profil-navstevnika`); Zájmy o pozice (`events/zajmy-navstevnika` – všechny zájmy návštěvníka jako komponenty
  zájmu, s dokumenty a doplněním H2d); odkazy Moje vstupenka, Můj kód pro losování, Navštívené stánky.
- Šablona ze static dostane v oblasti proměnné `$adminArea` a `$adminPage`. Podle nich vynechá obsah, který patří jen
  do menu Red (úvodní texty pro nepřihlášené) nebo který je v oblasti na jiné stránce. V menu Red se šablona nemění.
- **Profil vystavovatele** (representative): Profil firmy (`events/profil-firmy`), Prezentace a odkazy
  (`vp/vp-profil-vystavovatele`), Adresa firmy, Kontakty firmy, Zástupci firmy, Pozice firmy, Zařazení pozic (tagy);
  odkazy Skener na stánku, Kontakty ze stánku.
- **Administrace veletrhu → Veletrh** (Petr, 25. 12. 2026) doplněna o odkazy Přehled skenů (`events/v1/admin/scans`)
  a Kontakty ze stánků (`events/v1/admin/stand-contacts` – kontakty ze všech stánků s filtrem podle firmy).
  Build panel (`/build`) zůstává záměrně bez navigace.
- Úzká hlavička ukazuje nadpis oblasti (`$adminTitle`).
- Po ověření se zapnutým `vp.profily` se smažou položky v menu Red `menu visitor` a `menu representative`.
  Komponenty menu jsou zrušené 27. 12. 2026; položky v DB smaže supervisor při ostrém nasazení (`docs/vp/VYDANI.md`).
  Zrušení předpokládá zapnuté `vp.administrace` a `vp.profily` – bez nich na stránky nevede navigace.
