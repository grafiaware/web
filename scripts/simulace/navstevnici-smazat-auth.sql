-- Simulace veletrhu: smazání sady testovacích návštěvníků sim_navstevnik_* – DB auth (po navstevnici-smazat-events.sql).
-- MySQL 8 i MariaDB. Jiné účty se nezmění – mazání jen podle předpony sim_navstevnik_.

DELETE FROM consent_event WHERE login_name_fk LIKE 'sim\_navstevnik\_%';
DELETE FROM consent_deletion WHERE login_name_fk LIKE 'sim\_navstevnik\_%';
DELETE FROM login_token WHERE login_name_fk LIKE 'sim\_navstevnik\_%';
DELETE FROM registration_source WHERE login_name_fk LIKE 'sim\_navstevnik\_%';
DELETE FROM login_profile WHERE login_name_fk LIKE 'sim\_navstevnik\_%';
DELETE FROM credentials WHERE login_name_fk LIKE 'sim\_navstevnik\_%';
DELETE FROM registration WHERE login_name_fk LIKE 'sim\_navstevnik\_%';
DELETE FROM login WHERE login_name LIKE 'sim\_navstevnik\_%';

SELECT COUNT(*) AS zbyva_sim FROM login WHERE login_name LIKE 'sim\_navstevnik\_%';
