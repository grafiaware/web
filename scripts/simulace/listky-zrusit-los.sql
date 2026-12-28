-- Simulace veletrhu: zrušení losů, které papírovým lístkům vydal skript listky-vydat-los.sql – DB events.
-- Jen testovací doména, NE produkce. MySQL 8 i MariaDB 10.2+.
--
-- Smaže jen přítomnost (los) lístků s issued_by = 'simulace' v losování @losovani_id (historie přítomnosti
-- lottery_presence_event se smaže kaskádou). Lístky, sady, skeny útržků, kontakty na stánku ani výhry
-- (lottery_winner) se nemažou: výhry jsou výsledek kola a zůstávají jako data pro další kolo.
-- Lístky smaže organizátor smazáním zkušebního losování, nebo se nechají.

-- @losovani_id = lottery.id (stejné jako ve skriptu listky-vydat-los.sql)
SET @losovani_id = NULL;

DELETE FROM lottery_presence
  WHERE lottery_id_fk = @losovani_id AND paper_ticket_id_fk IS NOT NULL AND issued_by = 'simulace';

SELECT ROW_COUNT() AS zruseno_losu;
