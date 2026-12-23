-- H2e (#336): ZPĚTNÝ skript k migracím 20261223000011 a 20261223000012 – NENÍ migrace, Build panel ho nespouští.
-- Použití jen při návratu kódu před H2e (H2c/H2d čte staré sloupce): spustit ručně nad events DB.
-- Vrátí sloupce, indexy a cizí klíče podle baseline 2025 a naplní je z vazeb (životopis a dopis; u více souborů
-- téhož typu nejnovější). MySQL i MariaDB.

ALTER TABLE visitor_profile
  ADD COLUMN cv_document INT UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN letter_document INT UNSIGNED NULL DEFAULT NULL,
  ADD KEY document_id_fk_cv (cv_document),
  ADD KEY document_id_fk_letter_idx (letter_document),
  ADD CONSTRAINT document_id_fk_cv FOREIGN KEY (cv_document) REFERENCES document (id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT document_id_fk_letter FOREIGN KEY (letter_document) REFERENCES document (id) ON DELETE SET NULL ON UPDATE CASCADE;

UPDATE visitor_profile vp SET
  cv_document = (SELECT MAX(l.document_id) FROM visitor_profile_document l
                 WHERE l.visitor_profile_login_login_name = vp.login_login_name AND l.document_type_code = 'cv'),
  letter_document = (SELECT MAX(l.document_id) FROM visitor_profile_document l
                 WHERE l.visitor_profile_login_login_name = vp.login_login_name AND l.document_type_code = 'letter');

ALTER TABLE visitor_job_request
  ADD COLUMN cv_document INT UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN letter_document INT UNSIGNED NULL DEFAULT NULL,
  ADD KEY document_id_fk_cvpost_idx (cv_document),
  ADD KEY document_id_fk_letterpost_idx (letter_document),
  ADD CONSTRAINT document_id_fk_cvpost FOREIGN KEY (cv_document) REFERENCES document (id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT document_id_fk_letterpost FOREIGN KEY (letter_document) REFERENCES document (id) ON DELETE SET NULL ON UPDATE CASCADE;

UPDATE visitor_job_request r SET
  cv_document = (SELECT MAX(l.document_id) FROM visitor_job_request_document l
                 WHERE l.visitor_job_request_login_login_name = r.login_login_name AND l.visitor_job_request_job_id = r.job_id
                   AND l.document_type_code = 'cv' AND l.sent IS NOT NULL),
  letter_document = (SELECT MAX(l.document_id) FROM visitor_job_request_document l
                 WHERE l.visitor_job_request_login_login_name = r.login_login_name AND l.visitor_job_request_job_id = r.job_id
                   AND l.document_type_code = 'letter' AND l.sent IS NOT NULL);
