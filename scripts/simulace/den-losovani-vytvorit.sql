-- Simulace veletrhu: losování na jeden den – DB events. Jen testovací doména, NE produkce.
-- MySQL 8 i MariaDB 10.2+. Potřebuje migraci D2 20261230000001_d2_round_kind (sloupec lottery_round.kind).
--
-- Založí (nebo doplní) OSTRÉ losování pro den @den:
--  - stav otevřeno, zapojit se lze jen v den @den (0:00–23:59),
--  - kola „Losování návštěvníků“ každou hodinu od @od_hodiny do @do_hodiny, v každém @vyhercu cen s názvem
--    „1. cena v 10 hodin“, „2. cena v 10 hodin“ … (cena = 1 kus, pořadí losování podle čísla ceny), s náhradníkem,
--  - kola „Hra stánků“ každou hodinu od @hra_od_hodiny do @hra_do_hodiny (NULL = bez hry stánků), ceny
--    „1. cena hry stánků v 10 hodin“ …,
--  - anketu: „Pohlaví“ (muž / žena / neřeknu) a „Chcete vyhrát?“ (Ano / Ne / Nemůžu se rozhodnout), obě povinné,
--  - dav: návštěvníky sim_navstevnik_001 … @pocet zapojí (s náhodnými odpověďmi ankety), dá jim los na celý den @den
--    a 1–3 losy do hry stánků (jako by navštívili 1–3 stánky). Účty musí existovat
--    (navstevnici-1-auth-vytvorit.sql a navstevnici-2-events-vytvorit.sql s @losovani_id = NULL a stejným @pocet).
--
-- Opakované spuštění se stejným @den nic nezdvojí: losování se najde podle názvu, kola podle času a druhu,
-- ceny podle názvu, otázky podle textu. Dav se jen doplní.
-- Spusťte jednou pro každý den (2. 1., 3. 1.). Papírové lístky pak vytvořte v administraci a los lístkům davu
-- vydejte skriptem den-listky-vydat-los.sql.
--
-- Pozor na pravidla losu (ConfigurationEvents::lottery()['presence']): los vydaný obsluhou u vchodu hraje nejdřív
-- v kole za 30 min a nejvýš ve 2 nejbližších kolech (při kolech každou hodinu tedy asi 2 hodiny). Dav má los na celý
-- den. Chcete-li, aby tester hrál ve všech dalších kolech dne, přidejte na serveru do sekce 'simulace'
-- 'lottery' => ['presence' => ['issueRounds' => 14]].

SET @den = '2027-01-02';                  -- RRRR-MM-DD
SET @nazev = CONCAT('Losování návštěvníků ', DATE_FORMAT(@den, '%e. %c. %Y'));
SET @od_hodiny = 10;
SET @do_hodiny = 23;
SET @vyhercu = 3;                         -- cen (výherců) v kole
SET @nahradnik = 1;                       -- 1 = v kole se losuje náhradník za nepřítomného
SET @hra_od_hodiny = 10;                  -- hra stánků: NULL = bez kol hry stánků
SET @hra_do_hodiny = 23;
SET @hra_vyhercu = 3;
SET @pocet = 50;                          -- dav: sim_navstevnik_001 … (42 cen za den ve hře návštěvníků → aspoň 50)

-- 1) losování
INSERT INTO lottery (name, description, status, join_from, join_until, test)
  SELECT @nazev, 'Simulace veletrhu – losování jednoho dne.', 'open',
         CONCAT(@den, ' 00:00:00'), CONCAT(@den, ' 23:59:59'), 0
  FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM lottery WHERE name = @nazev);
SET @losovani_id = (SELECT id FROM lottery WHERE name = @nazev ORDER BY id LIMIT 1);

-- hodiny 0–23 a čísla cen 1–9
DROP TEMPORARY TABLE IF EXISTS sim_h;
CREATE TEMPORARY TABLE sim_h (h INT NOT NULL PRIMARY KEY);
INSERT INTO sim_h (h) SELECT a.d + 10 * b.d FROM
  (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a,
  (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2) b
  WHERE a.d + 10 * b.d <= 23;
DROP TEMPORARY TABLE IF EXISTS sim_k;
CREATE TEMPORARY TABLE sim_k (k INT NOT NULL PRIMARY KEY);
INSERT INTO sim_k (k) VALUES (1), (2), (3), (4), (5), (6), (7), (8), (9);

-- 2) kola
INSERT INTO lottery_round (lottery_id_fk, draw_at, kind, substitute)
  SELECT @losovani_id, CONCAT(@den, ' ', LPAD(h, 2, '0'), ':00:00'), 'navstevnici', @nahradnik
  FROM sim_h s WHERE s.h BETWEEN @od_hodiny AND @do_hodiny
    AND NOT EXISTS (SELECT 1 FROM lottery_round r WHERE r.lottery_id_fk = @losovani_id AND r.kind = 'navstevnici'
                      AND r.draw_at = CONCAT(@den, ' ', LPAD(s.h, 2, '0'), ':00:00'));
INSERT INTO lottery_round (lottery_id_fk, draw_at, kind, substitute)
  SELECT @losovani_id, CONCAT(@den, ' ', LPAD(h, 2, '0'), ':00:00'), 'hra-stanku', @nahradnik
  FROM sim_h s WHERE @hra_od_hodiny IS NOT NULL AND s.h BETWEEN @hra_od_hodiny AND @hra_do_hodiny
    AND NOT EXISTS (SELECT 1 FROM lottery_round r WHERE r.lottery_id_fk = @losovani_id AND r.kind = 'hra-stanku'
                      AND r.draw_at = CONCAT(@den, ' ', LPAD(s.h, 2, '0'), ':00:00'));

-- 3) ceny (1 kus, pořadí = číslo ceny)
INSERT INTO lottery_prize (lottery_id_fk, round_id_fk, name, quantity, priority)
  SELECT @losovani_id, r.id, CONCAT(k.k, '. cena v ', HOUR(r.draw_at), ' hodin'), 1, k.k
  FROM lottery_round r JOIN sim_k k ON k.k <= @vyhercu
  WHERE r.lottery_id_fk = @losovani_id AND r.kind = 'navstevnici'
    AND NOT EXISTS (SELECT 1 FROM lottery_prize p WHERE p.round_id_fk = r.id
                      AND p.name = CONCAT(k.k, '. cena v ', HOUR(r.draw_at), ' hodin'));
INSERT INTO lottery_prize (lottery_id_fk, round_id_fk, name, quantity, priority)
  SELECT @losovani_id, r.id, CONCAT(k.k, '. cena hry stánků v ', HOUR(r.draw_at), ' hodin'), 1, k.k
  FROM lottery_round r JOIN sim_k k ON k.k <= @hra_vyhercu
  WHERE r.lottery_id_fk = @losovani_id AND r.kind = 'hra-stanku'
    AND NOT EXISTS (SELECT 1 FROM lottery_prize p WHERE p.round_id_fk = r.id
                      AND p.name = CONCAT(k.k, '. cena hry stánků v ', HOUR(r.draw_at), ' hodin'));

-- 4) anketa (na webu i na papírovém lístku)
INSERT INTO lottery_question (lottery_id_fk, position, text, type, options, required)
  SELECT @losovani_id, 1, 'Pohlaví', 'single', CONCAT('muž', CHAR(10), 'žena', CHAR(10), 'neřeknu'), 1
  FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM lottery_question WHERE lottery_id_fk = @losovani_id AND text = 'Pohlaví');
INSERT INTO lottery_question (lottery_id_fk, position, text, type, options, required)
  SELECT @losovani_id, 2, 'Chcete vyhrát?', 'single', CONCAT('Ano', CHAR(10), 'Ne', CHAR(10), 'Nemůžu se rozhodnout'), 1
  FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM lottery_question WHERE lottery_id_fk = @losovani_id AND text = 'Chcete vyhrát?');
SET @q1 = (SELECT id FROM lottery_question WHERE lottery_id_fk = @losovani_id AND text = 'Pohlaví' ORDER BY id LIMIT 1);
SET @q2 = (SELECT id FROM lottery_question WHERE lottery_id_fk = @losovani_id AND text = 'Chcete vyhrát?' ORDER BY id LIMIT 1);

-- 5) dav: existující účty sim_navstevnik_001 … @pocet
DROP TEMPORARY TABLE IF EXISTS sim_d;
CREATE TEMPORARY TABLE sim_d (n INT NOT NULL PRIMARY KEY, login VARCHAR(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL);
INSERT INTO sim_d (n, login)
  SELECT CAST(SUBSTRING(login_name, 16) AS UNSIGNED), login_name FROM login
  WHERE login_name LIKE 'sim\_navstevnik\_%' AND CAST(SUBSTRING(login_name, 16) AS UNSIGNED) BETWEEN 1 AND @pocet;

INSERT IGNORE INTO lottery_ticket (lottery_id_fk, login_login_name_fk, reason)
  SELECT @losovani_id, login, 'registrace' FROM sim_d;
-- losy do hry stánků: 1–3 podle čísla návštěvníka (váha v kolech hry stánků)
INSERT IGNORE INTO lottery_ticket (lottery_id_fk, login_login_name_fk, reason)
  SELECT @losovani_id, d.login, CONCAT('stanek-', k.k) FROM sim_d d JOIN sim_k k ON k.k <= 1 + MOD(d.n, 3)
  WHERE @hra_od_hodiny IS NOT NULL;
-- odpovědi ankety (rozložené podle čísla návštěvníka; INSERT IGNORE = existující odpověď zůstane)
INSERT IGNORE INTO lottery_answer (question_id_fk, login_login_name_fk, answer)
  SELECT @q1, login, ELT(1 + MOD(n, 3), 'muž', 'žena', 'neřeknu') FROM sim_d;
INSERT IGNORE INTO lottery_answer (question_id_fk, login_login_name_fk, answer)
  SELECT @q2, login, ELT(1 + MOD(n * 7, 3), 'Ano', 'Ne', 'Nemůžu se rozhodnout') FROM sim_d;
-- los na celý den @den (jako by prošli vchodem těsně po půlnoci – platí i pro hru stánků téhož dne)
INSERT INTO lottery_presence (lottery_id_fk, login_login_name_fk, issued, issued_by, eligible_from, valid_until)
  SELECT @losovani_id, login, CONCAT(@den, ' 00:00:01'), 'simulace', CONCAT(@den, ' 00:00:00'), CONCAT(@den, ' 23:59:59')
  FROM sim_d
  ON DUPLICATE KEY UPDATE
    issued = IF(issued_by = 'simulace', CONCAT(@den, ' 00:00:01'), issued),
    eligible_from = IF(issued_by = 'simulace', CONCAT(@den, ' 00:00:00'), eligible_from),
    valid_until = IF(issued_by = 'simulace', CONCAT(@den, ' 23:59:59'), valid_until);

-- kontrola
SELECT @losovani_id AS losovani_id, @nazev AS nazev,
       (SELECT COUNT(*) FROM lottery_round WHERE lottery_id_fk = @losovani_id AND kind = 'navstevnici') AS kol_navstevniku,
       (SELECT COUNT(*) FROM lottery_round WHERE lottery_id_fk = @losovani_id AND kind = 'hra-stanku') AS kol_hry,
       (SELECT COUNT(*) FROM lottery_prize WHERE lottery_id_fk = @losovani_id) AS cen,
       (SELECT COUNT(*) FROM lottery_question WHERE lottery_id_fk = @losovani_id) AS otazek,
       (SELECT COUNT(*) FROM lottery_presence WHERE lottery_id_fk = @losovani_id AND issued_by = 'simulace'
          AND login_login_name_fk IS NOT NULL) AS dav_s_losem;
