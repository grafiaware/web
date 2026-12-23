-- H2c (#332): převod životopisu a dopisu z visitor_profile.cv_document / letter_document do visitor_profile_document.
-- Soubor se nekopíruje – vazba odkazuje na tentýž záznam v document. Staré sloupce zůstávají (kód zapisuje do obou).
-- Lze spustit znovu (NOT EXISTS). MySQL i MariaDB.

INSERT INTO visitor_profile_document (visitor_profile_login_login_name, document_id, document_type_code, sort)
  SELECT vp.login_login_name, vp.cv_document, 'cv', 0
  FROM visitor_profile vp JOIN document d ON d.id = vp.cv_document
  WHERE NOT EXISTS (SELECT 1 FROM visitor_profile_document x WHERE x.document_id = vp.cv_document);

INSERT INTO visitor_profile_document (visitor_profile_login_login_name, document_id, document_type_code, sort)
  SELECT vp.login_login_name, vp.letter_document, 'letter', 0
  FROM visitor_profile vp JOIN document d ON d.id = vp.letter_document
  WHERE NOT EXISTS (SELECT 1 FROM visitor_profile_document x WHERE x.document_id = vp.letter_document);
