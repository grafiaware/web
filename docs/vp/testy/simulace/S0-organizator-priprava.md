# S0 – Organizátor připraví veletrh

- **Role:** organizátor – společný účet `events_administrator`
- **Zařízení:** PC (hlavně), telefon pro kontrolu kartičky
- **Kdy:** jednou na začátku kola, den nebo aspoň hodinu před ostatními scénáři; jeden tester
- **Doba:** asi 1 hodina
- **Výsledek pro ostatní:** stanoviště, kartičky (PDF), losování s dnešními koly, PDF lístků, odkaz na promítání,
  adresa monitoru s QR

Situace: Jste organizátor. Do veletrhu zbývá pár dní a máte připravit vše, co bude potřeba v den akce.
Firmy, pozice a program už jsou v systému.

## Kroky

| Krok | Cíl | Kontrola | A–E |
|---|---|---|---|
| S0.1 | Dostat se do správy veletrhu. | Vidíte stránku se seznamem oblastí správy (program, firmy, veletrh). | |
| S0.2 | Ověřit, že každá testovací firma (z loňska – letos ji převezme zástupce v S2) má přiřazeného svého zástupce. | U každé testovací firmy je jako zástupce účet jednoho testera. | |
| S0.3 | Připravit stanoviště obsluhy: vchod, infostánek, výdej výher, moderátor losování a navíc „Konec dne – test“ (druh vchod). Ke každému testerovi založit osobu obsluhy se jménem a čtyřmístným PINem. | Stanoviště a jména jsou v seznamu, u jmen je nastavený PIN. | |
| S0.4 | Vytisknout přihlašovací kartičky všech stanovišť pro všechny testery – několik kartiček na jeden list A4. | Máte PDF s kartičkami (více na stránce, s řeznými značkami). Jednu kartičku naskenujte telefonem: otevře se stránka přihlášení na stanoviště. | |
| S0.5 | Připravit losování o ceny: dnes dvě kola s odstupem 20–30 minut, v každém kole aspoň 5 cen, krátká anketa (aspoň jedna otázka) a zapojit se jde od dneška. | Losování je otevřené, v rozpisu dvě dnešní kola, u cen počty kusů. | |
| S0.6 | Připravit papírové anketní lístky pro návštěvníky bez mobilu: aspoň 150 lístků, stáhnout je jako PDF k tisku. | Lístky 0001–0150 existují; PDF se stáhlo a má na každém lístku ústřižek s QR a velkým číslem. | |
| S0.7 | Zkontrolovat program: v den simulace jsou zveřejněné akce, na které se lze přihlásit. | Ve veřejném programu jsou dnešní akce. | |
| S0.8 | Připravit promítání losování na plátno a odkaz předat moderátorovi. | Na druhém okně / PC je obrazovka promítání („Losování brzy začne“); odkaz máte uložený a předaný. | |
| S0.9 | Na monitoru (PC) zobrazit velký QR kód, kterým se lidé zaregistrují. | Na celé obrazovce QR s nadpisem; naskenovaný QR otevře web s oknem registrace. | |

## Nápovědy

| Krok | Nápověda 1 – kde hledat | Nápověda 2 – postup |
|---|---|---|
| S0.1 | Po přihlášení hledejte u svého účtu v hlavičce. | Kolečko s iniciálami vpravo nahoře (Můj účet) → **Administrace**. |
| S0.2 | Správa firem a jejich zástupců. | Administrace → Administrace veletrhu → Firmy a zástupci → **Zástupci firem**. |
| S0.3 | Obsluha veletrhu je u správy účtů. | Administrace → Přidělování rolí → **Obsluha veletrhu** → oddíl Stanoviště: název, druh → **Založit stanoviště**; oddíl Jména obsluhy: jméno, PIN (4 číslice) → **Přidat jméno**. |
| S0.4 | Kartičky se tisknou na stejné stránce jako stanoviště. Nová kartička zruší starou. | Obsluha veletrhu → **Nová sada kartiček (všechna aktivní stanoviště)** → potvrdit → „Počet kartiček na stránce A4“ (např. 10) → **Stáhnout PDF**. Kartičky se zobrazí jen teď – PDF hned uložte. |
| S0.5 | Losování je ve správě veletrhu ve skupině Veletrh. | Administrace → Administrace veletrhu → Veletrh → **Losování** → Nové losování (název) → v detailu: Údaje losování (zapojit se od – do, stav otevřeno) → Uložit; Rozpis kol: dvě dnešní kola; Ceny: ceny s počtem kusů; Anketa: otázka. |
| S0.6 | Lístky patří ke konkrétnímu losování. | Detail losování → **Papírové lístky** → **Nová sada lístků** (150) → **Stáhnout PDF** (rozsah 1–150, 4 lístky na A4). |
| S0.7 | Program je veřejná stránka webu; správa je ve skupině Program. | Veřejně: menu webu → Program. Správa: Administrace → Program → **Eventy** (datum, zveřejnit). |
| S0.8 | Promítání se zapíná v nastavení losování. | Detail losování → **Nový odkaz na promítání** → odkaz a QR se zobrazí jen jednou – zkopírujte ho, otevřete na PC u „projektoru“ a pošlete moderátorovi (S6). |
| S0.9 | Stránka pro monitor má vlastní adresu. | Na PC otevřete `<web>/auth/v1/qrimage/register` a dejte prohlížeč na celou obrazovku (F11). |
