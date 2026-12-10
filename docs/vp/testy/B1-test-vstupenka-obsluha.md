# Test B1 + B2: obsluha veletrhu, Moje vstupenka, skener stanovišť, moderátor a promítání

- **Balík:** B1 + B2 (#234) – zadání [`docs/vp/zadani/B1.md`](../zadani/B1.md), PR #235
- **Prostředí:** Docker podle [README.md](README.md#prostředí), větev testu z aktuálního `master-vp` (`vp/testy-b1-docker`),
  site NajdiSi. Adresa webu = jméno vývojového stroje: **`https://ps.dev.local/`** nebo **`https://vs.dev.local/`**
  (`WEB_PUBLIC_HOST` v `.env`, [DOCKER-WINDOWS.md](../DOCKER-WINDOWS.md) kap. 4). Telefony ve stejné Wi-Fi, s nainstalovaným
  CA certifikátem z mkcert (`docker/certs/ca.pem`, kap. 11) a s překladem jména na LAN IP notebooku – kamera skeneru
  a offline Moje vstupenka fungují jen přes HTTPS bez varování o certifikátu. QR kódy (vstupenka, kartičky, promítání)
  obsahují adresu z `WEB_PUBLIC_HOST` – musí se otevřít na telefonu.
- **Migrace (`/build`):** auth `20261207000001_b1_staff`, events `20261207000002_b1_visitor_scan`,
  events `20261207000003_b1_visitor_scan_paper`
- **Přepínače:** `vp.obsluha`, `vp.vstupenka`, `vp.losovani` – zapínají se postupně po etapách (tabulka níže), část 10 vše vypnuté
- **Zařízení:** PC administrátora, PC u projektoru (nebo druhé okno), 2–3 telefony (návštěvník, obsluha, zástupce firmy)

## Záznam testu

| Údaj                              | Hodnota |
| --------------------------------- | ------- |
| Tester                            |         |
| Datum                             |         |
| Commit (`git log -1 --format=%h`) |         |
| Adresa (`https://ps.dev.local/` / `https://vs.dev.local/`) | |
| Telefony s CA z mkcert (model, systém) | |
| Prohlížeče / telefony             |         |

Výsledek u každého bodu: **OK** / **CHYBA** / **NEPROVEDENO** / **NEJASNÉ**. U chyby do poznámky napište, co se stalo,
přesné znění hlášky a případně snímek obrazovky.

## Příprava

1. Přepínače v `app/Site/NajdiSi/ConfigurationFeatures.php` měňte jen lokálně (necommitovat), po změně obnovte stránku.
   Zapínají se po etapách – přepínač zapnutý v dřívější etapě zůstává zapnutý:

   | Etapa | Přepínače (kumulativně) | Části testu | Pozn. |
   |---|---|---|---|
   | **B0** | žádný z B1 | 10.1 předem: `auth/v1/staff`, `events/v1/scanner`, `events/v1/ticket/page` = 404 | stav před B1 |
   | **B1** | `vp.obsluha` | 1, 2 | stanoviště, kartičky, PIN, stránka obsluhy |
   | **B2** | + `vp.vstupenka` | 3, 4.1–4.8, 5, 7.1–7.2 | Moje vstupenka, skener, evidence, přehled |
   | **B3** | + `vp.losovani` | 4.9–4.10, 6, 7.3, 8, 9 | sken fotoaparátem (`events/v1/scan/<kód>` patří pod `vp.losovani`), moderátor, promítání, výdej výher, papírové lístky |
   | **B4** | vše tři vypnout | 10 | web jako před B1 |

   Ostatní přepínače mohou zůstat podle předchozích testů (web funguje s libovolnou kombinací). Pro účty testovacích
   návštěvníků je pohodlné mít zapnuté `vp.registrace-emailem` a `vp.prihlaseni-odkazem` (registrace e-mailem, e-maily
   v smtp4dev `http://localhost:5000`).

2. **Zkušební a ostré skeny** se řídí `ConfigurationEvents::scan()['liveFrom']` (27. 1. 2027 7:00). Před tím datem je každý sken
   zkušební (části 1–8). Pro část 9 („ostrý den“) ho lokálně (bez commitu) nastavte na dnešek, např. `'2026-12-10 07:00'`.
3. Účty: administrátor eventů (`events_administrator`), 2 testovací návštěvníci `…@example.test` (jeden bez jména
   v profilu), zástupce firmy s vybranou firmou aktuálního ročníku. Zástupce, který v administraci zástupců chybí,
   doplní synchronizace (Z1b) – stačí otevřít administraci jako `events_administrator`, případně tlačítko Synchro.
4. Migrace v `/build` (hlavička) – Stav = nic nečeká.
5. Zařízení na skenování: telefon obsluhy a telefon zástupce = dva telefony (nebo jeden s odhlášením mezi částmi);
   vstupenky návštěvníků na dalším telefonu nebo na obrazovce PC.

## 1. Administrace obsluhy (`auth/v1/admin/staff`) – etapa B1

| #   | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| --- | --------- | ------------------ | -------- | -------- |
| 1.1 | Jako návštěvník otevřít `auth/v1/admin/staff` | Odepřeno | | |
| 1.2 | Jako administrátor založit stanoviště: Vchod 1 (vchod), Infostánek (infostanek), Výdej výher (vydej_vyher), Moderátor (moderator), Poradna (poradna) | Stanoviště v seznamu; duplicitní název odmítnut | | |
| 1.3 | Přejmenovat stanoviště, deaktivovat a znovu aktivovat | Změny se projeví | | |
| 1.4 | Založit 2 osoby obsluhy se jménem a PINem (4 číslice) | Osoby v seznamu; PIN jiné délky odmítnut | | |
| 1.5 | „Vytisknout kartičky“ (všechna stanoviště) | Stránka s vizitkami 85×55 mm s QR a názvem stanoviště; tisk z prohlížeče na A4 | | |
| 1.6 | Vydat novou kartičku jednomu stanovišti | Stará kartička přestane platit (bod 2.3) | | |

## 2. Přihlášení obsluhy – etapa B1

| #   | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| --- | --------- | ------------------ | -------- | -------- |
| 2.1 | Telefonem obsluhy naskenovat kartičku Vchodu 1 | Stránka „Přihlášení – Vchod 1“ s tlačítkem „Přihlásit na stanoviště“ | | |
| 2.2 | Kliknout na tlačítko, pak vybrat své jméno a „Uložit jméno“ | Stránka obsluhy ukazuje stanoviště a jméno (bez PINu – kartička stačí); tlačítko „Skener“; v nabídce „Obsluha“ | | |
| 2.3 | Naskenovat starou (zneplatněnou) kartičku z 1.6 | Hláška, že kartička neplatí | | |
| 2.4 | Přihlášení bez kartičky: `auth/v1/staff` → stanoviště, jméno a PIN | Přihlášení na stanoviště se jménem | | |
| 2.5 | Opakovaně špatný PIN (6× a víc) | Po 5 chybách se další pokusy na chvíli zablokují (30 s, s dalšími chybami déle), hláška; po uplynutí doby jde PIN znovu | | |
| 2.6 | Kartička stanoviště Moderátor | Na stránce obsluhy tlačítko „Losování“ místo „Skener“ (stránka losování funguje až v etapě B3) | | |
| 2.7 | Deaktivované stanoviště / osoba | Přihlásit se nejde | | |

## 3. Moje vstupenka (telefon návštěvníka) – etapa B2

| #   | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| --- | --------- | ------------------ | -------- | -------- |
| 3.1 | Návštěvník: v nabídce „Moje vstupenka“ | Velký QR, kód, nadpis „Vstupenka VPV 2027“ a text „Tento QR kód je vaší osobní vstupenkou a současně losem…“ | | |
| 3.2 | Stránku otevřít, vypnout data, znovu otevřít | Stránka i QR se zobrazí offline | | |
| 3.3 | Nepřihlášený: `events/v1/ticket/page` | Výzva k přihlášení | | |

## 4. Skener na stanovišti (obsluha) – etapa B2; 4.9–4.10 B3

| #   | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| --- | --------- | ------------------ | -------- | -------- |
| 4.1 | Obsluha Vchod 1: „Skener“ → „Zapnout kameru“, naskenovat vstupenku návštěvníka | Zelený výsledek, jméno, login a e-mail, „Zaznamenáno. (zkušební sken)“, pípnutí / vibrace | | |
| 4.2 | Stejnou vstupenku naskenovat znovu do 2 minut | „Už zaznamenáno před chvílí.“ | | |
| 4.3 | Naskenovat cizí QR (např. odkaz na web) | Červeně „Neplatný kód – to není vstupenka veletrhu.“ | | |
| 4.4 | Kód vstupenky napsat ručně | Stejné jako 4.1 | | |
| 4.5 | Vypnout data, naskenovat 2 vstupenky, zapnout data | „Neodeslané skeny: 2“, po připojení se odešlou a zobrazí výsledky; čas skenu = čas naskenování (přehled 7.1) | | |
| 4.6 | Obsluha bez vybraného jména | Oranžové upozornění „Nezadali jste své jméno“ s odkazem; skenovat jde | | |
| 4.7 | Infostánek: „Vyhledat návštěvníka“ podle e-mailu / jména → „Zaznamenat“ | Záznam jako u skenu | | |
| 4.8 | Poradna: naskenovat vstupenku | „Zaznamenáno.“, bez loginu a e-mailu, vyhledání není | | |
| 4.9 | Fotoaparátem telefonu (ne skenerem) naskenovat vstupenku jako obsluha | Otevře se skener a sken se zaznamená | | |
| 4.10 | Fotoaparátem naskenovat vstupenku jako návštěvník / nepřihlášený | Návštěvník → Moje vstupenka; nepřihlášený → vysvětlení „vstupenka návštěvníka“ | | |

## 5. Zástupce firmy – etapa B2

| #   | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| --- | --------- | ------------------ | -------- | -------- |
| 5.1 | Zástupce s vybranou firmou: v nabídce „Skener vstupenek“ | Skener „Stánek – <firma>“ | | |
| 5.2 | Naskenovat vstupenku návštěvníka | Jen „Návštěvník zaznamenán.“ – bez jména, loginu a e-mailu | | |
| 5.3 | Zástupce bez vybrané firmy | „Nejdřív vyberte firmu, kterou zastupujete“ | | |

## 6. Zkušební losování, moderátor, promítání – etapa B3

| #   | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| --- | --------- | ------------------ | -------- | -------- |
| 6.1 | Administrátor: `events/v1/lottery` → nové losování se zaškrtnutým „Zkušební losování“, stav otevřeno, kolo za 15 minut, 2 ceny | V seznamu „(zkušební)“; v detailu karta „Zkušební losování“ | | |
| 6.2 | Návštěvník (nezapojený tester): profil → Losování | Zkušební losování se **nenabízí** | | |
| 6.3 | Administrátor: „Zapojit testery“ – login návštěvníka a jedno neexistující jméno | „Zapojeno testerů: 1“, hláška s nenalezeným jménem | | |
| 6.4 | Tester: profil → Losování | Zkušební losování je vidět, anketu lze vyplnit | | |
| 6.5 | Obsluha Vchod 1 naskenuje vstupenku testera | Ve výsledku „<losování>: …los vydán…“ | | |
| 6.6 | Administrátor: „Nový odkaz na promítání“ | Odkaz a QR jen jednou; otevřít na PC u projektoru – celá obrazovka „Losování brzy začne“ | | |
| 6.7 | Obsluha Moderátor: „Losování“ | Aktuální kolo s „(zkušební)“, počet účastníků s platným losem, tlačítko „Losovat další cenu“ | | |
| 6.8 | „Losovat další cenu“ | Na telefonu moderátora velký výherce a cena; promítání se do 3 s samo přepne na výherce | | |
| 6.9 | „Nedostavil se – losovat náhradníka“ (v kole s náhradníkem) | Výhra propadne, vylosuje se náhradník (nebo hláška, že není z koho); promítání se aktualizuje | | |
| 6.10 | Odpojit síť u PC s promítáním, losovat, připojit | Červené „Bez spojení“, po připojení nový výherce | | |
| 6.11 | Vydat nový odkaz na promítání | Na starém odkazu „Odkaz na promítání byl zrušen“ | | |
| 6.12 | Obsluha Výdej výher: naskenovat vstupenku výherce | „Nepřevzaté výhry: 1“, cena a tlačítko „Předat výhru“; po kliknutí „Výhra předána.“ | | |
| 6.13 | Stejného výherce naskenovat znovu | „Žádná nepřevzatá výhra.“ | | |
| 6.14 | Výdej výher / Infostánek: odkaz „Historie vylosovaných“ | Seznam výherců se stavem převzato / nepřevzato / propadlo | | |
| 6.15 | Obsluha Vchod 1 otevře `events/v1/lottery/moderator` | Odepřeno | | |

## 7. Přehled skenů (`events/v1/admin/scans`) – etapa B2; 7.3 B3

| #   | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| --- | --------- | ------------------ | -------- | -------- |
| 7.1 | Administrátor: přehled „Zkušební“ | Skeny z částí 4–6 podle stanoviště, obsluhy a hodiny; „bez jména“ u 4.6; opakované sečtené | | |
| 7.2 | Export CSV | Soubor se otevře v Excelu / LibreOffice s českými znaky | | |
| 7.3 | „Ostré“ | Prázdné (dokud neplatí část 9) | | |

## 8. Papírový lístek – útržek jako vstupenka – etapa B3

| #   | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| --- | --------- | ------------------ | -------- | -------- |
| 8.1 | Zkušební losování → papírové lístky → sada 4 lístků, PDF | Na útržku nadpis „Vstupenka VPV 2027“ a text „Tento útržek s QR kódem je vaší osobní vstupenkou a současně losem…“; nic nepřetéká (4 i 2 na A4) | | |
| 8.2 | Obsluha Vchod 1 naskenuje QR útržku | „Lístek č. 0001“, „Zaznamenáno. (zkušební sken)“, los ve zkušebním losování | | |
| 8.3 | Ručně napsat číslo lístku (např. `1`) | Stejné jako 8.2 (nebo hláška, že číslo je ve více losováních) | | |
| 8.4 | Přehled skenů | Ve sloupci „z toho útržků“ 1 | | |

## 9. Ostrý den (lokálně `liveFrom` na dnešek) – etapa B3

| #   | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| --- | --------- | ------------------ | -------- | -------- |
| 9.1 | Ostré losování (nezaškrtnuté „zkušební“), návštěvník zapojený v profilu; sken u vchodu | Bez „(zkušební sken)“; los v ostrém losování, **ne** ve zkušebním | | |
| 9.2 | Útržek ostrého losování naskenovat; pak `liveFrom` lokálně na včerejšek a skenovat znovu | Dnes projde; po posunu „Útržek platí jako vstupenka jen v den veletrhu.“ | | |
| 9.3 | Přehled „Ostré“ | Skeny z 9.1–9.2 | | |
| 9.4 | Zkušební losování: „Smazat zkušební losování“, přehled „Zkušební“ → „Smazat zkušební skeny“ | Losování zmizí se vším; zkušební skeny smazané, ostré zůstanou | | |

## 10. Vypnuté přepínače – etapa B4

| #    | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| ---- | --------- | ------------------ | -------- | -------- |
| 10.1 | `vp.obsluha` a `vp.vstupenka` vypnout; `auth/v1/staff`, `events/v1/scanner`, `events/v1/ticket/page` | 404; v nabídce ani „Obsluha“, ani „Moje vstupenka“, ani „Skener vstupenek“ | | |
| 10.2 | Vypnout i `vp.losovani` | Losování a promítání 404 (část 10 testu D1-D1c) | | |
| 10.3 | PDF papírových lístků s vypnutým `vp.vstupenka` | Na útržku původní texty („Při výhře vás vyvoláme číslem…“) | | |
