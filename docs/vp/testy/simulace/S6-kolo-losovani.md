# S6 – Jedno kolo losování

- **Role:** moderátor losování (T-A), výdej výher (T-B), vylosovaný návštěvník z „davu“ (T-C), promítání (PC)
- **Zařízení:** T-A, T-B, T-C, PC; kartičky stanovišť Moderátor a Výdej výher; odkaz na promítání (z S0.8);
  PDF lístků 0101–0150 na PC (pro S6.8)
- **Předpoklad:** S0 (dnešní kolo s aspoň 5 cenami), skripty `scripts/simulace/` spuštěné **dnes**
  (návštěvníci `sim_` s losem na dnešek, losy lístků 0101–0150)
- **Doba:** asi 1 hodina. Kolo začne v čase z rozpisu – začněte 10 minut před ním.

Situace: Jste na pódiu a máte vylosovat ceny jednoho kola. Vedle vás je kolegyně u výdeje výher. Výherci se hlásí
u pódia a cenu si vyzvednou na výdeji.

Když v kole nevyhrál žádný papírový lístek, kroky S6.7 a S6.8 udělejte v dalším kole.

## Kroky

| Krok | Cíl | Kontrola | A–E |
|---|---|---|---|
| S6.1 | Moderátor (T-A): přihlásit se na stanoviště moderátora a najít dnešní kolo. | Stránka moderátora s dnešním kolem a „Účastníků s platným losem: …“. | |
| S6.2 | Pustit losování na plátno (PC), aby lidé v sále viděli výherce. | Na PC je obrazovka promítání. | |
| S6.3 | Vylosovat první cenu kola a ohlásit výherce. | Na T-A i na promítání (do pár sekund) jméno výherce a cena. | |
| S6.4 | Výherce se do minuty nepřihlásil. Vylosovat za něj náhradníka. | Původní výhra propadla, je vylosovaný náhradník; promítání se přepne. | |
| S6.5 | T-C: vy jste ten vylosovaný návštěvník. Přihlásit se jako on a otevřít jeho vstupenku. | Na T-C je vstupenka výherce. | |
| S6.6 | Výdej výher (T-B): předat výherci (T-C) cenu a ověřit, že ji nejde předat podruhé. | „Výhra předána.“; druhý sken „Žádná nepřevzatá výhra.“ | |
| S6.7 | Losovat další ceny, dokud nevyhraje papírový lístek. Výherce bez mobilu ohlásit tak, aby se přihlásil. | Výherce „Lístek č. 01xx“; ohlášené číslo lístku. | |
| S6.8 | Výdej výher (T-B): návštěvník přinesl ústřižek vylosovaného lístku – předat mu cenu. | Výhra lístku předána. | |
| S6.9 | Najít, kdo už vyhrál – v tomto kole a v celém losování. | Seznam výherců se stavem převzato / nepřevzato / propadlo. | |
| S6.10 | Podívat se i na kola z jiných dní a připravit se na další kolo. | Moderátor vidí všechna kola losování; pak vybere další dnešní kolo. | |

## Nápovědy

| Krok | Nápověda 1 – kde hledat | Nápověda 2 – postup |
|---|---|---|
| S6.1 | Kartička moderátora přihlásí stejně jako ostatní kartičky. | Fotoaparát → QR kartičky Moderátor → **Přihlásit na stanoviště** → **Losování** → kolo (tlačítko s datem a časem). |
| S6.2 | Promítání má vlastní odkaz od organizátora (S0.8). | Na PC otevřít odkaz na promítání, prohlížeč na celou obrazovku (F11). Odkaz nemáte? Detail losování → Nový odkaz na promítání (zruší starý). |
| S6.3 | Tlačítko losování je na stránce kola. | **Losovat další cenu** → přečíst nahlas jméno a cenu („Dostavte se prosím na pódium.“). |
| S6.4 | U výherce je tlačítko pro nepřítomného (jen v kole s náhradníkem). | **Nedostavil se – losovat náhradníka**. Když tlačítko chybí, kolo nemá náhradníka – zapište do poznámky. |
| S6.5 | Výherce je jeden z návštěvníků `sim.navstevnik.NNN@example.test`; e-mail zjistíte na výdeji výher. Přihlašuje se odkazem. | T-B: Skener → **Vyhledat návštěvníka (bez telefonu)** → jméno výherce → e-mail (je-li jmen víc, ten s nepřevzatou výhrou). T-C: Přihlásit → **Poslat přihlašovací odkaz** (ten e-mail) → odkaz ze schránky `<web>/authmail/schranky/…` (zkopírovat adresu) → **Přihlásit se** → Můj účet → Moje vstupenka. |
| S6.6 | Výdej výher skenuje vstupenku a ukáže nepřevzaté výhry. | T-B: kartička Výdej výher → **Skener** → **Zapnout kameru** → vstupenka T-C → „Nepřevzaté výhry: 1“ → **Předat výhru**; pak naskenovat znovu. |
| S6.7 | Lístek se vyvolává číslem – návštěvník nemá na sebe kontakt. | **Losovat další cenu** opakovaně, dokud výherce není „Lístek č. …“; ohlásit číslo lístku. |
| S6.8 | Ústřižek se skenuje stejně jako vstupenka. | T-B: Skener → QR ústřižku s vylosovaným číslem z PDF lístků na PC (nebo **Kód ručně**: číslo) → **Předat výhru**. |
| S6.9 | Výherce ukazuje moderátor i výdej výher. | Moderátor: pod kolem „Vylosovaní v tomto kole“ a „Vylosovaní v celém losování“; výdej výher: **Historie vylosovaných**. |
| S6.10 | Nad tlačítky kol je volba, která kola se ukazují. | Moderátor → **Všechna kola losování**; zpět **Jen dnešní kola losování** → další kolo. |
