-- B1 (#234): evidence skenů vstupenek návštěvníků (docs/vp/zadani/B1.md). MySQL i MariaDB.
-- station_login = účet stanoviště obsluhy (DB auth), login administrátora nebo zástupce firmy; název a druh stanoviště
-- se ukládají ke skenu, protože modul events nečte DB auth. test = sken před začátkem veletrhu (zkoušky obsluhy).
-- lottery.test = zkušební losování (návštěvníkům se nenabízí), lottery.display_key_hash = hash klíče odkazu na promítání.

CREATE TABLE visitor_scan (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  visitor_login VARCHAR(50) NOT NULL,
  station_login VARCHAR(50) NOT NULL,
  station_name VARCHAR(100) NOT NULL,
  station_kind VARCHAR(20) CHARACTER SET ascii NOT NULL,
  staff_person VARCHAR(100) NULL DEFAULT NULL,
  company_id_fk INT UNSIGNED NULL DEFAULT NULL,
  scanned DATETIME NOT NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  repeated TINYINT(1) NOT NULL DEFAULT 0,
  test TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY visitor_scan_station_idx (station_login, scanned),
  KEY visitor_scan_visitor_idx (visitor_login, scanned),
  KEY visitor_scan_company_idx (company_id_fk, scanned),
  CONSTRAINT visitor_scan_company_fk FOREIGN KEY (company_id_fk) REFERENCES company (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE lottery
  ADD COLUMN test TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN display_key_hash CHAR(64) CHARACTER SET ascii NULL DEFAULT NULL;
