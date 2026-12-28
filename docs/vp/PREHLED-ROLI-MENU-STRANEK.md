# Přehled rolí, menu a stránek – web Veletrh práce (site NajdiSi)

Stav kódu: `master-vp`, 26. 12. 2026 (po #340 – navigace podle pokynů Petra, sekce 8). Předchozí verze: 17. 12. 2026
(dokumenty projektu na claude.ai). Při změně rolí, oblastí nebo navigace dokument aktualizovat. Zdroj: `RoleEnum`, `RoleGrantPolicy`,
komponenty menu Red (`getComponentPermissions()`), `ConfigurationWeb::menu.services`, katalog oblastí a administrace
(`ConfigurationAdmin`, ADR 004), panel „Můj účet“ (A11), kontroléry samostatných stránek a šablony ve `static`.

**Co se od 17. 12. změnilo:**
- oblasti **Můj profil** a **Profil vystavovatele** mimo menu Red (#306, #308, #331) – sekce 4.3,
- panel **Můj účet** (A11, #323–#329): tlačítka oblastí a dne veletrhu, editační přepínače – sekce 4.4,
- dokumenty návštěvníka a zájmu o pozici (H2c #334, H2d #335): stránka Pracovní údaje a dokumenty, zobrazení / stažení,
- oprava: kontakty ze stánku (seznam) vidí jen zástupce firmy, ne events_administrator,
- nová sekce 8 – funkce, na které nevede navigace.

> **Položky v menu Red jsou v databázi red**, ne v kódu. Tabulky v sekci 4 jsou odvozené z kontrol rolí v šablonách
> (označené *ověřit*). Skutečný obsah menu vypíše dotaz v sekci 7.

---

## 1. Kategorie rolí

| Kategorie | Co dělá | Role |
|-----------|---------|------|
| **A. Přidělování rolí** (speciální role `*_role_grantor`) | spravuje účty a přiděluje role jiným; ostatní role dávají oprávnění ke zdrojům a akcím systému | `global_role_grantor`, `auth_role_grantor`, `events_role_grantor`, `red_role_grantor`; v režimu A6 (bez grantorů) `supervisor` a částečně `events_administrator` |
| **B. Nastavování procesů** (editace administračních dat) | připravuje data a pravidla: program, firmy, losování, rezervace, odkazy, obsah webu | `events_administrator`, `red_administrator`, `media_manager`, `supervisor` |
| **C. Vykonávání procesů** (obsluha) | pracuje během akce na stanovišti: skenuje vstupenky, vydává losy a výhry, losuje, eviduje návštěvy | `staff` (účty stanovišť), `events_administrator` (organizátor), `representative` na stánku firmy |
| **D. Obsah webu** | edituje články a stránky | `editor` (`supervisor` také) |
| **E. Účastníci** | používají web pro sebe | `visitor`, `representative` |
| **F. Technické** | provoz a údržba | `build_operator` (Build panel, e-maily) |
| **G. Systémové** (nepřidělují se) | stav přihlášení | `anonymous`, `authenticated` (kdokoli přihlášený) |

---

## 2. Role – popis

| Role | Kategorie | Popis | Kdo ji přiděluje |
|------|-----------|-------|------------------|
| `anonymous` | G | nepřihlášený návštěvník webu | – |
| `authenticated` | G | kdokoli přihlášený (bez ohledu na roli) – používá se v oprávněních komponent | – |
| `visitor` | E | návštěvník veletrhu: profil, až 5 dokumentů (životopis, dopis, další – H2c), zájem o pozice s dokumenty a doplněním (H2d), vstupenka (QR), losy, souhlas se zpracováním údajů (C1) | registrace; `events_role_grantor` (A9), `events_administrator` (A6) |
| `representative` | E, C | zástupce firmy: profil vystavovatele, pozice firmy, zájemci o pozice a jejich odeslané dokumenty (H2d), na stánku skenuje návštěvníky (B3) | `events_role_grantor` (A9), `events_administrator` (A6); přiřazení k firmě v administraci zástupců |
| `editor` | D | editace obsahu webu (red): články, stránky, menu `menu vertical` | `red_role_grantor` (A9), `supervisor` (A6) |
| `supervisor` | A (A6), B, D | správce red: úpravy celého stromu menu včetně přidání menu pod kořen (`menu supervisor`), nutná při prvním nasazení s prázdným menu; v A6 spravuje všechny účty a role | `red_role_grantor`, `auth_role_grantor`, `global_role_grantor` (A9) |
| `events_administrator` | B, C | správa dat veletrhu: program, firmy, zástupci, losování, rezervace, souhlasy, obsluha; zároveň organizátor na akci (skenování, losování) | `auth_role_grantor`, `global_role_grantor` |
| `red_administrator` | B | správa dat red: registr statických stránek (synchronizace); role nepřiděluje – role obsahu přiděluje `red_role_grantor` | `auth_role_grantor`, `global_role_grantor` |
| `media_manager` | B | odkazy s měřením, zdroje registrací, QR plakáty (F1–F3) | `auth_role_grantor`, `global_role_grantor` |
| `global_role_grantor` | A | **pseudorole** – účet z konfigurace serveru (`ConfigurationRoot.local.php`). Záložní možnost: přidělí i odebere jakoukoli roli. Obvykle jen jmenuje grantory z registrovaných účtů, pak se v konfiguraci vypne; dokud je zapnutý, web ukazuje varování | nepřiděluje se |
| `auth_role_grantor` | A | přidělování všech rolí včetně rolí grantorů, správa účtů a tabulky rolí | `global_role_grantor`, jiný `auth_role_grantor` |
| `events_role_grantor` | A | přiděluje `events_role_grantor`, `visitor`, `representative`; vidí nepotvrzené registrace | `global_role_grantor`, `auth_role_grantor`, jiný `events_role_grantor` |
| `red_role_grantor` | A | přiděluje `red_role_grantor`, `editor`, `supervisor` | `global_role_grantor`, `auth_role_grantor`, jiný `red_role_grantor` |
| `build_operator` | F | Build panel `/build` (migrace), přehled e-mailů; má ji i účet `global_build_operator` z konfigurace (ADR 003) | `global_role_grantor`, `auth_role_grantor` (ne `supervisor`) |
| `staff` | C | účet **stanoviště obsluhy** (B1): přihlášení kartičkou nebo PINem (sekce 9); druh stanoviště určuje práci | jen administrace obsluhy `auth/v1/admin/staff`, nikdy formulář rolí |

Druhy stanovišť `staff` (`StaffStationKind`): **vchod**, **infostánek** (stánek organizátora), **výdej výher**, **moderátor
losování**, **poradna**. Stánek firmy (`stanek`) obsluhuje `representative`.

---

## 3. Přidělování rolí (`RoleGrantPolicy`)

Režim **A9** = přepínač `vp.sprava-roli` zapnutý (grantoři); **A6** = vypnutý (dřívější stav).
Upřesnění Petra 17. 12. 2026 je v PR #302 (sloučeno).

| Kdo | A9 – smí přidělit a odebrat | A6 – smí přidělit |
|-----|-----------------------------|-------------------|
| `global_role_grantor` | **všechny** role (záložní možnost) kromě `global_role_grantor`, `staff` | – |
| `auth_role_grantor` | **všechny** role včetně rolí grantorů, kromě `global_role_grantor`, `staff` | – |
| `events_role_grantor` | `events_role_grantor`; data events: `visitor`, `representative` | – |
| `red_role_grantor` | `red_role_grantor`; data red: `editor`, `supervisor` | – |
| `supervisor` | – | všechny kromě `global_role_grantor`, `staff`, `build_operator` |
| `events_administrator` | – (s A9 účty nespravuje) | `visitor`, `representative` |

Pravidla:
- **Odebrat roli** = změnit roli účtu, který ji má. Platí stejná matice: grantor smí upravit jen účet, jehož současnou roli smí přidělit.
- **Vlastní roli nikdo nemění ani neodebere.** Roli grantora proto odebírá jiný grantor téže role, `auth_role_grantor` nebo `global_role_grantor`. Ten, kdo odebírá, grantorem zůstává, takže vždy zůstane aspoň jeden grantor.
- Grantor events / red nepřidělí ani neodebere cizí roli grantora, například events → `red_role_grantor`.
- `staff` přiděluje jen administrace obsluhy, nikdy formulář rolí.
- E-mail účtu mění `global_role_grantor` a `auth_role_grantor`, tabulku rolí spravují tytéž.
- Nepotvrzené registrace vidí i `events_role_grantor`, mažou je jen `global_role_grantor` a `auth_role_grantor`.

Kategorie rolí (role grantorů, role pro data events / auth / red) zatím nejsou v kódu definované jako skupiny. Matice je ve `RoleGrantPolicy` výčtem.

---

## 4. Menu a položky podle rolí

### 4.1 Menu Red (svislé menu webu, `telo/svislemenu.php`)

| Menu (služba) | Kořen v DB (`menu_root.name`) | Kdo vidí | Kdo edituje (v editačním režimu) |
|---------------|-------------------------------|----------|----------------------------------|
| `menuVertical` | `menu vertical` | všichni (anonymous, authenticated) | `editor` |
| `menuSupervisor` | `root` | `supervisor` | `supervisor` |
| `menuBlocks`, `menuTrash` | `blocks`, `trash` | editační režim red | `editor` |

Akce editora (`EditorActionComponent` – přepínač editace) vidí stejné role, které v těchto menu editují: `editor`,
`supervisor`. Menu `menuEventsAdmin`, `menuRoleGrantor`, `menuEventsRepresentative`, `menuEventsVisitor` a `menuRedAdmin`
jsou zrušená (Petr, 27. 12. 2026) – jejich stránky jsou v oblastech (4.3). Kořeny `menu events admin`, `menu role grantor`,
`menu representative`, `menu visitor`, `menu red admin` a jejich položky zůstávají v DB, dokud je supervisor
na produkci nesmaže (postup v [VYDANI.md](VYDANI.md), ostré nasazení).

### 4.2 Položky menu Red podle šablon (ověřit dotazem v sekci 7; kořeny mimo `menu vertical` a `root` už web nezobrazuje)

| Menu | Položka (šablona ve `static`) | Role v šabloně | Poznámka |
|------|-------------------------------|----------------|----------|
| `menu visitor` | Profil návštěvníka (`events/profil-navstevnika`) | visitor | v oblasti Můj profil; v menu Red po ověření smazat |
| `menu visitor` nebo `menu vertical` | Nabídka pracovních pozic (`events/nabídka pracovnich pozic`) | visitor (zájem o pozici) | pro ostatní jen prohlížení |
| `menu visitor` | odkazy Moje vstupenka, Navštívené stánky | visitor | v oblasti Můj profil a v panelu; v menu Red smazat |
| `menu representative` | Profil vystavovatele (`vp/vp-profil-vystavovatele`) | representative | v oblasti Profil vystavovatele; v menu Red po ověření smazat |
| `menu representative` | Zástupci firmy (`events/admin/admin-representative`) | representative, events_administrator | v oblasti Profil vystavovatele i v administraci („Zástupci firem“) |
| `menu representative` | Kontakty ze stánku (`events/v1/stand/contacts`) | representative | v oblasti Profil vystavovatele; v menu Red smazat |
| `menu vertical` | Nabídka pracovních pozic (`events/nabídka pracovnich pozic`), Přehled pozic (`vp/vp-prehled-pracovnich-pozic`), program (`vp/program*`), rezervace pro školy (`vp/rezervace-skol`) | všichni | **jen menu Red** – veřejné stránky webu |
| `menu events admin` | stránky převedené do administrace (sekce 4.3) | events_administrator | po ověření smazat z menu (ADR 004) |
| `menu events admin` | Údržba firem (`maintenance/edit companies`), Synchronizace (`events/synchro`) | events_administrator | převedeno do administrace (sekce Údržba, 27. 12. 2026) |
| `menu role grantor` | ADMIN CREDENTIALS, ADMIN ROLE (`auth/admin/*`) | grantoři | převedeno do administrace |
| `menu red admin` | Registr statických stránek (`red/admin/static-registry`) | red_administrator | převedeno do administrace |
| různé | testovací stránky (`events/tests/*`, `přehled pro test`, `… test`) | visitor / events_administrator | odstranit z menu (#163) |

### 4.3 Oblasti mimo menu Red (ADR 004)

Každá oblast má vlastní stránku `web/v1/{oblast}[/{stránka}]` se svislým menu, tlačítko v panelu Můj účet a přepínač.
Oprávnění plyne ze zařazení stránky do sekce; jemnější rozlišení dělá formulář a kontrolér stránky.

**Můj profil** (`web/v1/navstevnik`, přepínač `vp.profily`) – role `visitor`

| Skupina | Stránka | Obsah / adresa | Přepínač stránky |
|---------|---------|----------------|------------------|
| Profil | Pracovní údaje a dokumenty | balíček pracovních údajů, životopis, dopis a další dokumenty (`events/pracovni-udaje-navstevnika`) | – (H2e: přepínače dokumentů odebrány; u dokumentu volba „přikládat k zájmu o pozici“) |
| | Souhlas, stánky a losování | souhlas C1, navštívené stánky, losování (`events/profil-navstevnika`) | – |
| | Program a rezervace | harmonogram, rezervace (`vp/vp-profil-navstevnika`) | – |
| | Zájmy o pozice | všechny zájmy návštěvníka – komponenta zájmu s dokumenty a doplněním (`events/zajmy-navstevnika`) | – (H2e) |
| Na veletrhu | Moje vstupenka | `events/v1/ticket/page` | `vp.vstupenka` |
| | Můj kód pro losování | `events/v1/mycode/page` | `vp.losovani` |
| | Navštívené stánky | `events/v1/visitor/stands` | `vp.stanek` |

**Profil vystavovatele** (`web/v1/vystavovatel`, přepínač `vp.profily`) – role `representative`

| Skupina | Stránky |
|---------|---------|
| Firma | Profil firmy (vč. pozic a zájemců o pozice s dokumenty), Prezentace a odkazy, Adresa firmy, Kontakty firmy, Zástupci firmy |
| Pracovní pozice | Pozice firmy, Zařazení pozic (tagy) |
| Na veletrhu | Skener na stánku (`events/v1/scanner`, `vp.vstupenka`), Kontakty ze stánku (`events/v1/stand/contacts`, `vp.stanek`) |

Stránky Adresa firmy, Kontakty firmy, Pozice firmy a Zařazení pozic jsou starší formuláře bez komponent – editovatelné
vždy, bez ohledu na editační přepínač (Petr je projde, zatím zůstávají).

**Administrace** (`web/v1/administrace`, přepínač `vp.administrace`)

| Sekce | Role sekce | Skupina | Stránky |
|-------|------------|---------|---------|
| **Přidělování rolí** | 4 grantoři | Účty a role | Účty, Role; Obsluha veletrhu\* |
| **Administrace veletrhu** | events_administrator | Program | Eventy, Obsahy eventů, Typy obsahu, Odkazy eventů, Fáze odkazů, Instituce, Typy institucí |
| | | Firmy a zástupci | Firmy, Zástupci firem, Požadované vzdělání |
| | | Veletrh | Losování, Rezervace pro školy, Přehled skenů, Kontakty ze stánků, Souhlasy návštěvníků\*, Odkazy a zdroje registrací\* |
| | | Údržba | Údržba firem, Synchronizace |
| | | Testování | Záznamy testu (T3, `vp.zaznam-testu`, jen testovací doména) |
| **Administrace obsahu** | red_administrator | Statické stránky | Registr statických stránek (synchronizace statických stránek) |

\* Stránka má vlastní role převzaté z kontroléru:
- Obsluha a Souhlasy: `global_role_grantor`, `auth_role_grantor`, `events_administrator` – events_administrator proto vidí
  i sekci Přidělování rolí (jen s Obsluhou),
- Odkazy: `media_manager` – vidí sekci Administrace veletrhu jen s touto položkou.

### 4.4 Panel „Můj účet“ (A11, přepínač `vp.panel-uzivatele`)

Kolečko s iniciálami v hlavičce. Obsah podle role:

| Část panelu | Kdo | Co |
|-------------|-----|-----|
| tlačítka oblastí | role, které mají v katalogu aspoň jednu stránku | Můj profil, Profil vystavovatele, Administrace |
| tlačítko dne veletrhu | visitor (`vp.vstupenka`) | Moje vstupenka |
| | staff (`vp.obsluha`) | Obsluha (`auth/v1/staff`) |
| | representative, events_administrator (`vp.vstupenka`) | Skener vstupenek (`events/v1/scanner`) |
| editace obsahu | editor, supervisor | přepínač editace red |
| editace údajů firmy | representative | přepínač editace (events_administrator ho nemá – oprávnění komponenty jen pro representative) |
| účet | všichni přihlášení | změna jména a hesla, odhlášení |

---

## 5. Samostatné stránky (vlastní layout, ADR 002) a kudy se na ně jde

| Stránka | Adresa | Role | Kat. | Přepínač | Navigace |
|---------|--------|------|------|----------|----------|
| Losování – správa | `events/v1/lottery`, `…/:id`, `…/winners`, `…/paper` | events_administrator | B | `vp.losovani` | Administrace → Losování; detail z přehledu |
| Losování – obsluha kola, skener losů | `events/v1/lottery/:id/scanner`, `…/round/:roundId`, `…/history` | events_administrator | C | `vp.losovani` | z detailu losování; historie ze skeneru vstupenek |
| Moderátor losování, displej | `events/v1/lottery/moderator`, `…/display/:key` | staff (moderátor), events_administrator | C | `vp.losovani`, `vp.obsluha` | Obsluha (staff), detail losování; displej z moderátora |
| Skener vstupenek / stanoviště | `events/v1/scanner` | staff, events_administrator, representative | C | `vp.vstupenka` | panel (tlačítko), Obsluha, Profil vystavovatele |
| Přehled skenů, CSV | `events/v1/admin/scans` | events_administrator | B | `vp.vstupenka` | Administrace (#340), odkaz ze skeneru vstupenek |
| Kontakty ze stánků – všechny stánky | `events/v1/admin/stand-contacts` | events_administrator | B | `vp.stanek` | Administrace (#340) |
| Moje vstupenka (QR, offline) | `events/v1/ticket/page` | visitor | E | `vp.vstupenka` | panel, Můj profil |
| Můj kód pro losování | `events/v1/mycode/page` | visitor | E | `vp.losovani` | Můj profil (stránka i odkaz v obsahu) |
| Kontakty ze stánku, karta kontaktu | `events/v1/stand/contacts`, `…/contact/:id` | representative (kartu i events_administrator) | C | `vp.stanek` | Profil vystavovatele; karta po skenu, z přehledu všech stánků |
| Navštívené stánky | `events/v1/visitor/stands` | visitor | E | `vp.stanek` | Můj profil |
| Rezervace pro školy – správa | `events/v1/reservation`, `…/offer/:id` | events_administrator | B | `vp.rezervace` | Administrace |
| Rezervace – správa rezervace školou | `events/v1/reservation/manage/:token` | kdokoli s odkazem | – | `vp.rezervace` | odkaz z e-mailu |
| Odkazy a zdroje, QR plakáty | `events/v1/promo`, `…/:id`, `…/poster` | media_manager | B | `vp.odkazy`, `vp.qr-plakaty` | Administrace |
| Souhlas se zpracováním údajů | `auth/v1/consent`, `…/revoke` | visitor | E | `vp.souhlasy` | Můj profil (Souhlas, stánky a losování), odkazy z losování a stánku, po přihlášení |
| Souhlasy – správa | `auth/v1/admin/consents` | grantoři (global, auth), events_administrator | B | `vp.souhlasy` | Administrace |
| Obsluha – správa stanovišť a kartiček | `auth/v1/admin/staff`, `auth/v1/staff/card/:token` | global_role_grantor, auth_role_grantor, events_administrator | A | `vp.obsluha` | Administrace |
| Stanoviště obsluhy (domů) | `auth/v1/staff` | staff | C | `vp.obsluha` | panel, po přihlášení kartičkou |
| Dokument – zobrazit / stáhnout | `events/v1/visitorprofile/:login/document/:id/file`, `events/v1/job/:job/jobrequest/:login/document/:id/file` | vlastník, zástupce firmy (jen odeslané), events_administrator | E | – (H2e) | tlačítka u dokumentu |
| QR na monitor | `auth/v1/qrimage/:qr` | kdokoli | – | `vp.qr-monitor` | cíl tištěného QR; v promo kitu |
| Build panel, e-maily | `/build` | build_operator | F | – | jen přímá adresa – záměrně (Petr, 25. 12.) |

Cíle z e-mailů a QR (`auth/v1/loginlink/:token`, `auth/v1/setpassword/:token`, `events/v1/r/:code`, `events/v1/scan/:code`,
`reservation/manage/:token`) navigaci nepotřebují.

---

## 6. Kde jsou oprávnění v kódu

| Co | Kde |
|----|-----|
| výčet rolí | `src/Access/Enum/RoleEnum.php` |
| kdo komu přiděluje roli (A6/A9) | `src/Module/Auth/Service/RoleGrantPolicy.php` |
| kdo vidí které menu Red | `getComponentPermissions()` v `src/Module/Red/Component/View/Menu/MenuComponent{Red,Supervisor}.php`; akce editora `src/Module/Red/Component/View/Manage/EditorActionComponent.php` |
| kořeny menu Red | `app/Site/NajdiSi/ConfigurationWeb.php` (`menu.services`) |
| položky menu Red | databáze red (`menu_root`, `hierarchy`, `menu_item`), šablony položek v registru statických stránek |
| kdo vidí kterou oblast a stránku (Můj profil, Profil vystavovatele, Administrace) | `app/Site/NajdiSi/ConfigurationAdmin.php` (oblasti, sekce, stránky), vyhodnocení `src/Application/Admin/AdminCatalog.php` |
| panel Můj účet | `local/site/common/templates/layout/status/panel/logout.php` |
| samostatné stránky | konstanty `ADMIN_ROLES` / `STAFF_ROLES` v kontrolérech (Lottery, Reservation, Promo, StaffAdmin), `ScanActor` |
| zobrazení / editace komponent | `getComponentPermissions()` komponent + `isDataEditable()` ViewModelů |
| zápis dat | kontroléry před zápisem (např. `hasReprePermission`) |
| šablony ve `static` | vlastní kontrola role na začátku šablony |

---

## 7. Dotaz: skutečné položky menu Red podle kořenů

Běží na MySQL i MariaDB. Vypíše položky pod kořeny menu, odsazené podle úrovně. Jazyk upravte podle webu.

```sql
SELECT r.name AS menu,
       (SELECT COUNT(*) FROM hierarchy p
         WHERE p.left_node < h.left_node AND p.right_node > h.right_node
           AND p.left_node >= root.left_node) AS uroven,
       mi.id AS menu_item_id,
       mi.title,
       mi.api_module_fk AS modul,
       mi.api_generator_fk AS generator,
       mi.active
FROM menu_root r
JOIN hierarchy root ON root.uid = r.uid_fk
JOIN hierarchy h ON h.left_node > root.left_node AND h.right_node < root.right_node
JOIN menu_item mi ON mi.uid_fk = h.uid AND mi.lang_code_fk = 'cs'
WHERE r.name IN ('menu vertical', 'root', 'menu events admin', 'menu role grantor',
                 'menu representative', 'menu visitor', 'menu red admin')
ORDER BY r.name, h.left_node;
```

Šablonu statické položky (`static`) podle `menu_item_id` ukáže Registr statických stránek (administrace, sekce
Administrace obsahu).

---

## 8. Funkce, na které v `master-vp` nevede navigace (stav 26. 12. 2026)

Navigace = katalog oblastí (4.3), panel Můj účet (4.4), odkaz na jiné stránce v kódu. Menu Red se počítá zvlášť –
položky jsou v databázi, kód o nich neví.

| Funkce | Role | Kudy se dnes jde | Rozhodnutí Petra 25. 12. 2026 |
|--------|------|------------------|------------------------------|
| **Build panel, přehled e-mailů** (`/build`) | build_operator | jen přímá adresa | nechat záměrně skryté |
| **Přehled skenů** (`events/v1/admin/scans`) | events_administrator | odkaz ze skeneru vstupenek | přidáno do Administrace → Veletrh (#340) |
| **Kontakty ze stánku – seznam** | events_administrator | – | nová stránka Kontakty ze stánků (všechny stánky, filtr podle firmy) v Administraci → Veletrh (#340) |
| **Moje zájmy o pozice** (H2d: doplnění a odeslání dokumentů) | visitor | stránka pozice v Nabídce pracovních pozic (menu Red) | stránka Zájmy o pozice v Můj profil (#340) |
| **Veřejné stránky** – Nabídka pracovních pozic, Přehled pozic, program (`vp.program`), rezervace pro školy (formulář) | všichni | jen menu Red (`menu vertical`, DB) | v pořádku – obsah webu; ověřit dotazem v sekci 7 |
| **Údržba firem, Synchronizace** | events_administrator | jen menu Red (`menu events admin`, DB) | Administrace → Údržba (27. 12. 2026, menu events admin zrušeno) |

Od #340 vede navigace z kódu na všechny funkce kromě Build panelu (záměrně) a stránek, které jsou jen v menu Red.

Oproti 17. 12. 2026 jsou navigací dostupné (dříve jen menu Red nebo přímá adresa): Moje vstupenka (Můj profil, panel),
Můj kód pro losování a Navštívené stánky (Můj profil), Skener vstupenek (panel), Skener na stánku a Kontakty ze stánku (Profil vystavovatele),
Obsluha (panel pro staff), dokumenty návštěvníka (Můj profil → Pracovní údaje a dokumenty).

Menu `menu visitor`, `menu representative`, `menu events admin`, `menu role grantor` a `menu red admin` web od 27. 12. 2026 nezobrazuje;
položky v DB smaže supervisor na produkci (VYDANI.md).
Testovací stránky (`events/tests/*`) v menu Red – #163.

---

## 9. Obsluha veletrhu – přihlášení kartičkou a PINem (B1)

Stav kódu 27. 12. 2026 (`StaffControler`, `StaffAdminControler`, šablony `Pages/Staff/*`). Rozhodnutí Petra 27. 12. 2026:
kartička i PIN zůstávají, jak jsou – kód kartičky i PIN jsou v DB jen jako hash.

### 9.1 Jak se s přihlášením počítá v provozu (Petr)

- **Kartička je hlavní způsob.** Každý člen týmu, který je naplánovaný jako obsluha stanoviště, dostane papírovou
  přihlašovací kartičku s QR kódem svého stanoviště. Před zahájením akce se proto musí vytisknout dostatečný počet
  kartiček pro jednotlivá stanoviště. Kartičky na místě konání rozdá osoba odpovědná za vedení týmu obsluhy.
- **PIN je nouzová varianta** pro stanoviště, kde z libovolného důvodu nikdo není, a na místě tedy fyzicky není ani
  kartička. Nepřítomnou obsluhu pak může zastoupit osoba z „jádra“ týmu organizátora (ne dočasní pomocníci, brigádníci)
  se svým předem přiděleným PINem.

**Tisk kartiček:** stejná kartička platí na libovolném počtu telefonů, ale vytisknout se dá jen při vydání. Vydání nové
kartičky stanoviště zruší všechny dosavadní kartičky tohoto stanoviště (kód je v DB jen jako hash, znovu ho zobrazit
nejde). Potřebný počet kopií se proto tiskne najednou ze stránky, která se zobrazí po vydání: volba „Počet kartiček na
stránce A4“ (1 až 10, vizitky 85 × 55 mm bez mezer s řezovými značkami, každé stanoviště na vlastní stránce), pak Tisknout
nebo Stáhnout PDF; tisk ve skutečné velikosti (100 %). PDF skládá prohlížeč stejně jako anketní lístky (`pdf-sheet.js`). Datum vydání platné kartičky je v administraci u stanoviště.

### 9.2 Přihlášení kartičkou

1. Kartička je vizitka s QR kódem. V QR je adresa webu s kódem kartičky (`…/auth/v1/staff/card/<kód>`).
2. Obsluha nespouští prohlížeč a nezadává URL – naskenuje QR fotoaparátem telefonu a otevře nabídnutý odkaz.
3. Otevře se stránka s názvem a druhem stanoviště a jedním tlačítkem **„Přihlásit na stanoviště“**. Samotné otevření
   odkazu nic nepřihlásí (aby se nepřihlásil např. náhled odkazu v aplikaci, která QR naskenovala) – přihlásí až tlačítko.
4. Po přihlášení stránka **Obsluha veletrhu** s názvem stanoviště:
   - **volba jména** z rozbalovacího seznamu všech aktivních jmen obsluhy – bez PINu. Je nepovinná: bez jména se ukáže
     upozornění „ať víme, kdo skenoval“. Jméno jde kdykoli změnit, takže si telefon může předat další člověk,
   - tlačítko **Skener** (stanoviště moderátora: **Losování**),
   - **Odhlásit**.
5. Kartička platí od vydání do vydání nové kartičky téhož stanoviště nebo do zneplatnění stanoviště. Jde použít
   opakovaně a na více telefonech najednou.

### 9.3 Přihlášení PINem (bez kartičky)

1. Obsluha otevře v prohlížeči adresu `…/auth/v1/staff`. Nepřihlášený uživatel na ni na webu nemá odkaz (tlačítko
   „Obsluha“ v panelu vidí až přihlášená obsluha) – adresu musí znát.
2. Stránka nejdřív nabídne naskenovat kartičku, pod tím formulář:
   - **Jméno** – jen aktivní jména, která mají nastavený PIN,
   - **PIN** – 4 číslice,
   - **Stanoviště** – všechna aktivní stanoviště.
3. Po správném PINu je obsluha přihlášená na zvolené stanoviště rovnou pod svým jménem. Dál stejně jako po kartičce.
4. PIN přihlásí na **libovolné** aktivní stanoviště, ne jen na jedno určené – proto ho dostávají jen lidé z jádra týmu.
5. Ochrana proti hádání: prvních 5 chybných pokusů bez omezení, pak se jméno zablokuje na 30 s a doba se zdvojnásobuje
   až do 15 minut. Správný PIN nebo nové nastavení PINu počítadlo vynuluje.
6. Když žádné jméno nemá PIN nebo neexistuje aktivní stanoviště, formulář se neukáže – místo něj výzva obrátit se na
   organizátora.

### 9.4 Administrace obsluhy (`auth/v1/admin/staff`)

Smí `global_role_grantor`, `auth_role_grantor`, `events_administrator` (Administrace → Přidělování rolí → Obsluha veletrhu).

- **Stanoviště:** založení (název, druh), přejmenování, zneplatnění / aktivace, **Nová kartička** (zruší dosavadní
  kartičku stanoviště a otevře stránku k tisku), **Nová sada kartiček** všech aktivních stanovišť. U platné kartičky je
  datum a čas vydání.
- **Jména obsluhy:** založení, přejmenování, zneplatnění / aktivace, **nastavení PINu**. PIN zadává administrátor sám
  a uloží se jen jako hash – zná ho jen ve chvíli zadání, později ho nikde neuvidí. PIN se členům týmu sděluje ústně
  nebo e-mailem; zapomenutý PIN se nastaví znovu.

