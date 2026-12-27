-- H2e (#336, docs/vp/zadani/H2e.md) verze B: odebrání visitor_profile.cv_document a letter_document.
-- NEVRATNÉ – spustit až po nasazení kódu H2e verze A (kód sloupce nečte ani nezapisuje). Zpět: scripts/h2e-zpet.sql.
-- Nejdřív poslední převod do visitor_profile_document (jako 20261223000003), aby se žádný dokument neztratil;
-- job_request (20261227000001) podle typu.
-- Jména cizích klíčů podle baseline 2025 – před spuštěním ověřit: SHOW CREATE TABLE visitor_profile.
-- Indexy na sloupcích zmizí s DROP COLUMN. MySQL i MariaDB (bez IF EXISTS).

INSERT INTO visitor_profile_document (visitor_profile_login_login_name, document_id, document_type_code, sort, job_request)
  SELECT vp.login_login_name, vp.cv_document, 'cv', 0, (SELECT t.job_request FROM document_type t WHERE t.code = 'cv')
  FROM visitor_profile vp JOIN document d ON d.id = vp.cv_document
  WHERE NOT EXISTS (SELECT 1 FROM visitor_profile_document x WHERE x.document_id = vp.cv_document);

INSERT INTO visitor_profile_document (visitor_profile_login_login_name, document_id, document_type_code, sort, job_request)
  SELECT vp.login_login_name, vp.letter_document, 'letter', 0, (SELECT t.job_request FROM document_type t WHERE t.code = 'letter')
  FROM visitor_profile vp JOIN document d ON d.id = vp.letter_document
  WHERE NOT EXISTS (SELECT 1 FROM visitor_profile_document x WHERE x.document_id = vp.letter_document);

ALTER TABLE visitor_profile DROP FOREIGN KEY document_id_fk_cv, DROP FOREIGN KEY document_id_fk_letter;

ALTER TABLE visitor_profile DROP COLUMN cv_document, DROP COLUMN letter_document;
