-- Simulace veletrhu: losy pro papírové anketní lístky (D1c) – DB events. Jen testovací doména, NE produkce.
-- MySQL 8 i MariaDB 10.2+.
--
-- K čemu: v losování S6 mají být mezi účastníky i lístky („návštěvník bez mobilu“), aby moderátor vyvolal
-- „Lístek č. …“ a výdej výher naskenoval útržek. Skript lístky nezakládá – sadu vytvoří organizátor v S0
-- (Losování → Papírové lístky). Skript jen vydá los na @los_dni dní (od dneška 0:00) lístkům s čísly
-- @od_cisla … @od_cisla + @papirovych_listku - 1 (jako by je obsluha naskenovala u vchodu).
--
-- Čísla pod @od_cisla nechte testerům: ty vydává obsluha skenem v S3 a S8 (lístek se skriptem vydaným losem by
-- u vchodu jen ohlásil „už platí“). Výchozí: testeři 0001–0100, skript 0101–0150 → sada musí mít aspoň 150 lístků.
--
-- Opakované spuštění nastaví platnost znovu od dneška. Los, který mezitím vydala nebo prodloužila obsluha,
-- se nemění. Zrušení: listky-zrusit-los.sql.

-- @losovani_id = lottery.id losování se sadou lístků (SELECT id, name, test FROM lottery;
--                nebo z adresy nastavení losování events/v1/lottery/<id>). Stejné jako v navstevnici-2-events-vytvorit.sql.
SET @losovani_id = NULL;
-- @papirovych_listku = kolika lístkům vydat los (např. 50 vedle 200 návštěvníků sim_ → asi každý pátý výherce je lístek)
SET @papirovych_listku = 50;
-- @od_cisla = první číslo lístku pro skript (čísla 1 … @od_cisla - 1 zůstávají testerům)
SET @od_cisla = 101;
-- @los_dni = na kolik dní vydat los (jako v navstevnici-2-events-vytvorit.sql; 14 = celé kolo testů z domova)
SET @los_dni = 14;

INSERT INTO lottery_presence (lottery_id_fk, paper_ticket_id_fk, issued, issued_by, eligible_from, valid_until)
  SELECT t.lottery_id_fk, t.id, NOW(), 'simulace', CONCAT(CURDATE(), ' 00:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL @los_dni - 1 DAY), ' 23:59:59')
  FROM lottery_paper_ticket t
  WHERE t.lottery_id_fk = @losovani_id
    AND t.number >= @od_cisla AND t.number < @od_cisla + @papirovych_listku
  ON DUPLICATE KEY UPDATE
    eligible_from = IF(issued_by = 'simulace', CONCAT(CURDATE(), ' 00:00:00'), eligible_from),
    valid_until = IF(issued_by = 'simulace', CONCAT(DATE_ADD(CURDATE(), INTERVAL @los_dni - 1 DAY), ' 23:59:59'), valid_until);

-- kontrola: lístků v sadě, losů vydaných skriptem a obsluhou; skript_platne < @papirovych_listku → sada je menší
SELECT (SELECT COUNT(*) FROM lottery_paper_ticket WHERE lottery_id_fk = @losovani_id) AS listku_v_sade,
       (SELECT MAX(number) FROM lottery_paper_ticket WHERE lottery_id_fk = @losovani_id) AS nejvyssi_cislo,
       (SELECT COUNT(*) FROM lottery_presence WHERE lottery_id_fk = @losovani_id AND paper_ticket_id_fk IS NOT NULL
          AND issued_by = 'simulace' AND valid_until >= NOW()) AS skript_platne,
       (SELECT COUNT(*) FROM lottery_presence WHERE lottery_id_fk = @losovani_id AND paper_ticket_id_fk IS NOT NULL
          AND issued_by <> 'simulace') AS vydala_obsluha;
