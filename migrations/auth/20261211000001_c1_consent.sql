-- C1 (#263): souhlasy návštěvníků – evidence kroků s časem a naplánované smazání údajů (docs/vp/zadani/C1.md).
-- MySQL i MariaDB. Jen přidává.
-- consent_event: shown | granted | revoked | mail_sent | deletion_scheduled | deletion_cancelled | data_mailed | deleted
-- consent_deletion: jeden řádek na účet – lhůta před smazáním (odvolání 7 dní, stávající údaje do termínu).

CREATE TABLE IF NOT EXISTS consent_event (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  login_name_fk VARCHAR(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL,
  purpose VARCHAR(30) CHARACTER SET ascii NOT NULL,
  version VARCHAR(30) NOT NULL,
  action VARCHAR(20) CHARACTER SET ascii NOT NULL,
  detail VARCHAR(255) NULL DEFAULT NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY consent_event_login_idx (login_name_fk, purpose, created),
  KEY consent_event_action_idx (purpose, action, created),
  CONSTRAINT consent_event_login_fk FOREIGN KEY (login_name_fk) REFERENCES login (login_name) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS consent_deletion (
  login_name_fk VARCHAR(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL,
  reason VARCHAR(20) CHARACTER SET ascii NOT NULL,
  due DATETIME NOT NULL,
  data_mailed DATETIME NULL DEFAULT NULL,
  cancelled DATETIME NULL DEFAULT NULL,
  done DATETIME NULL DEFAULT NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (login_name_fk),
  KEY consent_deletion_due_idx (done, cancelled, due),
  CONSTRAINT consent_deletion_login_fk FOREIGN KEY (login_name_fk) REFERENCES login (login_name) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
