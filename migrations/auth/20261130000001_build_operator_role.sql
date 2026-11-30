-- ADR 003 (docs/architektura/003-pristup-build.md): role build_operator – přístup k Build panelu /build.
-- Přiděluje global_role_grantor / auth_role_grantor (A9). global_build_operator se do tabulky role NEZAPISUJE
-- (pseudorole z konfigurace, nejde přidělit).
-- INSERT IGNORE: opakované spuštění nic nezmění (MySQL i MariaDB).

INSERT IGNORE INTO role (role) VALUES
  ('build_operator');
