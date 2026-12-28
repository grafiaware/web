# S7 – Organizátor během a po veletrhu

- **Role:** organizátor – společný účet `events_administrator`; pro S7.5 společný účet media manažera
- **Zařízení:** PC nebo T-A
- **Předpoklad:** proběhly S3–S6 (aspoň jedním testerem) – jsou skeny, kontakty ze stánků a výherci; stanoviště
  „Konec dne – T1“ … „T4“ z S0 (každý tester své); PDF kartiček na PC
- **Doba:** asi 45 minut

Situace: Veletrh běží a vedení se ptá, jak to jde. Po skončení máte vyřídit nevyzvednuté výhry a uzavřít den.

## Kroky

| Krok | Cíl | Kontrola | A–E |
|---|---|---|---|
| S7.1 | Zjistit, kolik lidí dnes prošlo vchodem a kolik skenů bylo na stáncích. | Přehled skenů podle stanovišť a hodin s dnešními čísly. | |
| S7.2 | Podívat se na kontakty, které firmy na stáncích nasbíraly. | Seznam kontaktů všech stánků, lze vybrat jednu firmu. | |
| S7.3 | Zjistit, které výhry si nikdo nevyzvedl, a dostat jejich seznam s kontakty. | Seznam výherců se stavem; stažený soubor (CSV) nevyzvednutých výher s e-mailem nebo číslem lístku. | |
| S7.4 | Zjistit, kolik návštěvníků dalo souhlas se zpracováním údajů a kolik jich čeká na smazání údajů. | Stránka souhlasů s počty platných souhlasů a „Čeká na smazání: …“. | |
| S7.5 | (media manažer) Zjistit, odkud se lidé registrovali – kolik registrací přišlo z QR kódu na monitoru (S1). | U odkazu monitoru počet návštěv a registrací podle kanálu. | |
| S7.6 | Konec dne: zařídit, aby ztracená kartička vašeho stanoviště „Konec dne – T…“ už nikoho nepřihlásila. | Stanoviště je zneplatněné; jeho kartička (z PDF na PC) při skenu hlásí, že neplatí. | |

## Nápovědy

| Krok | Nápověda 1 – kde hledat | Nápověda 2 – postup |
|---|---|---|
| S7.1 | Správa veletrhu, skupina Veletrh. | Můj účet → Administrace → Administrace veletrhu → Veletrh → **Přehled skenů** → „Ostré“ / „Zkušební“ (podle dne simulace). |
| S7.2 | Stejná skupina jako přehled skenů. | Administrace → Veletrh → **Kontakty ze stánků** → filtr podle firmy. |
| S7.3 | Výhry jsou v detailu losování. | Administrace → Veletrh → **Losování** → losování → **Výhry** → **Export nevyzvednutých (CSV)**. |
| S7.4 | Souhlasy jsou ve správě veletrhu. | Administrace → Veletrh → **Souhlasy návštěvníků** → Platné souhlasy, Smazání údajů po lhůtě. Tlačítka „Provést e-maily a smazání po lhůtě“ nepoužívejte. |
| S7.5 | Odkazy s měřením spravuje media manažer. | Přihlásit účtem media manažera → Administrace → **Odkazy a zdroje registrací** → odkaz QR na monitoru → návštěvy a registrace podle kanálu. |
| S7.6 | Stanoviště se spravují v Obsluze veletrhu. | Administrace → Přidělování rolí → **Obsluha veletrhu** → vaše stanoviště „Konec dne – T…“ → **Zneplatnit** → potvrdit; pak naskenovat jeho kartičku telefonem z PDF na PC. **Jen vaše stanoviště** – ostatní kartičky ještě potřebují další testeři. |
