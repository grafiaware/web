-- B1 (#234): útržek papírového anketního lístku (D1c) je vstupenkou návštěvníka bez telefonu (platí jen v den veletrhu).
-- Sken útržku se eviduje s odkazem na lístek; login je u něj jen tehdy, když už byl lístek přiřazen návštěvníkovi.
-- MySQL i MariaDB.

ALTER TABLE visitor_scan
  MODIFY COLUMN visitor_login VARCHAR(50) NULL DEFAULT NULL,
  ADD COLUMN paper_ticket_id_fk INT UNSIGNED NULL DEFAULT NULL AFTER visitor_login,
  ADD KEY visitor_scan_paper_idx (paper_ticket_id_fk, scanned),
  ADD CONSTRAINT visitor_scan_paper_fk FOREIGN KEY (paper_ticket_id_fk) REFERENCES lottery_paper_ticket (id) ON DELETE SET NULL ON UPDATE CASCADE;
