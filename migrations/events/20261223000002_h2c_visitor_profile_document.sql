-- H2c (#332): dokumenty profilu návštěvníka – vazba profil, dokument a typ (docs/vp/zadani/H2c.md). MySQL i MariaDB.
-- Smazání dokumentu nebo profilu smaže vazbu. Limit počtu (upload.events.maxdocuments) hlídá aplikace.
-- Sloupec loginu utf8mb3 jako visitor_profile.login_login_name (cizí klíč vyžaduje stejnou znakovou sadu).

CREATE TABLE IF NOT EXISTS visitor_profile_document (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  visitor_profile_login_login_name VARCHAR(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL,
  document_id INT UNSIGNED NOT NULL,
  document_type_code VARCHAR(30) CHARACTER SET ascii NOT NULL,
  label VARCHAR(200) NULL DEFAULT NULL,
  sort SMALLINT NOT NULL DEFAULT 0,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY visitor_profile_document_document (document_id),
  KEY visitor_profile_document_profile_idx (visitor_profile_login_login_name, document_type_code),
  KEY visitor_profile_document_type_idx (document_type_code),
  CONSTRAINT visitor_profile_document_profile_fk FOREIGN KEY (visitor_profile_login_login_name) REFERENCES visitor_profile (login_login_name) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT visitor_profile_document_document_fk FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT visitor_profile_document_type_fk FOREIGN KEY (document_type_code) REFERENCES document_type (code) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
