-- Simulace veletrhu: sada testovacích návštěvníků – DB auth (krok 1 ze 2, pak navstevnici-2-events-vytvorit.sql).
-- Spouštět v DB auth testovací domény (phpMyAdmin / mysql), NE na produkci. MySQL 8 i MariaDB 10.2+.
--
-- Vznikne @pocet účtů sim_navstevnik_001 … s rolí visitor, potvrzenou registrací a bez hesla:
-- přihlašují se odkazem z e-mailu (Přihlášení → přihlašovací odkaz), e-maily jdou do testovacího režimu pošty.
-- Volitelně (@se_souhlasem = 1) s udělením souhlasu C1 (visitor_data) – jinak je web po přihlášení vyzve k souhlasu.
-- Opakované spuštění nevadí: existující účty se přeskočí (INSERT IGNORE). Smazání: navstevnici-*-smazat.sql.

SET @pocet = 200;                         -- 1 až 999
SET @domena = 'example.test';             -- e-mail: sim.navstevnik.001@<domena>
SET @se_souhlasem = 1;                    -- 1 = souhlas C1 udělen, 0 = bez souhlasu
-- @verze_souhlasu = verze souhlasu C1, krok 1 (purpose 'visitor_data' = ConsentConfig::VISITOR_DATA – souhlas se zpracováním
--                    osobních údajů po registraci a při přihlášení). Hodnota je v app/Site/NajdiSi/ConfigurationConsent.php,
--                    consentTexts() → 'purposes' → 'visitor_data' → 'version' (k 28. 12. 2026 '2027-01-v1').
--                    Musí souhlasit přesně, jinak web návštěvníka po přihlášení vyzve k souhlasu s „novými podmínkami“
--                    a firmy na stánku jeho údaje neuvidí. Musí být stejná v obou skriptech (auth i events).
SET @verze_souhlasu = '2027-01-v1';

DROP TEMPORARY TABLE IF EXISTS sim_n;
CREATE TEMPORARY TABLE sim_n (n INT NOT NULL PRIMARY KEY, login VARCHAR(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL, email VARCHAR(100) NOT NULL);
INSERT INTO sim_n (n, login, email)
  SELECT k.n, CONCAT('sim_navstevnik_', LPAD(k.n, 3, '0')), CONCAT('sim.navstevnik.', LPAD(k.n, 3, '0'), '@', @domena)
  FROM (SELECT a.d + 10 * b.d + 100 * c.d AS n
        FROM (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a,
             (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) b,
             (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) c) k
  WHERE k.n BETWEEN 1 AND LEAST(@pocet, 999);

INSERT IGNORE INTO login (login_name) SELECT login FROM sim_n;

-- registrace potvrzená, bez hesla (password_hash '' = bez hesla, jako po dokončení registrace bez hesla)
INSERT IGNORE INTO registration (login_name_fk, password_hash, email, email_time, confirmed, uid, info, created)
  SELECT login, '', email, NOW(), NOW(), CONCAT('sim', LPAD(n, 3, '0'), LEFT(MD5(CONCAT(login, RAND())), 10)), NULL, NOW() FROM sim_n;

INSERT IGNORE INTO credentials (login_name_fk, password_hash, role_fk) SELECT login, '', 'visitor' FROM sim_n;

INSERT IGNORE INTO login_profile (login_name_fk, display_name, origin) SELECT login, NULL, 'self' FROM sim_n;

-- souhlas C1 krok 1 (jen u účtů, které ho ještě nemají)
INSERT INTO consent_event (login_name_fk, purpose, version, action, detail)
  SELECT s.login, 'visitor_data', @verze_souhlasu, 'granted', 'simulace'
  FROM sim_n s
  WHERE @se_souhlasem = 1
    AND NOT EXISTS (SELECT 1 FROM consent_event e WHERE e.login_name_fk = s.login AND e.purpose = 'visitor_data');

SELECT COUNT(*) AS navstevniku_sim FROM credentials WHERE login_name_fk LIKE 'sim\_navstevnik\_%';
DROP TEMPORARY TABLE sim_n;
