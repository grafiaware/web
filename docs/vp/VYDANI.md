# Vydání VP – kontrolní seznam

Postup prvního (a dalších) vydání změn Veletrhu práce do produkce – site NajdiSi na hostingu. Issue #168.
Termín 1. vydání: nejdříve **4.–6. 12. 2026** (Petr, 26. 11.). Seznam připravil agent 28. 11. 2026; body označené
**[ověřit]** vycházejí z kódu, ne z hostingu – potvrdí nebo doplní Petr.

Zásady:
- Nová funkce = přepínač (`app/Site/NajdiSi/ConfigurationFeatures.php`, `vp.*`). Návrat funkce = vypnout přepínač.
- Migrace jsou jen dopředné. Návrat schématu = obnovení zálohy DB.
- Na produkci web **nefunguje, dokud neproběhnou migrace**: `MigrationDriftMiddleware` (stack `/web` a `/`) při
  neproběhlé migraci na produkčním hostingu (`PES_RUNNING_ON_PRODUCTION_HOST`) vyhodí výjimku. Build panel `/build`
  tuto kontrolu nemá. Okno mezi nasazením kódu a migracemi proto držet co nejkratší (krok 5–6).

## 1. Podmínka zahájení

- [ ] V Dockeru projde proces registrace → profil návštěvníka (životopis) → zájem o pozici → přiřazení zástupce
      → profil zástupce, úprava firmy a pozic → přehled zájemců (scénář P1; #177).
- [ ] Žádná otevřená chyba s dopadem na tento proces (issues se štítkem `bug`, milník VP úpravy).
- [ ] `master-vp`: všechny PR pro vydání sloučené, CI zelené.

## 2. Rozsah – přepínače v 1. vydání (rozhodne Petr)

Kód se nasazuje celý (`master-vp`), funkce se zapínají přepínači. Návrh podle #168:

| Přepínač | Balík | Návrh | Pozn. |
|---|---|---|---|
| `vp.profil-dokumenty` | #180 | zapnout | životopis a dopis v profilu – součást procesu návštěvník → firma |
| `vp.zajem-email` | #173 | zapnout | e-mail zástupcům a potvrzení návštěvníkovi při zájmu o pozici |
| `vp.registrace-emailem` | A1 | rozhodne Petr | registrace e-mailem; proces funguje i bez |
| `vp.prihlaseni-odkazem` | A2 | rozhodne Petr | přihlašovací odkaz e-mailem |
| `vp.osobni-jmeno` | A8 | rozhodne Petr | |
| `vp.zakladani-uctu`, `vp.uklid-registraci`, `vp.sprava-roli` | A6, A3, A9 | rozhodne Petr | administrace účtů |
| `vp.odkazy` | F1, F2 | rozhodne Petr | trvalé odkazy, zdroj registrace |
| `vp.program` | G0 | vypnuto | #151, architektura administrace #170 |
| `vp.rezervace` | R1 | vypnuto | texty souhlasů #140 nejdříve ~10. 12. |
| `vp.qr-plakaty` | F3 | vypnuto | |
| `vp.losovani` | D1, D1c | vypnuto | realistická anketa a tisk lístků začátkem ledna (#169) |

Bez přepínače se s vydáním změní i opravy chyb (např. #171 kdo vidí zájemce, #188 přiřazení zástupce, #190 návrat
po odeslání formuláře) – viz seznam sloučených PR v `master-vp` od posledního vydání.

## 3. Příprava (den předem)

- [ ] **Stav migrací na produkci:** v `/build` → Stav zapsat, co je v žurnálu `schema_migrations` každé DB.
      Pokud produkční DB žurnál nemá, nejdřív „Baseline 2025“ (viz `migrations/README.md`). **[ověřit]**
- [ ] Porovnat s čekajícími migracemi (tabulka v kroku 6). Neočekávaná položka = zastavit a vyjasnit.
- [ ] **Hosting [ověřit]:** PHP 8.4; rozšíření `pdo_mysql`, `pdo_sqlite` (static registry), `intl` (řazení),
      `mbstring`, `gd`; zapisovatelné `Logs/`, `sqlite/`, složka souborů webu (`_files`, uploady).
- [ ] **Závislosti [ověřit]:** jak se na hosting dostane `vendor/` (`composer install --no-dev` na hostingu, nebo nahrání).
- [ ] **Nasazovací větev:** připravit sloučení `master` → `published_najdisi` (krok 5) na zkoušku lokálně a zapsat
      konflikty. Produkční hodnoty, které se nesmí přepsat (Z13 #69): `.htaccess` (`RewriteBase "/"`, Expires),
      `app/Site/active-site.php`, `mail.paramsname` (`najdisi`), base path, přístupy k DB.
      Pozn.: v `published_najdisi` je teď `active-site.php` = `OtevreneAteliery` – **[ověřit]**, zda je to záměr.
- [ ] Účet s rolí `supervisor` pro `/build` – funkční přihlášení ověřit předem.
- [ ] Oznámení odstávky (pokud bude): termín a délka.

## 4. Záloha (v den vydání, před čímkoli)

- [ ] DB red (NajdiSi), auth, events: `mysqldump --single-transaction --default-character-set=utf8mb4 <db> > <db>-YYYYMMDD.sql`.
- [ ] Soubory: kód webu, složka souborů (uploady), `sqlite/` (static registry), lokální konfigurace mimo git
      (např. `ConfigurationRoot.local.php`).
- [ ] Zálohy uložit mimo web i mimo repo (obsahují osobní údaje), zkontrolovat velikost a že soubor jde otevřít.

## 5. Sloučení a nasazení kódu

- [ ] PR `master-vp` → `master` (slučuje Petr).
- [ ] `master` → `published_najdisi`: produkční hodnoty z kroku 3 zachovat; po sloučení
      `git diff origin/master published_najdisi` = jen produkční hodnoty.
- [ ] Přepínače podle kroku 2 – v `published_najdisi` (zatím jsou v `master` vypnuté).
- [ ] **Přihlásit se jako `supervisor` ještě před nasazením** a nechat otevřenou kartu – po nasazení nejde web
      (a tedy ani přihlašovací formulář) do proběhnutí migrací.
- [ ] Nasadit `published_najdisi` na hosting (postup hostingu **[doplní Petr]**), `vendor/` podle kroku 3.

## 6. Migrace (`/build`, ihned po nasazení)

- [ ] `/build` → Stav → Spusť migrace: red, auth, events. Očekávané čekající (podle stavu baseline 31. 10., **[ověřit]** v kroku 3):

| DB | Migrace | Pozn. |
|---|---|---|
| red | `20260101000017_drop_pomocne_tabulky` | |
| auth | `20261102000001_login_token`, `20261106000001_login_profile`, `20261106000002_registration_confirmed`, `20261110000001_role_grantors`, `20261110000002_login_profile_origin_throttle`, `20261124000001_f1_media_manager`, `20261124000002_f1_registration_source` | A1, A2, A8, A9, F1 |
| events | `20260104000003_alter_login_pro_synchro` | Z4 |
| events | `20261116000001_d1_create_lottery`, `20261116000002_d1c_lottery_paper` | nové tabulky, funkce vypnutá |
| events | `20261117000001_g0_reset_event_data` | **nevratné: smaže stará data programu** (enroll, event, event_content z 2021–22) – rozhodl Petr 17. 11. |
| events | `20261122000001_r1_school_reservation`, `20261124000001_f1_network_channel`, `20261124000002_f1_promo_link`, `20261125000001_f3_promo_qr_svg` | |

- [ ] Po migracích Stav = nic nečeká; web se načte (bez chyby „Migration drift“).
- [ ] Chyba migrace: nespouštět další, zapsat hlášku; DDL dělá implicitní commit – podle `docs/vp/MIGRACE.md`
      dokončit opravou, nebo obnovit zálohu DB (krok 8).

## 7. Ověření po nasazení

S testovacími účty na skutečné adresy (produkční SMTP):
- [ ] Úvodní stránka, menu, statické stránky (events) se otevřou; v `Logs/App` žádné nové chyby.
- [ ] Registrace návštěvníka → e-mail s potvrzením přijde → potvrzení → přihlášení.
- [ ] Zapomenuté heslo / přihlašovací odkaz (podle přepínačů) – e-mail přijde.
- [ ] Profil návštěvníka: uložit údaje, nahrát životopis (`vp.profil-dokumenty`).
- [ ] Events admin: přiřadit zástupce k firmě → e-mail „registrace dokončena“ přijde (#188).
- [ ] Zástupce: profil firmy, úprava údajů firmy a pozice, zveřejnění.
- [ ] Návštěvník: zájem o pozici → e-mail zástupci (s přílohami) a potvrzení návštěvníkovi (`vp.zajem-email`);
      zástupce vidí zájemce, jiný zástupce ne (#171).
- [ ] HTTPS bez varování; absolutní odkazy v e-mailech vedou na produkční adresu.
- [ ] `Logs/Mail` bez chyb odeslání.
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
