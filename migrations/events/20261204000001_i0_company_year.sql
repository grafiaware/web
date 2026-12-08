-- I0 (#181): firmy po ročnících (docs/vp/zadani/I0.md). MySQL i MariaDB.
-- registration_number = IČ z veřejného rejstříku (zůstává při přejmenování firmy), jedno IČ nejvýš jednou v ročníku.
-- published = firma zveřejněná (stávající 1, převzatá firma 0 do zveřejnění zástupcem).
-- source_company_id, source_job_id = odkud byla firma nebo pozice převzata.
-- company_version.archive = archivní ročník (stránky ročníku ukazují jen údaje o firmě bez kontaktů a názvy pozic).

INSERT IGNORE INTO company_version (version) VALUES ('2027');

ALTER TABLE company_version ADD COLUMN archive TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE company
  ADD COLUMN registration_number VARCHAR(20) NULL DEFAULT NULL AFTER name,
  ADD COLUMN published TINYINT(1) NOT NULL DEFAULT 1 AFTER version_fk,
  ADD COLUMN source_company_id INT(10) UNSIGNED NULL DEFAULT NULL AFTER published;

ALTER TABLE company ADD UNIQUE KEY company_registration_version_UNIQUE (registration_number, version_fk);

ALTER TABLE company ADD CONSTRAINT company_source_company_fk FOREIGN KEY (source_company_id) REFERENCES company (id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE job ADD COLUMN source_job_id INT(10) UNSIGNED NULL DEFAULT NULL AFTER company_id;

ALTER TABLE job ADD CONSTRAINT job_source_job_fk FOREIGN KEY (source_job_id) REFERENCES job (id) ON DELETE SET NULL ON UPDATE CASCADE;
