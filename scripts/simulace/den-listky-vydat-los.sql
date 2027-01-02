-- Simulace veletrhu: los papírovým lístkům davu na jeden den – DB events. Jen testovací doména, NE produkce.
-- MySQL 8 i MariaDB 10.2+.
--
-- Po den-losovani-vytvorit.sql a po vytvoření sady lístků v administraci (Losování → detail → Papírové lístky →
-- Nová sada lístků, aspoň 60). Vydá los na den @den lístkům @od_cisla … @od_cisla + @papirovych_listku - 1
-- (výchozí 0049–0060; lístky 0001–0048 jsou testerům, 12 na testera – los jim vydá obsluha skenem u vchodu).
-- Los, který vydala obsluha, skript nezmění. Opakované spuštění nevadí.

SET @den = '2027-01-02';
SET @nazev = CONCAT('Losování návštěvníků ', DATE_FORMAT(@den, '%e. %c. %Y'));   -- stejně jako v den-losovani-vytvorit.sql
SET @od_cisla = 49;
SET @papirovych_listku = 12;

SET @losovani_id = (SELECT id FROM lottery WHERE name = @nazev ORDER BY id LIMIT 1);

INSERT INTO lottery_presence (lottery_id_fk, paper_ticket_id_fk, issued, issued_by, eligible_from, valid_until)
  SELECT t.lottery_id_fk, t.id, CONCAT(@den, ' 00:00:01'), 'simulace', CONCAT(@den, ' 00:00:00'), CONCAT(@den, ' 23:59:59')
  FROM lottery_paper_ticket t
  WHERE t.lottery_id_fk = @losovani_id
    AND t.number >= @od_cisla AND t.number < @od_cisla + @papirovych_listku
  ON DUPLICATE KEY UPDATE
    issued = IF(issued_by = 'simulace', CONCAT(@den, ' 00:00:01'), issued),
    eligible_from = IF(issued_by = 'simulace', CONCAT(@den, ' 00:00:00'), eligible_from),
    valid_until = IF(issued_by = 'simulace', CONCAT(@den, ' 23:59:59'), valid_until);

SELECT @losovani_id AS losovani_id,
       (SELECT COUNT(*) FROM lottery_paper_ticket WHERE lottery_id_fk = @losovani_id) AS listku_v_sade,
       (SELECT COUNT(*) FROM lottery_presence WHERE lottery_id_fk = @losovani_id AND paper_ticket_id_fk IS NOT NULL
          AND issued_by = 'simulace') AS dav_listku_s_losem;
