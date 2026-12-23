-- H2d (#333): dokumenty zájmu o pozici – vazba zájem, dokument (vždy kopie) a typ (docs/vp/zadani/H2d.md). MySQL i MariaDB.
-- sent = kdy byl dokument předán firmě (NULL = doplněno, zatím neodesláno). Smazání zájmu nebo dokumentu smaže vazbu.

CREATE TABLE IF NOT EXISTS visitor_job_request_document (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  visitor_job_request_login_login_name VARCHAR(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL,
  visitor_job_request_job_id INT UNSIGNED NOT NULL,
  document_id INT UNSIGNED NOT NULL,
  document_type_code VARCHAR(30) CHARACTER SET ascii NOT NULL,
  label VARCHAR(200) NULL DEFAULT NULL,
  sent DATETIME NULL DEFAULT NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY visitor_job_request_document_document (document_id),
  KEY visitor_job_request_document_request_idx (visitor_job_request_login_login_name, visitor_job_request_job_id),
  KEY visitor_job_request_document_type_idx (document_type_code),
  CONSTRAINT visitor_job_request_document_request_fk FOREIGN KEY (visitor_job_request_login_login_name, visitor_job_request_job_id) REFERENCES visitor_job_request (login_login_name, job_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT visitor_job_request_document_document_fk FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT visitor_job_request_document_type_fk FOREIGN KEY (document_type_code) REFERENCES document_type (code) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
