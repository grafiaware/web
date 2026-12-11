-- C1 (#263): krok 2 souhlasu – aktivní odeslání údajů návštěvníka zaměstnavateli (docs/vp/zadani/C1.md).
-- purpose: send_to_employer (zájem o pozici) | stand_scan (sken QR na stánku, B3); action: sent.
-- MySQL i MariaDB. Jen přidává.

CREATE TABLE IF NOT EXISTS visitor_consent_event (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  login_login_name_fk VARCHAR(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL,
  purpose VARCHAR(30) CHARACTER SET ascii NOT NULL,
  version VARCHAR(30) NOT NULL,
  action VARCHAR(20) CHARACTER SET ascii NOT NULL,
  job_id_fk INT UNSIGNED NULL DEFAULT NULL,
  company_id_fk INT UNSIGNED NULL DEFAULT NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY visitor_consent_event_login_idx (login_login_name_fk, created),
  KEY visitor_consent_event_company_idx (company_id_fk, created),
  CONSTRAINT visitor_consent_event_login_fk FOREIGN KEY (login_login_name_fk) REFERENCES login (login_name) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
