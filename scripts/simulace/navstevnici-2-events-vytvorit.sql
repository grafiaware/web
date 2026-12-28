-- Simulace veletrhu: sada testovacích návštěvníků – DB events (krok 2 ze 2, po navstevnici-1-auth-vytvorit.sql).
-- Spouštět v DB events testovací domény, NE na produkci. MySQL 8 i MariaDB 10.2+.
--
-- Pro účty sim_navstevnik_001 … (stejný @pocet jako v auth):
--  - řádek events.login (role visitor) a profil se jménem, příjmením, telefonem, vzděláním a dovednostmi,
--  - zrcadlo souhlasu C1 (@se_souhlasem = 1 – musí odpovídat skriptu auth), aby firmy na stánku viděly údaje,
--  - volitelně zapojení do losování @losovani_id (los „registrace“) a vydaný los na dnešek (jako po skenu u vchodu),
--    aby losování mělo z koho losovat. @losovani_id = NULL → bez losování.
-- Jména se opakují (výběr ze seznamů), čísla účtů ne. Opakované spuštění nevadí. Smazání: navstevnici-*-smazat.sql.

SET @pocet = 200;
SET @se_souhlasem = 1;
-- @verze_souhlasu = verze souhlasu C1, krok 1 (purpose 'visitor_data' = ConsentConfig::VISITOR_DATA – souhlas se zpracováním
--                    osobních údajů po registraci a při přihlášení). Hodnota je v app/Site/NajdiSi/ConfigurationConsent.php,
--                    consentTexts() → 'purposes' → 'visitor_data' → 'version' (k 28. 12. 2026 '2027-01-v1').
--                    Musí souhlasit přesně, jinak web návštěvníka po přihlášení vyzve k souhlasu s „novými podmínkami“
--                    a firmy na stánku jeho údaje neuvidí. Musí být stejná v obou skriptech (auth i events).
SET @verze_souhlasu = '2027-01-v1';
-- @losovani_id = lottery.id losování, do kterého se návštěvníci zapojí (DB events, tabulka lottery; zjistíte dotazem
--                 SELECT id, name, test FROM lottery; nebo z adresy nastavení losování events/v1/lottery/<id>).
--                 Losování může být ostré i zkušební (skript zapojí návštěvníky přímo, bez ankety).
--                 NULL = návštěvníky do losování nezapojovat.
SET @losovani_id = NULL;
-- @los_dni = na kolik dní vydat los (od dneška 0:00 do posledního dne 23:59), jako po skenu u vchodu – návštěvníci
--            hrají ve všech kolech v tomto období a skript není třeba spouštět každý den. Výchozí 14 = celé kolo
--            testů z domova (testeři v různé dny). Losování bere účastníky podle času kola v platnosti losu.
--            0 = jen zapojení, los vydá až obsluha skenem.
SET @los_dni = 14;

DROP TEMPORARY TABLE IF EXISTS sim_n;
CREATE TEMPORARY TABLE sim_n (n INT NOT NULL PRIMARY KEY, login VARCHAR(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL);
INSERT INTO sim_n (n, login)
  SELECT k.n, CONCAT('sim_navstevnik_', LPAD(k.n, 3, '0'))
  FROM (SELECT a.d + 10 * b.d + 100 * c.d AS n
        FROM (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a,
             (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) b,
             (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) c) k
  WHERE k.n BETWEEN 1 AND LEAST(@pocet, 999);

INSERT IGNORE INTO login (login_name, deleted_due_to_auth, auth_role) SELECT login, 0, 'visitor' FROM sim_n;

-- liché číslo = žena, sudé = muž; jména a příjmení ze seznamů (20 a 20)
INSERT IGNORE INTO visitor_profile (login_login_name, prefix, name, surname, postfix, phone, cv_education_text, cv_skills_text)
  SELECT login, NULL,
    IF(n % 2 = 1,
       ELT(1 + (n DIV 2) % 20, 'Jana','Eva','Lucie','Petra','Kateřina','Tereza','Veronika','Martina','Lenka','Hana','Klára','Barbora','Markéta','Zuzana','Michaela','Alena','Simona','Monika','Adéla','Nikola'),
       ELT(1 + (n DIV 2) % 20, 'Jan','Petr','Tomáš','Martin','Jakub','Lukáš','Ondřej','David','Michal','Pavel','Jiří','Filip','Vojtěch','Adam','Matěj','Josef','Karel','Roman','Daniel','Marek')),
    IF(n % 2 = 1,
       ELT(1 + (n * 7) % 20, 'Nováková','Svobodová','Novotná','Dvořáková','Černá','Procházková','Kučerová','Veselá','Horáková','Němcová','Marková','Pokorná','Pospíšilová','Hájková','Králová','Jelínková','Růžičková','Benešová','Fialová','Sedláčková'),
       ELT(1 + (n * 7) % 20, 'Novák','Svoboda','Novotný','Dvořák','Černý','Procházka','Kučera','Veselý','Horák','Němec','Marek','Pokorný','Pospíšil','Hájek','Král','Jelínek','Růžička','Beneš','Fiala','Sedláček')),
    NULL,
    CONCAT('+420 777 ', LPAD(n, 3, '0'), ' ', LPAD((n * 37) % 1000, 3, '0')),
    ELT(1 + n % 5, 'Střední odborné vzdělání s výučním listem', 'Střední vzdělání s maturitou', 'Vyšší odborné vzdělání',
        'Vysokoškolské – bakalář', 'Vysokoškolské – magistr'),
    ELT(1 + n % 6, 'Řidičský průkaz B, MS Office', 'Angličtina B2, práce s PC', 'Svářečský průkaz, VZV',
        'Účetnictví, Pohoda', 'Programování (PHP, JavaScript)', 'Komunikace se zákazníky, prodej')
  FROM sim_n;

-- zrcadlo souhlasu C1 z auth (jinak firma na stánku uvidí jen „Návštěvník č. …“)
INSERT INTO visitor_consent_event (login_login_name_fk, purpose, version, action, created)
  SELECT s.login, 'visitor_data', @verze_souhlasu, 'granted', NOW()
  FROM sim_n s
  WHERE @se_souhlasem = 1
    AND NOT EXISTS (SELECT 1 FROM visitor_consent_event e WHERE e.login_login_name_fk = s.login AND e.purpose = 'visitor_data');

-- losování: los za zapojení (jako LotteryService::join, bez ankety) a vydaný los na @los_dni dní
INSERT IGNORE INTO lottery_ticket (lottery_id_fk, login_login_name_fk, reason)
  SELECT @losovani_id, login, 'registrace' FROM sim_n WHERE @losovani_id IS NOT NULL;

-- opakované spuštění nastaví platnost znovu od dneška; los, který mezitím vydala nebo prodloužila obsluha
-- skenem (issued_by <> 'simulace'), se nemění
INSERT INTO lottery_presence (lottery_id_fk, login_login_name_fk, issued, issued_by, eligible_from, valid_until)
  SELECT @losovani_id, login, NOW(), 'simulace', CONCAT(CURDATE(), ' 00:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL @los_dni - 1 DAY), ' 23:59:59')
  FROM sim_n WHERE @losovani_id IS NOT NULL AND @los_dni > 0
  ON DUPLICATE KEY UPDATE
    eligible_from = IF(issued_by = 'simulace', CONCAT(CURDATE(), ' 00:00:00'), eligible_from),
    valid_until = IF(issued_by = 'simulace', CONCAT(DATE_ADD(CURDATE(), INTERVAL @los_dni - 1 DAY), ' 23:59:59'), valid_until);

SELECT (SELECT COUNT(*) FROM visitor_profile WHERE login_login_name LIKE 'sim\_navstevnik\_%') AS profilu_sim,
       (SELECT COUNT(*) FROM lottery_ticket WHERE login_login_name_fk LIKE 'sim\_navstevnik\_%') AS losu_sim,
       (SELECT COUNT(*) FROM lottery_presence WHERE login_login_name_fk LIKE 'sim\_navstevnik\_%') AS vydanych_losu_sim;
DROP TEMPORARY TABLE sim_n;
