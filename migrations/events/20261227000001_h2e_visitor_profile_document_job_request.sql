-- H2e (#336, docs/vp/zadani/H2e.md) verze A: volba „přikládat k zájmu o pozici“ u dokumentu profilu.
-- Označené dokumenty se předvyberou ve formuláři zájmu a firma je vidí na kartě návštěvníka u stánku (B3).
-- Výchozí hodnota podle typu dokumentu (document_type.job_request: životopis a dopis ano). MySQL i MariaDB.

ALTER TABLE visitor_profile_document ADD COLUMN job_request TINYINT(1) NOT NULL DEFAULT 0 AFTER label;

UPDATE visitor_profile_document l JOIN document_type t ON t.code = l.document_type_code
  SET l.job_request = t.job_request;
