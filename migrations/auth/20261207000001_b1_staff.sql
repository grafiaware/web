-- B1 (#234): obsluha veletrhu – stanoviště a jména obsluhy (docs/vp/zadani/B1.md). MySQL i MariaDB.
-- Stanoviště = účet v login + credentials s rolí staff (bez registrace a e-mailu) + řádek ve staff_station.
-- Kartičky stanovišť jsou v login_token (purpose 'staff_card', jen hash tokenu).
-- Jména obsluhy: PIN jako password_hash, zpomalení po chybných PINech (pin_failures, pin_locked_until).

INSERT IGNORE INTO role (role) VALUES ('staff');

CREATE TABLE IF NOT EXISTS staff_station (
  login_name_fk VARCHAR(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL,
  name VARCHAR(100) NOT NULL,
  kind VARCHAR(20) CHARACTER SET ascii NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (login_name_fk),
  UNIQUE KEY staff_station_name_unique (name),
  CONSTRAINT staff_station_login_fk FOREIGN KEY (login_name_fk) REFERENCES login (login_name) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_person (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  pin_hash VARCHAR(255) NULL DEFAULT NULL,
  pin_failures INT UNSIGNED NOT NULL DEFAULT 0,
  pin_locked_until DATETIME NULL DEFAULT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY staff_person_name_unique (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
