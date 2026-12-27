-- H2e (#336, docs/vp/zadani/H2e.md) verze B: odebrání visitor_job_request.cv_document a letter_document.
-- NEVRATNÉ – spustit až po nasazení kódu H2e verze A. Zpět: scripts/h2e-zpet.sql.
-- Nejdřív poslední převod do visitor_job_request_document (jako 20261223000005; předané firmě: sent = created).
-- Jména cizích klíčů podle baseline 2025 – před spuštěním ověřit: SHOW CREATE TABLE visitor_job_request.
-- Indexy na sloupcích zmizí s DROP COLUMN. MySQL i MariaDB (bez IF EXISTS).

INSERT INTO visitor_job_request_document (visitor_job_request_login_login_name, visitor_job_request_job_id, document_id, document_type_code, sent)
  SELECT r.login_login_name, r.job_id, r.cv_document, 'cv', r.created
  FROM visitor_job_request r JOIN document d ON d.id = r.cv_document
  WHERE NOT EXISTS (SELECT 1 FROM visitor_job_request_document x WHERE x.document_id = r.cv_document);

INSERT INTO visitor_job_request_document (visitor_job_request_login_login_name, visitor_job_request_job_id, document_id, document_type_code, sent)
  SELECT r.login_login_name, r.job_id, r.letter_document, 'letter', r.created
  FROM visitor_job_request r JOIN document d ON d.id = r.letter_document
  WHERE NOT EXISTS (SELECT 1 FROM visitor_job_request_document x WHERE x.document_id = r.letter_document);

ALTER TABLE visitor_job_request DROP FOREIGN KEY document_id_fk_cvpost, DROP FOREIGN KEY document_id_fk_letterpost;

ALTER TABLE visitor_job_request DROP COLUMN cv_document, DROP COLUMN letter_document;
