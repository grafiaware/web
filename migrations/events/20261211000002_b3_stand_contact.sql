-- B3 (#259): karta kontaktu na stánku vystavovatele po skenu QR návštěvníka zástupcem firmy (docs/vp/zadani/B3.md).
-- Jeden kontakt = firma + návštěvník (nebo útržek papírového lístku); opakovaný sken = stejná karta (scans + 1).
-- rating = nadějnost 0.00–1.00 (posuvník), test = kontakt ze zkušebního skenu (před scan.liveFrom). MySQL i MariaDB.

CREATE TABLE IF NOT EXISTS stand_contact (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id_fk INT UNSIGNED NOT NULL,
  visitor_login VARCHAR(50) NULL DEFAULT NULL,
  paper_ticket_id_fk INT UNSIGNED NULL DEFAULT NULL,
  number INT UNSIGNED NOT NULL,
  rating DECIMAL(3,2) NULL DEFAULT NULL,
  note TEXT NULL,
  created_by VARCHAR(50) NOT NULL,
  updated_by VARCHAR(50) NULL DEFAULT NULL,
  scans INT UNSIGNED NOT NULL DEFAULT 1,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated DATETIME NULL DEFAULT NULL,
  test TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY stand_contact_company_visitor (company_id_fk, visitor_login),
  UNIQUE KEY stand_contact_company_paper (company_id_fk, paper_ticket_id_fk),
  KEY stand_contact_company_idx (company_id_fk, created),
  KEY stand_contact_visitor_idx (visitor_login),
  CONSTRAINT stand_contact_company_fk FOREIGN KEY (company_id_fk) REFERENCES company (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT stand_contact_paper_fk FOREIGN KEY (paper_ticket_id_fk) REFERENCES lottery_paper_ticket (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stand_contact_job (
  stand_contact_id_fk INT UNSIGNED NOT NULL,
  job_id_fk INT UNSIGNED NOT NULL,
  PRIMARY KEY (stand_contact_id_fk, job_id_fk),
  KEY stand_contact_job_job_idx (job_id_fk),
  CONSTRAINT stand_contact_job_contact_fk FOREIGN KEY (stand_contact_id_fk) REFERENCES stand_contact (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT stand_contact_job_job_fk FOREIGN KEY (job_id_fk) REFERENCES job (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
