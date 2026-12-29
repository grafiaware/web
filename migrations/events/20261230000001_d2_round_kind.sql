-- D2 (#368, docs/vp/zadani/D2.md): druh kola losování – 'navstevnici' (losování návštěvníků, ze vstupenek)
-- nebo 'hra-stanku' (hra stánků, z losů do hry za návštěvy stánků). Jen přidání; stávající kola = 'navstevnici'.
-- Kód bez sloupce funguje (čte SELECT *, výchozí druh 'navstevnici'). MySQL i MariaDB.

ALTER TABLE lottery_round
  ADD COLUMN kind VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT 'navstevnici' AFTER draw_at;
