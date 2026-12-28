-- Simulace veletrhu: smazání sady testovacích návštěvníků sim_navstevnik_* – DB events (spustit před smazáním v auth).
-- Smaže i vše, co při simulaci vytvořili: profily, dokumenty, zájmy o pozice, skeny, kontakty u stánků, losy, výhry,
-- souhlasy, QR kódy. Papírové lístky a rezervace zůstanou (vazba se jen zruší). MySQL 8 i MariaDB.
-- Jiné účty se nezmění – mazání jen podle předpony sim_navstevnik_ (vzor LIKE přímo v dotazech kvůli kolaci sloupců).

-- dokumenty profilu a zájmů: nejdřív id souborů, pak vazby, pak soubory v tabulce document
DROP TEMPORARY TABLE IF EXISTS sim_doc;
CREATE TEMPORARY TABLE sim_doc (id INT UNSIGNED NOT NULL PRIMARY KEY);
INSERT IGNORE INTO sim_doc (id) SELECT document_id FROM visitor_profile_document WHERE visitor_profile_login_login_name LIKE 'sim\_navstevnik\_%';
INSERT IGNORE INTO sim_doc (id) SELECT document_id FROM visitor_job_request_document WHERE visitor_job_request_login_login_name LIKE 'sim\_navstevnik\_%';
DELETE FROM visitor_profile_document WHERE visitor_profile_login_login_name LIKE 'sim\_navstevnik\_%';
DELETE FROM visitor_job_request_document WHERE visitor_job_request_login_login_name LIKE 'sim\_navstevnik\_%';
DELETE d FROM document d JOIN sim_doc s ON s.id = d.id;
DROP TEMPORARY TABLE sim_doc;

DELETE FROM visitor_job_request WHERE login_login_name LIKE 'sim\_navstevnik\_%';
DELETE FROM visitor_scan WHERE visitor_login LIKE 'sim\_navstevnik\_%';
DELETE FROM stand_contact WHERE visitor_login LIKE 'sim\_navstevnik\_%';
DELETE FROM visitor_profile WHERE login_login_name LIKE 'sim\_navstevnik\_%';
-- program (enroll – cizí klíč bez CASCADE); losování, souhlasy, QR kódy smaže CASCADE z login
DELETE FROM enroll WHERE login_login_name_fk LIKE 'sim\_navstevnik\_%';
DELETE FROM login WHERE login_name LIKE 'sim\_navstevnik\_%';

SELECT COUNT(*) AS zbyva_sim FROM login WHERE login_name LIKE 'sim\_navstevnik\_%';
