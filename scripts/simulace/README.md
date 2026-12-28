# Simulace veletrhu – pomocné skripty

Jen pro testovací doménu, ne pro produkci. Všechny skripty běží na MySQL 8 i MariaDB 10.2+.

## Sada testovacích návštěvníků

Losování, stánky a přehledy potřebují „dav“ registrovaných návštěvníků. Skripty založí účty `sim_navstevnik_001` …
(výchozí 200) s rolí `visitor`, bez hesla, s potvrzenou registrací, profilem a volitelně souhlasem C1 a zapojením
do losování.

Přihlášení za takového návštěvníka (např. výherce v S6):
1. Přihlášení → „Poslat přihlašovací odkaz“ na `sim.navstevnik.NNN@example.test`.
2. Otevřít `…/authmail/schranky`, schránku `sim.navstevnik.NNN@example.test` a v ní poslední zprávu; po použití ji zaškrtnout „zpráva přečtena“.
3. Zkopírovat adresu odkazu a vložit ji do adresního řádku prohlížeče na panelu s už otevřeným webem.

| Pořadí | Skript | DB |
|---|---|---|
| 1 | `navstevnici-1-auth-vytvorit.sql` | auth |
| 2 | `navstevnici-2-events-vytvorit.sql` | events |
| smazání 1 | `navstevnici-smazat-events.sql` | events |
| smazání 2 | `navstevnici-smazat-auth.sql` | auth |

Parametry jsou na začátku skriptů (`@pocet`, `@se_souhlasem`, `@verze_souhlasu`, `@losovani_id`, `@los_platny_dnes`).

- **Stejné hodnoty v obou DB:** `@pocet` a `@se_souhlasem` musí být v obou skriptech stejné.
- **Verze souhlasu:** `@verze_souhlasu` musí odpovídat `ConfigurationConsent` → `purposes.visitor_data.version`.
- **Opakované spuštění:** založení lze spustit znovu, např. s jiným `@losovani_id`, nebo další den, aby návštěvníci měli vydaný los platný i ten den.
- **Co smaže mazání:** všechno, co návštěvníci `sim_` během simulace vytvořili (profily, dokumenty, zájmy, skeny, kontakty u stánků, losy, výhry, souhlasy). Ostatní účty se nezmění.

Ověřeno lokálně na MariaDB 10.11 (schéma z migrací): založení, opakované založení, smazání se zachováním jiného účtu.
