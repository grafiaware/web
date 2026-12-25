-- H2d (#333): převod životopisu a dopisu zájmů o pozici do visitor_job_request_document.
-- Zájmy se dosud předávaly firmě hned při uložení, proto sent = visitor_job_request.created.
-- Staré sloupce zůstávají. Lze spustit znovu (NOT EXISTS). MySQL i MariaDB.

INSERT INTO visitor_job_request_document (visitor_job_request_login_login_name, visitor_job_request_job_id, document_id, document_type_code, sent)
  SELECT r.login_login_name, r.job_id, r.cv_document, 'cv', r.created
  FROM visitor_job_request r JOIN document d ON d.id = r.cv_document
  WHERE NOT EXISTS (SELECT 1 FROM visitor_job_request_document x WHERE x.document_id = r.cv_document);

INSERT INTO visitor_job_request_document (visitor_job_request_login_login_name, visitor_job_request_job_id, document_id, document_type_code, sent)
  SELECT r.login_login_name, r.job_id, r.letter_document, 'letter', r.created
  FROM visitor_job_request r JOIN document d ON d.id = r.letter_document
  WHERE NOT EXISTS (SELECT 1 FROM visitor_job_request_document x WHERE x.document_id = r.letter_document);
