# Vydání VP – kontrolní seznam

Postup prvního (a dalších) vydání změn Veletrhu práce do produkce – site NajdiSi na hostingu. Issue #168.
Termín 1. vydání: nejdříve **4.–6. 12. 2026** (Petr, 26. 11.). Seznam připravil agent 28. 11. 2026, doplněno podle Petra
28. 11.; aktualizováno 10. a 11. 12. 2026 (migrace B1, I0, I0b, Z1b, pes-model 8.29, přepínače); body **[ověřit]** vycházejí z kódu.

**1. vydání = testovací nasazení na produkčním serveru** (Petr, 28. 11.): jiná subdoména, **tři nové databáze**
(auth, red, events) s kopií aktuálních produkčních dat. Produkční struktura odpovídá baseline 2025 a nemá žurnál
`schema_migrations` – migrace začínají akcí „Baseline 2025“ v `/build` přímo na serveru (krok 6). Migrace prošly
při testech A1–G0 mnohokrát, zkouška v Dockeru se nedělá (Petr, 30. 11.). Stávající produkce se nemění.

Nasazení: kód kopírováním přes **FTP**; `vendor/` se aktualizuje lokálně (NetBeans, Composer) a kopíruje také přes FTP.
Hosting má PHP 8.4, `pdo_sqlite`, `intl` a zapisovatelné `Logs/` a `sqlite/` (používá je už původní kód).

Zásady:
- Nová funkce = přepínač (`app/Site/NajdiSi/ConfigurationFeatures.php`, `vp.*`). Návrat funkce = vypnout přepínač.
- Migrace jsou jen dopředné. Návrat schématu = obnovení zálohy DB.
- Na produkčním serveru web **nefunguje, dokud neproběhnou migrace**: `MigrationDriftMiddleware` (stack `/web` a `/`)
  při čekající migraci nebo chybějícím žurnálu na produkčním hostingu (`PES_RUNNING_ON_PRODUCTION_HOST`) vyhodí výjimku.
  Build panel `/build` tuto kontrolu nemá a od ADR 003 nepotřebuje funkční web: na produkčním serveru se přihlašuje
  **účet `global_build_operator` z konfigurace přes HTTP Basic auth** (bez DB), případně uživatel webu s rolí
  `build_operator`. Supervisor k `/build` přístup nemá.
- Na produkčním serveru (i na testovací subdoméně) Build panel nenabízí ničivé akce (`dropdb`, `droptables`, `dropusers`,
  `import`, `make`, `convert` – 403). Data nových databází se nahrávají dumpem, ne z Build panelu.
  Odesílání e-mailů lze ověřit na `/authmail` (testovací e-mail, přihlášení stejné jako `/build`).
  Kampaně jsou na `/sendmail` (stejný operátorský přístup, bez supervisora).

## 1. Podmínka zahájení

- [ ] Na testovací subdoméně (po krocích 3–6) projde proces registrace → profil návštěvníka (životopis) → zájem o pozici
      → přiřazení zástupce → profil zástupce, úprava firmy a pozic → přehled zájemců (scénář P1; #177). Test P1 v Dockeru
      je odložený do přepracování komponent (Petr, 9. 12. 2026; protokol 2. průchodu `testy/protokoly/2026-12-09-P1-…`).
- [ ] Žádná otevřená chyba s dopadem na tento proces (issues se štítkem `bug`, milník VP úpravy).
      Stav 10. 12.: #257 (UI nálezy P1 – neblokuje, řeší se po testu na serveru); synchronizace loginu auth → events
      (Z1b sloučen 10. 12.) a stránka Přehled všech pozic se ověří testem P1 na serveru.
- [ ] `master-vp`: všechny PR pro vydání sloučené, CI zelené.

## 2. Rozsah – přepínače v 1. vydání (rozhodne Petr)

Kód se nasazuje celý (`master-vp`), funkce se zapínají přepínači. Rozhodnuto (Petr, 28. 11.) – po rozběhnutí zapne Petr další:

| Přepínač | Balík | Návrh | Pozn. |
|---|---|---|---|
| `vp.profil-dokumenty` | #180 | **zapnout** | životopis a dopis v profilu – součást procesu návštěvník → firma; od H2e (#336) přepínač není, dokumenty jsou vždy zapnuté |
| `vp.zajem-email` | #173 | **zapnout** | e-mail zástupcům a potvrzení návštěvníkovi při zájmu o pozici |
| `vp.registrace-emailem` | A1 | vypnuto | zapne Petr později, až 1. vydání poběží |
| `vp.prihlaseni-odkazem` | A2 | vypnuto | dtto |
| `vp.osobni-jmeno` | A8 | vypnuto | dtto |
| `vp.zakladani-uctu`, `vp.uklid-registraci`, `vp.sprava-roli` | A6, A3, A9 | vypnuto | dtto |
| `vp.odkazy` | F1, F2 | vypnuto | dtto |
| `vp.program` | G0 | vypnuto | #151, architektura administrace #170 |
| `vp.rezervace` | R1 | vypnuto | texty souhlasů #140 nejdříve ~10. 12. |
| `vp.qr-plakaty` | F3 | vypnuto | |
| `vp.losovani` | D1, D1c | vypnuto | realistická anketa a tisk lístků začátkem ledna (#169) |
| `vp.firmy-rocniky` | I0 | vypnuto | převzetí údajů zástupci – zapnout nejpozději začátkem ledna (I0, rozhodne Petr) |
| `vp.prezentacni-nazev` | I0b | vypnuto | pole ve formuláři; zobrazení názvu pro prezentaci platí vždy |
| `vp.obsluha`, `vp.vstupenka` | B1 | vypnuto | obsluha, kartičky, Moje vstupenka, skener; nasazení do 12. 1. 2027 |
| `vp.qr-monitor` | B1 doplněk | vypnuto | QR na registraci pro monitor (`auth/v1/qrimage/register`); vypnuto = stránka 2026 |
| `vp.zustat-prihlasen` | A10 | vypnuto | Zůstat přihlášen (návštěvníci, zástupci); platnost nejdéle do 28. 1. 2027 |
| `vp.souhlasy` | C1 | vypnuto | souhlas návštěvníka, odvolání a smazání; publikování 1. verze cca 10. 1. 2027 (texty provizorní) |
| `vp.losovani` = losování návštěvníků; `vp.hra-stanku` | D2 | vypnuto | hra stánků: losy do hry za návštěvy stánků, kola „hra stánků“ (s `vp.losovani` a `vp.stanek`); před zapnutím migrace `20261230000001_d2_round_kind` |
| `vp.zaznam-testu` | T3 | **vždy vypnuto** | záznam průchodu testu (simulace veletrhu) – jen testovací doména, na produkci nikdy |
| `vp.menu-zavrit-po-vyberu` | M1 (#378) | vypnuto | mobilní menu (hamburger) se zavře po výběru položky bez potomků; zapne Petr po ověření |

Bez přepínače se s vydáním změní i opravy chyb (např. #171 kdo vidí zájemce, #188 přiřazení zástupce, #190 návrat
po odeslání formuláře) – viz seznam sloučených PR v `master-vp` od posledního vydání.

## 3. Příprava (den předem)

- [ ] **Subdoména** na produkčním serveru, kořen webu = nová složka (ne složka produkce).
- [ ] **Tři nové databáze** (auth, red, events) a účty k nim. Obsah = kopie aktuální produkce:
      `mysqldump --single-transaction --default-character-set=utf8mb4`, import vždy s `--default-character-set=utf8mb4`.
- [ ] **Konfigurace pro subdoménu** – na serveru je `PES_RUNNING_ON_PRODUCTION_HOST` = true, takže `Configuration*.php`
      použijí **produkční jména DB a účty**. Pro subdoménu je přepsat na nové DB (`ConfigurationAuth`, `ConfigurationRed`,
      `ConfigurationEvents`, `ConfigurationBuild` – připojení i účet pro `/build`). **Nesmí zůstat napojení na produkční DB**,
      jinak by migrace proběhly na produkci.
- [ ] Do nové složky zkopírovat i soubory webu z produkce (uploady, `sqlite/` – static registry) – jinak chybí obrázky,
      dokumenty a záznamy statických stránek.
- [ ] Přes FTP musí přijít i `migrations/` a `docker/migrations/baseline/2025/*.sql` – „Baseline 2025“ před založením
      žurnálu porovná strukturu DB s těmito dumpy (`BaselineStructureGate`).
- [ ] `vendor/` aktuální podle `composer.lock` z `master-vp` (NetBeans → Composer install, bez dev balíků).
      Kontrola: `vendor/composer/installed.json` má `pes/pes-model` **v8.29.0** (transakce jen pro toho, kdo ji otevřel –
      potřebuje B1 vydání kartičky; registrace od #255 funguje s 8.27 i 8.29). `master` má zatím v lock 8.27.2 –
      po sloučení `master-vp` → `master` (krok 5) 8.29.0.
- [ ] **Nasazovací větev:** sloučení `master` → `published_najdisi` (krok 5) zkusit lokálně a zapsat konflikty.
      Produkční hodnoty, které se nesmí přepsat (Z13 #69): `.htaccess` (`RewriteBase "/"`, Expires),
      `app/Site/active-site.php`, `mail.paramsname` (`najdisi`), base path, přístupy k DB.
      Pozn.: v `published_najdisi` je teď `active-site.php` = `OtevreneAteliery` – **[ověřit]**, zda je to záměr.
- [ ] **Účet `global_build_operator`** (ADR 003): `php scripts/global-account-hash.php` → hash do
      `app/Site/NajdiSi/ConfigurationRoot.local.php`, sekce `buildOperator`, `'enabled' => true`, `'valid' => 'hh:mm'`
      (vzor `ConfigurationRoot.local.php.example`; soubor jen na serveru, ne do gitu). Platnost běží od nahrání souboru –
      nahrát až v den vydání, s rezervou na migrace.
- [ ] **Sdílené tajemství `authSync`** (Z1b, #249): `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` → hodnota do
      `app/Site/NajdiSi/ConfigurationRoot.local.php`, sekce `authSync`, `'secret' => '…'`. Bez něj auth na produkci odmítne
      `auth/v1/validuser` a `auth/v1/synchro` – uživatelé zůstanou přihlášení, ale účty se do events nesynchronizují
      (upozornění na webu, chyba v logu). Stejný soubor slouží auth i events, hodnota se nikde jinde nezapisuje.
      Totéž tajemství používá C1 pro volání auth → events (`events/v1/consent/sync` – zrcadlo souhlasu, e-mail s údaji,
      smazání); bez něj events na produkci volání odmítne a odvolání / smazání údajů v events neproběhne.
- [ ] **Dlouhá session na den veletrhu** (A10, volitelně): `app.session.lifetime`, `gcMaxLifetime` (návrh 43200) a
      `savePath` v `ConfigurationWeb.php` – jen na dobu veletrhu; po veletrhu vrátit 0. Složka session nesmí jít stáhnout (#271, Z16 #220).
- [ ] `.htaccess` obsahuje `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]` (předání Basic auth do PHP) –
      při slučování produkčního `.htaccess` zachovat.
- [ ] E-maily na testovací kopii: zapnout `app/Site/NajdiSi/ConfigurationMail.local.php` (výchozí režim `capture`,
      prohlížeč `/authmail/schranky`; testerům lze dát účet `testerLoginName` / `testerPasswordHash`).
      Přepínač nezávisí na `PES_RUNNING_ON_PRODUCTION_HOST`.
      Před kontrolou klienta přepnout na `rewrite-c` nebo `rewrite-b` a `mail.paramsname` na SMTP hostingu.
      Na produkční složce webu musí testovací režim zůstat vypnutý (soubor chybí nebo `'enabled' => false`).

## 4. Záloha (v den vydání, před čímkoli)

- [ ] DB red (NajdiSi), auth, events: `mysqldump --single-transaction --default-character-set=utf8mb4 <db> > <db>-YYYYMMDD.sql`.
      Při testovacím nasazení: dumpy produkce, ze kterých vznikla kopie (krok 3) – slouží i jako záloha nových DB před migracemi.
- [ ] Soubory: kód webu, složka souborů (uploady), `sqlite/` (static registry), lokální konfigurace mimo git
      (např. `ConfigurationRoot.local.php`).
- [ ] Zálohy uložit mimo web i mimo repo (obsahují osobní údaje), zkontrolovat velikost a že soubor jde otevřít.

## 5. Sloučení a nasazení kódu

- [ ] PR `master-vp` → `master` (slučuje Petr).
- [ ] `master` → `published_najdisi`: produkční hodnoty z kroku 3 zachovat; po sloučení
      `git diff origin/master published_najdisi` = jen produkční hodnoty.
- [ ] Přepínače podle kroku 2 – v `published_najdisi` (zatím jsou v `master` vypnuté).
- [ ] Nasadit kód přes deploy tool (`php scripts/deploy.php --profile=…`, viz [DEPLOY.md](DEPLOY.md); u testovacího nasazení do složky subdomény), `vendor/` podle kroku 3 (nástroj nahrává celý `vendor/`).

## 6. Migrace

Ihned po nasazení kódu:

- [ ] Otevřít `https://<subdoména>/build` → prohlížeč se zeptá na jméno a heslo → `global_build_operator` a heslo
      z kroku 3 (HTTP Basic auth). Bez dotazu na heslo / stále 401: hlavička Authorization nedorazila do PHP – zkontrolovat
      řádek v `.htaccess` (krok 3).
- [ ] Stav: žurnál chybí. Pro red, auth, events **„Baseline 2025“** – porovná strukturu s `docker/migrations/baseline/2025/`
      a založí `schema_migrations`. Hlášení rozdílu struktury = zastavit (kopie neodpovídá baseline).
- [ ] **Spusť migrace** (tabulka níže).
- [ ] Účet `global_build_operator` vypnout (`'enabled' => false`), pokud se už nebude migrovat. Pro další zásahy lze
      roli `build_operator` přidělit uživateli z DB (global_role_grantor / auth_role_grantor, přepínač `vp.sprava-roli`).

Čekající migrace po baseline 2025 (všechny s rokem 2026):

| DB | Migrace | Pozn. |
|---|---|---|
| red | `20260101000013_drop_and_create_new_static`, `…14_insert_into_static_from_menu_item`, `…15_alter_menu_item_pretty_uri`, `…16_repair_menu_root_names`, `…17_drop_pomocne_tabulky` | static stránky, menu |
| auth | `20261102000001_login_token`, `20261106000001_login_profile`, `20261106000002_registration_confirmed`, `20261110000001_role_grantors`, `20261110000002_login_profile_origin_throttle`, `20261124000001_f1_media_manager`, `20261124000002_f1_registration_source`, `20261130000001_build_operator_role` | A1, A2, A8, A9, F1, ADR 003 |
| auth | `20261207000001_b1_staff` | B1 – obsluha (stanoviště, kartičky); funkce vypnutá |
| auth | `20261211000001_c1_consent` | C1 – evidence souhlasů, naplánované smazání; funkce vypnutá |
| events | `20260104000003_alter_login_pro_synchro` | Z4 |
| events | `20261116000001_d1_create_lottery`, `20261116000002_d1c_lottery_paper` | nové tabulky, funkce vypnutá |
| events | `20261117000001_g0_reset_event_data` | **nevratné: smaže stará data programu** (enroll, event, event_content z 2021–22) – rozhodl Petr 17. 11. |
| events | `20261122000001_r1_school_reservation`, `20261124000001_f1_network_channel`, `20261124000002_f1_promo_link`, `20261125000001_f3_promo_qr_svg` | |
| events | `20261204000001_i0_company_year` | I0 – firmy po ročnících, IČ |
| events | `20261207000002_b1_visitor_scan`, `20261207000003_b1_visitor_scan_paper` | B1 – evidence skenů; funkce vypnutá |
| events | `20261209000001_i0b_company_presented_name` | I0b – název pro prezentaci |
| events | `20261209000002_z1b_login_auth_role` | Z1b – role z auth v `events.login` |
| events | `20261211000001_c1_visitor_consent_event` | C1 – odeslání údajů firmě, zrcadlo souhlasu; funkce vypnutá |

- [ ] Po migracích Stav = nic nečeká; web se načte (bez chyby „Migration drift“).
- [ ] Jednorázově IČ vystavovatelů a úprava firem (#247, SQL `2026-12-09-ic-prvni-naplneni.sql` předané Petrovi) – na nové
      events DB po migracích (potřebuje `i0_company_year` a `i0b`); kontrolní SELECT na konci skriptu.
- [ ] Chyba migrace: nespouštět další, zapsat hlášku; DDL dělá implicitní commit – podle `docs/vp/MIGRACE.md`
      dokončit opravou, nebo obnovit zálohu DB (krok 8).

## 7. Ověření po nasazení

S testovacími účty na skutečné adresy (produkční SMTP):
- [ ] Úvodní stránka, menu, statické stránky (events) se otevřou; v `Logs/App` žádné nové chyby.
- [ ] Registrace návštěvníka → e-mail s potvrzením přijde → potvrzení → přihlášení.
- [ ] Zapomenuté heslo / přihlašovací odkaz (podle přepínačů) – e-mail přijde.
- [ ] Profil návštěvníka: uložit údaje, nahrát životopis (od H2e bez přepínače).
- [ ] Events admin: přiřadit zástupce k firmě → e-mail „registrace dokončena“ přijde (#188). Nově registrovaný zástupce,
      který se ještě nepřihlásil, je v nabídce (Z1b – synchronizace při otevření administrace).
- [ ] Zástupce: profil firmy, úprava údajů firmy a pozice, zveřejnění.
- [ ] Návštěvník: zájem o pozici → e-mail zástupci (s přílohami) a potvrzení návštěvníkovi (`vp.zajem-email`);
      zástupce vidí zájemce, jiný zástupce ne (#171).
- [ ] HTTPS bez varování; absolutní odkazy v e-mailech vedou na produkční adresu.
- [ ] `Logs/Mail` bez chyb odeslání.
- [ ] Celý proces podrobně: scénář [P1](testy/P1-test-zajem-o-pozici.md) (jen server; P1 v Dockeru odložen).
- [ ] Testovací účty a data po ověření smazat nebo označit.

## 8. Návrat

- Chyba jedné funkce → vypnout její přepínač v `published_najdisi`, nasadit.
- Chyba po migracích nebo celého vydání → obnovit zálohu DB (krok 4) **a** předchozí kód (předchozí commit
  `published_najdisi`); kód a schéma vracet vždy spolu (drift check).
- Zapsat, co se stalo, do #168.

## 9. Po vydání

- [ ] Do #168: datum, commit `published_najdisi`, zapnuté přepínače, proběhlé migrace, výsledek ověření.
- [ ] Aktualizovat stav žurnálů v `docs/vp/MIGRACE.md`.
- [ ] Nálezy z ověření → issues.

## 10. Ostré nasazení na produkci (leden 2027)

Doplněno 27. 12. 2026 podle Petra. Hosting dovolí založit libovolný počet databází, **jména DB ale generuje sám** –
každá nově založená DB má nové jméno a konfigurace (`ConfigurationAuth`, `ConfigurationRed`, `ConfigurationEvents`,
`ConfigurationBuild`) se musí přepsat na nová jména a účty. Baseline = dump struktury a dat z aktuální produkce
(ze zálohy), který se importuje do nových DB; „Baseline 2025“ v `/build` pak založí žurnál a migrace doplní změny.

Předpoklad: přepínače `vp.administrace`, `vp.profily` a `vp.sprava-roli` zapnuté – menu Red pro administraci,
návštěvníka a vystavovatele je zrušené (27. 12. 2026), stránky jsou jen v oblastech Administrace, Můj profil
a Profil vystavovatele.

### Varianta 2 – nové DB vedle starých, nový web na subdoméně (doporučeno)

Návrat je jen znovuspuštění starého webu; staré DB ani starý kód se nemění.

- Odstavit web (údržbová stránka nebo vypnutí webu na hostingu) – od zálohy se nesmí měnit data.
- Nasadit nový kód na subdoménu produkční domény (nová složka, kroky 3 a 5), s produkčními soubory (uploady, `sqlite/`).
- Zálohovat DB auth, red, events (krok 4).
- Vygenerovat baseline ze zálohy (dump s `--default-character-set=utf8mb4`).
- Založit tři nové DB (staré nemazat), zapsat jejich vygenerovaná jména a účty do konfigurace nového webu
  (jen subdoména; starý web zůstává na starých DB).
- Importovat baseline do nových DB.
- Pokračovat společnými kroky níže; po ověření přepnout produkční doménu na novou složku (nastavení hostingu).
- **Neúspěch:** znovu spustit starý web (stará složka, staré DB). Nové DB a subdoménu lze smazat později.

### Varianta 1 – smazání starých DB a založení nových

- Odstavit web.
- Zálohovat DB auth, red, events (krok 4) – a ověřit, že záloha jde otevřít: po smazání DB je jediná kopie dat.
- Vygenerovat baseline ze zálohy.
- Smazat staré DB, založit nové; nová jména a účty zapsat do konfigurace nového kódu.
- Importovat baseline do nových DB.
- Nahrát nový kód (krok 5) a pokračovat společnými kroky níže.
- **Neúspěch:** znovu založit DB, obnovit je ze zálohy, nahrát staré skripty (předchozí commit `published_najdisi`)
  a spustit starý web. Pozor: znovu založené DB dostanou opět nová jména – i ve staré konfiguraci je nutné jména
  přepsat (starý kód se staršími jmény by se nepřipojil). Proto je varianta 2 bezpečnější.

### Společné kroky po nasazení kódu

- Zapnout `global_build_operator` (`ConfigurationRoot.local.php`, sekce `buildOperator`, krok 3).
- `/build`: pro red, auth, events „Baseline 2025“, pak **Spusť migrace** – všechny čekající (krok 6); Stav = nic nečeká.
- Zapnout `global_role_grantor` (`ConfigurationRoot.local.php`, sekce `roleGrantor`) a přidělit výchozí role skutečným
  osobám – nejméně `auth_role_grantor`, `red_administrator`, `events_administrator`, `supervisor`, případně
  `events_role_grantor`, `red_role_grantor`, `build_operator`.
- Vypnout obě globální role (`'enabled' => false`, nebo soubor nahrát bez nich). Web s aktivní globální rolí ukazuje varování.
- Výchozí skupině skutečných osob přidělit role v Administraci:
  - `red_role_grantor` – role `editor` a `supervisor` (Přidělování rolí → Účty; `red_administrator` role nepřiděluje),
  - `events_role_grantor` – role `visitor` a `representative` (`events_administrator` role nepřiděluje, A9),
  - `auth_role_grantor` – ostatní role a role grantorů (Přidělování rolí → Účty).
- Úklid zrušených menu v DB red (supervisor, editační režim):
  - nejdřív dotazem z [PREHLED-ROLI-MENU-STRANEK.md](PREHLED-ROLI-MENU-STRANEK.md) (sekce 7) vypsat položky kořenů
    `menu events admin`, `menu role grantor`, `menu representative`, `menu visitor`, `menu red admin`;
    položku, která má zůstat na webu (např. Nabídka pracovních pozic, pokud je jen v `menu visitor`),
    přesunout do `menu vertical`,
  - v menu supervisora (strom `root`) přesunout položky těchto kořenů do koše a v koši je smazat;
    samotné kořeny v `menu_root` mohou zůstat – web je nepoužívá,
  - jednorázový SQL skript se nepoužívá: strom je nested set (`hierarchy.left_node/right_node`), ruční mazání by ho
    snadno rozbilo; editační režim přečísluje strom sám.
- Ověření podle kroku 7 a zápis do #168 (krok 9).
