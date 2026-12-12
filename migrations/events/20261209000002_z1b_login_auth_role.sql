-- Z1b (#249): role účtu z auth v events.login (kopie při synchronizaci auth → events; seznam zástupců v administraci).
-- NULL = bez role nebo zatím nesynchronizováno – doplní první synchronizace (přihlášený administrátor events nebo Synchro).
-- MySQL i MariaDB.

ALTER TABLE login
  ADD COLUMN auth_role VARCHAR(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NULL DEFAULT NULL AFTER login_name;
