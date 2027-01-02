# S6 – Jedno kolo losování

- **Role:** organizátor (PC, společný účet `events_administrator`), moderátor losování (T-A), výdej výher (T-B),
  vylosovaný návštěvník z „davu“ (T-C)
- **Zařízení:** T-A, T-B, T-C (když třetí telefon nemáte, hrajte výherce na PC v **anonymním okně**); PC – účet
  organizátora, promítání losování, PDF kartiček stanovišť (Moderátor, Výdej výher) a PDF lístků 0049–0060
- **Předpoklad:** S0 (losování otevřené); skripty `scripts/simulace/` spuštěné na začátku kola testů – návštěvníci
  `sim_` a lístky 0049–0060 mají los na celé kolo testů, takže se losují v každém kole, které si přidáte.
  Váš návštěvník z S1 hraje v kole jen tehdy, když mu obsluha vydala los u vchodu (S3) aspoň 30 minut před časem kola.
- **Doba:** asi 1 hodina

Situace: Organizátor připraví kolo losování a pustí ho na plátno v sále. Vy pak jste na pódiu a losujete ceny
kola, vedle vás je kolegyně u výdeje výher. Výherci se hlásí u pódia a cenu si vyzvednou na výdeji. Doma hrajete
všechny role sami: PC je plátno, telefony jsou moderátor, výdej a výherce.

Když v kole nevyhrál žádný papírový lístek, přidejte do kola další ceny (S6.1) a pokračujte S6.8.

## Příprava na PC (nehodnotí se)

1. Na PC se přihlaste společným účtem organizátora.
2. V dalších oknech otevřete PDF kartiček stanovišť a PDF lístků 0049–0060.

## Kroky

| Krok | Cíl | Kontrola | A–E |
|---|---|---|---|
| S6.1 | Organizátor (PC): přidat do losování dnešní kolo – za 10–15 minut, s možností losovat náhradníka – a k němu 5 cen. | V rozpisu kol je dnešní kolo s vaším časem, u něj 5 cen (nebo cena s 5 kusy). | |
| S6.2 | Organizátor (PC): pustit losování na plátno, aby lidé v sále viděli výherce. | Na PC je přes celou obrazovku promítání („Losování brzy začne“). | |
| S6.3 | Moderátor (T-A): přihlásit se na stanoviště moderátora a najít své kolo. | Stránka moderátora s vaším kolem a „Účastníků s platným losem: …“. | |
| S6.4 | Vylosovat první cenu kola a ohlásit výherce. | Na T-A i na promítání (do pár sekund) jméno výherce a cena. | |
| S6.5 | Výherce se do minuty nepřihlásil. Vylosovat za něj náhradníka. | Původní výhra propadla, je vylosovaný náhradník; promítání se přepne. | |
| S6.6 | T-C: vy jste ten vylosovaný návštěvník. Přihlásit se jako on a otevřít jeho vstupenku. | Na T-C (nebo v anonymním okně PC) je vstupenka výherce. | |
| S6.7 | Výdej výher (T-B): předat výherci cenu a ověřit, že ji nejde předat podruhé. | „Výhra předána.“; druhý sken „Žádná nepřevzatá výhra.“ | |
| S6.8 | Losovat další ceny, dokud nevyhraje papírový lístek. Výherce bez mobilu ohlásit tak, aby se přihlásil. | Výherce „Lístek č. 01xx“; ohlášené číslo lístku. | |
| S6.9 | Výdej výher (T-B): návštěvník přinesl ústřižek vylosovaného lístku – předat mu cenu. | Výhra lístku předána. | |
| S6.10 | Najít, kdo už vyhrál – v tomto kole a v celém losování. | Seznam výherců se stavem převzato / nepřevzato / propadlo. | |
| S6.11 | Podívat se i na kola z jiných dní (i kola ostatních testerů). | Moderátor vidí všechna kola losování; pak zpět jen dnešní. | |

## Nápovědy

| Krok | Nápověda 1 – kde hledat | Nápověda 2 – postup |
|---|---|---|
| S6.1 | Kola a ceny jsou v detailu losování ve správě veletrhu. | Můj účet → Administrace → Administrace veletrhu → Veletrh → **Losování** → losování simulace → Rozpis kol: dnešní datum, čas, druh **Losování návštěvníků**, náhradník → **Přidat kolo**; Ceny: název, počet kusů, kolo = vaše nové kolo → přidat. |
| S6.2 | Promítání se zapíná v detailu losování; odkaz se ukáže jen jednou. | Detail losování → **Nový odkaz na promítání** → otevřít odkaz v novém okně PC → celá obrazovka (F11). Nový odkaz zruší předchozí: hraje-li týž den S6 i jiný tester, jeho promítání se zastaví – domluvte se. |
| S6.3 | Kartička moderátora přihlásí stejně jako ostatní kartičky. | Fotoaparát T-A → QR kartičky Moderátor na PC → **Přihlásit na stanoviště** → **Losování** → kolo (tlačítko s datem a časem). |
| S6.4 | Tlačítko losování je na stránce kola. Losovat lze hned, nemusíte čekat na čas kola. | **Losovat další cenu** → přečíst nahlas jméno a cenu („Dostavte se prosím na pódium.“). |
| S6.5 | U výherce je tlačítko pro nepřítomného (jen v kole s náhradníkem). | **Nedostavil se – losovat náhradníka**. Když tlačítko chybí, kolo nemá náhradníka – opravte kolo (S6.1) a zapište do poznámky. |
| S6.6 | Výherce je jeden z návštěvníků `sim.navstevnik.NNN@example.test`; e-mail zjistíte na výdeji výher. Přihlašuje se odkazem. | T-B: kartička Výdej výher → Skener → **Vyhledat návštěvníka (bez telefonu)** → jméno výherce → e-mail (je-li jmen víc, ten s nepřevzatou výhrou). T-C: Přihlásit → **Poslat přihlašovací odkaz** (ten e-mail) → odkaz ze schránky `<web>/authmail/schranky` (zkopírovat adresu) → **Přihlásit se** → Můj účet → Moje vstupenka. |
| S6.7 | Výdej výher skenuje vstupenku a ukáže nepřevzaté výhry. | T-B: **Skener** → **Zapnout kameru** → vstupenka na T-C → „Nepřevzaté výhry: 1“ → **Předat výhru**; pak naskenovat znovu. |
| S6.8 | Lístek se vyvolává číslem – návštěvník nemá na sebe kontakt. | **Losovat další cenu** opakovaně, dokud výherce není „Lístek č. …“; ohlásit číslo lístku. |
| S6.9 | Ústřižek se skenuje stejně jako vstupenka. | T-B: Skener → QR ústřižku s vylosovaným číslem z PDF lístků 0049–0060 na PC (nebo **Kód ručně**: číslo) → **Předat výhru**. |
| S6.10 | Výherce ukazuje moderátor i výdej výher. | Moderátor: pod kolem „Vylosovaní v tomto kole“ a „Vylosovaní v celém losování“; výdej výher: **Historie vylosovaných**. |
| S6.11 | Nad tlačítky kol je volba, která kola se ukazují. | Moderátor → **Všechna kola losování**; zpět **Jen dnešní kola losování**. |
