-- Simulace veletrhu: menší „dav“ v losování – DB events. Jen testovací doména, NE produkce.
-- MySQL 8 i MariaDB 10.2+.
--
-- K čemu: v losování, kam se dřív vydal los většímu davu (např. 200 návštěvníků sim_ a lístky 0101–0150),
-- nechat jen @pocet návštěvníků a lístky @od_cisla … @od_cisla + @papirovych_listku - 1. V malém davu tester
-- častěji vylosuje papírový lístek (S6.8) a dav se nerozroste nad to, co tester stihne projít.
-- Pro NOVÉ losování skript není potřeba – stačí navstevnici-2-events-vytvorit.sql s @pocet = 30
-- a listky-vydat-los.sql s @od_cisla = 49, @papirovych_listku = 12 (výchozí hodnoty).
--
-- Ruší jen losy (lottery_presence) vydané skripty simulace (issued_by = 'simulace'); účty, zapojení, skeny
-- a losy vydané obsluhou u vchodu zůstanou. Návštěvník bez losu v losování nehraje.
-- Volitelná část 2 smaže výhry davu, aby dav mohl vyhrát znovu (každý vyhraje v losování nejvýš jednou).
--
-- Pořadí: 1) tento skript, 2) navstevnici-2-events-vytvorit.sql (@pocet = 30), 3) listky-vydat-los.sql –
-- ty prodlouží los zbylému davu na @los_dni dní od dneška.

-- @losovani_id = lottery.id (SELECT id, name, test FROM lottery;)
SET @losovani_id = NULL;
-- @pocet = ponechat los návštěvníkům sim_navstevnik_001 … @pocet
SET @pocet = 30;
-- lístky davu: @od_cisla … @od_cisla + @papirovych_listku - 1 (výchozí 0049–0060; testeři 0001–0048, 12 na testera)
SET @od_cisla = 49;
SET @papirovych_listku = 12;

-- 1) losy davu mimo nový rozsah
DELETE FROM lottery_presence
  WHERE lottery_id_fk = @losovani_id AND issued_by = 'simulace'
    AND login_login_name_fk LIKE 'sim\_navstevnik\_%'
    AND CAST(SUBSTRING(login_login_name_fk, 16) AS UNSIGNED) > @pocet;

DELETE p FROM lottery_presence p
  JOIN lottery_paper_ticket t ON t.id = p.paper_ticket_id_fk
  WHERE p.lottery_id_fk = @losovani_id AND p.issued_by = 'simulace'
    AND (t.number < @od_cisla OR t.number >= @od_cisla + @papirovych_listku);

-- 2) VOLITELNĚ: smazat výhry davu (návštěvníci sim_ a lístky davu), aby mohli vyhrát znovu.
--    Výhry testerů a jejich lístků zůstanou. Ceny se uvolní (kusy ceny jsou zase k vylosování).
--    Odkomentujte oba příkazy (UPDATE uvolní odkazy „náhradník za …“, pak DELETE).
-- UPDATE lottery_winner w SET w.replaces_id_fk = NULL
--   WHERE w.lottery_id_fk = @losovani_id AND w.replaces_id_fk IN (
--     SELECT id FROM (SELECT x.id FROM lottery_winner x LEFT JOIN lottery_paper_ticket t ON t.id = x.paper_ticket_id_fk
--       WHERE x.lottery_id_fk = @losovani_id
--         AND (x.login_login_name_fk LIKE 'sim\_navstevnik\_%'
--              OR (t.number >= @od_cisla AND t.number < @od_cisla + @papirovych_listku))) AS d);
-- DELETE w FROM lottery_winner w LEFT JOIN lottery_paper_ticket t ON t.id = w.paper_ticket_id_fk
--   WHERE w.lottery_id_fk = @losovani_id
--     AND (w.login_login_name_fk LIKE 'sim\_navstevnik\_%'
--          OR (t.number >= @od_cisla AND t.number < @od_cisla + @papirovych_listku));

-- kontrola: losy skriptu (návštěvníci, lístky) a výhry davu
SELECT (SELECT COUNT(*) FROM lottery_presence WHERE lottery_id_fk = @losovani_id AND issued_by = 'simulace'
          AND login_login_name_fk IS NOT NULL) AS dav_navstevniku,
       (SELECT COUNT(*) FROM lottery_presence WHERE lottery_id_fk = @losovani_id AND issued_by = 'simulace'
          AND paper_ticket_id_fk IS NOT NULL) AS dav_listku,
       (SELECT COUNT(*) FROM lottery_winner w LEFT JOIN lottery_paper_ticket t ON t.id = w.paper_ticket_id_fk
          WHERE w.lottery_id_fk = @losovani_id AND w.status <> 'forfeited'
            AND (w.login_login_name_fk LIKE 'sim\_navstevnik\_%'
                 OR (t.number >= @od_cisla AND t.number < @od_cisla + @papirovych_listku))) AS vyher_davu;
