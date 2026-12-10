# Test B1 + B2: obsluha veletrhu, Moje vstupenka, skener stanovišť, moderátor a promítání

- **Balík:** B1 + B2 (#234) – zadání [`docs/vp/zadani/B1.md`](../zadani/B1.md), PR #235; doplňky 10. 12.: QR pro monitor (#262),
  vstupenka offline (#270), A10 Zůstat přihlášen a délka session (#269, [`A10.md`](../zadani/A10.md), složka session #271)
- **Prostředí:** Docker podle [README.md](README.md#prostředí), větev testu z aktuálního `master-vp` (`vp/testy-b1-docker`),
  site NajdiSi. Adresa webu = jméno vývojového stroje: **`https://ps.dev.local/`** nebo **`https://vs.dev.local/`**
  (`WEB_PUBLIC_HOST` v `.env`, [DOCKER-WINDOWS.md](../DOCKER-WINDOWS.md) kap. 4). Telefony ve stejné Wi-Fi, s nainstalovaným
  CA certifikátem z mkcert (`docker/certs/ca.pem`, kap. 11) a s překladem jména na LAN IP notebooku – kamera skeneru
  a offline Moje vstupenka fungují jen přes HTTPS bez varování o certifikátu. QR kódy (vstupenka, kartičky, promítání)
  obsahují adresu z `WEB_PUBLIC_HOST` – musí se otevřít na telefonu.
- **Migrace (`/build`):** auth `20261207000001_b1_staff`, events `20261207000002_b1_visitor_scan`,
  events `20261207000003_b1_visitor_scan_paper`
- **Přepínače:** `vp.obsluha`, `vp.vstupenka`, `vp.losovani`, (části 11–14) `vp.qr-monitor`, `vp.zustat-prihlasen` –
  zapínají se postupně po etapách (tabulka níže), část 10 vše vypnuté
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
   | **B3+** | + `vp.qr-monitor`, `vp.zustat-prihlasen` | 11–14 | QR pro monitor, vstupenka offline, Zůstat přihlášen, délka session (doplněno 10. 12.) |
   | **B4** | všechny vypnout | 10 | web jako před B1 |

   Části 11–14 (doplněné 10. 12.) jsou v textu před částí 10, protože ta končí vypnutím všech přepínačů.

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
6. **Simulace vypršení přihlášení (části 12–14)** – lokálně (bez commitu) v `app/Site/NajdiSi/ConfigurationWeb.php`
   nastavit `'app.session.savePath' => 'Sessions'`. Vypršení session pro všechna zařízení naráz = smazat soubory session:

   ```powershell
   docker compose exec web sh -c "rm -f /var/www/html/Sessions/sess_*"
   ```

   Dál v textu jen **„smazat session“**. Odpovídá telefonu, který ležel déle bez používání (bez toho by se čekalo 24 min).
   Složka `Sessions` je v `.gitignore`.
   Smaže se session všech, i administrátora na PC – ten se pak přihlásí znovu.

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

## 11. QR na registraci pro monitor (`auth/v1/qrimage/register`) – etapa B3+

| #    | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| ---- | --------- | ------------------ | -------- | -------- |
| 11.1 | `vp.qr-monitor` vypnuté: otevřít `https://<web>/auth/v1/qrimage/register` | Původní stránka 2026 („Skenuj!“, malý QR) | | |
| 11.2 | Zapnout `vp.qr-monitor`, otevřít totéž na PC, celá obrazovka (F11) | Nadpis, velký QR, text a adresa (`ps.dev.local` / `vs.dev.local`); vše čitelné ze 3–4 m | | |
| 11.3 | QR z monitoru naskenovat fotoaparátem telefonu | Otevře se web s oknem registrace (`?modal=register0AXR2026`) | | |
| 11.4 | `auth/v1/qrimage/neexistuje` | „QR kód nenalezen“ (stav 404 v F12 → Síť) | | |
| 11.5 | Nechat stránku otevřenou déle než 10 min | Stránka se sama obnoví (F12 → Síť: nový požadavek), QR beze změny | | |

## 12. Vstupenka offline a na ploše (`events/v1/ticket/page`) – etapa B3+

Telefon návštěvníka. Části 3 už prošly.

| #    | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| ---- | --------- | ------------------ | -------- | -------- |
| 12.1 | Otevřít Moje vstupenka s připojením | „stránka je uložená a otevře se i bez internetu“; blok „Přidejte si vstupenku na plochu“ | | |
| 12.2 | **Android (Chrome):** tlačítko „Přidat na plochu“ → potvrdit. **iPhone (Safari):** Sdílet → Přidat na plochu | Na ploše ikona „Vstupenka“ (oranžová, VP); po přidání blok s nabídkou zmizí (Android) | | |
| 12.3 | Otevřít vstupenku z ikony na ploše | Otevře se rovnou vstupenka přes celou obrazovku (bez adresního řádku), bez nabídky „Přidat na plochu“ | | |
| 12.4 | Režim letadlo, otevřít z ikony | Vstupenka s QR se zobrazí | | |
| 12.5 | Připojení zapnuté, **smazat session**, otevřít z ikony | **Uložená vstupenka s QR** – ne výzva „uvidíte po přihlášení“ | | |
| 12.6 | Skener obsluhy (Vchod 1): režim letadlo, naskenovat 2 různé vstupenky, zapnout síť | „Neodeslané skeny: 2“ → po připojení 0; v přehledu skenů přesně 2 nové záznamy | | |
| 12.7 | Jiný prohlížeč na stejném telefonu (např. Firefox vs. Chrome), režim letadlo | „Stránka zatím není uložená…“ – uložená kopie platí jen v prohlížeči, kde se otevřela (známé omezení) | | |

## 13. Zůstat přihlášen (`vp.zustat-prihlasen`) – etapa B3+

| #     | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| ----- | --------- | ------------------ | -------- | -------- |
| 13.1  | Přepínač vypnutý: přihlašovací okno | Bez zaškrtávátka „Zůstat přihlášen/a“ | | |
| 13.2  | Zapnout přepínač; návštěvník se přihlásí heslem **se** zaškrtnutím | Přihlášen; F12 → Aplikace → Cookies: `vp_remember` (HttpOnly, Secure, platnost do 28. 1. 2027 nebo 30 dní) | | |
| 13.3  | **Smazat session**, obnovit stránku | Stále přihlášen (jméno v záhlaví, profil) | | |
| 13.4  | Zástupce firmy na telefonu: přihlásit se zaškrtnutím, otevřít `events/v1/scanner`; **smazat session**; naskenovat vstupenku | Skener funguje bez nového přihlášení, „Návštěvník zaznamenán.“ | | |
| 13.5  | Jiný návštěvník **bez** zaškrtnutí; smazat session | Nepřihlášen; cookie `vp_remember` nevznikla | | |
| 13.6  | `events_administrator` se zaškrtnutím; smazat session | Nepřihlášen – trvalé přihlášení jen pro návštěvníky a zástupce | | |
| 13.7  | Návštěvník z 13.2 se odhlásí; smazat session | Nepřihlášen; cookie `vp_remember` zmizela | | |
| 13.8  | Přihlášení odkazem z e-mailu (A2, `vp.prihlaseni-odkazem`) – na stránce „Přihlášení“ zaškrtnout a přihlásit; smazat session | Zaškrtávátko na stránce je; po smazání session stále přihlášen | | |
| 13.9  | Nová registrace e-mailem (A1, `vp.registrace-emailem`) – na stránce „Dokončení registrace“ zaškrtnout; smazat session | Zaškrtávátko je; po smazání session přihlášen | | |
| 13.10 | Dva účty přihlášené se zaškrtnutím (13.2, 13.4); administrátor eventů → `auth/v1/admin/staff` → „Zrušit všechna trvalá přihlášení“ → potvrdit; smazat session | Hláška „Zrušeno trvalých přihlášení: 2…“ (nebo více); oba nepřihlášení | | |
| 13.11 | Přepínač vypnout; prohlížeč s platnou cookie `vp_remember`; smazat session | Nepřihlášen (bez přepínače se cookie nepoužije) | | |

## 14. Délka session (konfigurace) – etapa B3+

Mění se jen lokálně `app/Site/NajdiSi/ConfigurationWeb.php` (`app.session.*`), po testu vrátit na 0. Účet **bez** zaškrtnutého
Zůstat přihlášen. Doba nečinnosti = nic neklikat, stránku nechat otevřenou.

| #    | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| ---- | --------- | ------------------ | -------- | -------- |
| 14.1 | `lifetime` 120, `gcMaxLifetime` 120 (+ `savePath` `Sessions` z přípravy); přihlásit se; 3 min nečinnosti; obnovit stránku | Nepřihlášen – cookie session po 2 min vypršela v prohlížeči (data na serveru PHP uklízí jen náhodně, na výsledek nemají vliv) | | |
| 14.2 | F12 → Cookies: cookie session `www_na_session_sec` | Má datum vypršení (cca 2 min od přihlášení), ne „Relace“ | | |
| 14.3 | `lifetime` 43200, `gcMaxLifetime` 43200; přihlásit se; 30 min nečinnosti; obnovit | Stále přihlášen; cookie session platí cca 12 h | | |
| 14.4 | Zavřít celý prohlížeč (na telefonu ukončit aplikaci) a otevřít web znovu | Stále přihlášen (dřív by session cookie zanikla se zavřením prohlížeče) | | |
| 14.5 | V `Sessions/` je soubor `.htaccess`; v prohlížeči `https://<web>/Sessions/.htaccess` a `https://<web>/Sessions/` | 403 Forbidden (soubory session nejde stáhnout; po sloučení #271) | | |
| 14.6 | Vrátit `app.session.*` na 0 / prázdné | — | | |

## 10. Vypnuté přepínače – etapa B4

| #    | Co udělat | Očekávaný výsledek | Výsledek | Poznámka |
| ---- | --------- | ------------------ | -------- | -------- |
| 10.1 | `vp.obsluha` a `vp.vstupenka` vypnout; `auth/v1/staff`, `events/v1/scanner`, `events/v1/ticket/page` | 404; v nabídce ani „Obsluha“, ani „Moje vstupenka“, ani „Skener vstupenek“ | | |
| 10.2 | Vypnout i `vp.losovani` | Losování a promítání 404 (část 10 testu D1-D1c) | | |
| 10.3 | PDF papírových lístků s vypnutým `vp.vstupenka` | Na útržku původní texty („Při výhře vás vyvoláme číslem…“) | | |
| 10.4 | Vypnout `vp.qr-monitor` a `vp.zustat-prihlasen` | `auth/v1/qrimage/register` = původní stránka 2026; v přihlášení bez zaškrtávátka; `auth/v1/admin/remember/revokeall` (POST) = 404 | | |
