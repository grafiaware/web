-- H2c (#332): číselník typů dokumentů návštěvníka (docs/vp/zadani/H2c.md). MySQL i MariaDB. Jen přidává.
-- offer_always = místo pro nahrání je v profilu vždy, selectable = typ jde vybrat v Přidat dokument,
-- max_count = nejvýše souborů typu (NULL = jen celkový limit), job_request = přikládá se k zájmu o pozici automaticky.

CREATE TABLE IF NOT EXISTS document_type (
  code VARCHAR(30) CHARACTER SET ascii NOT NULL,
  title VARCHAR(100) NOT NULL,
  offer_always TINYINT(1) NOT NULL DEFAULT 0,
  selectable TINYINT(1) NOT NULL DEFAULT 1,
  max_count TINYINT UNSIGNED NULL DEFAULT NULL,
  job_request TINYINT(1) NOT NULL DEFAULT 0,
  sort SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO document_type (code, title, offer_always, selectable, max_count, job_request, sort) VALUES
  ('cv', 'Životopis', 1, 0, 1, 1, 10),
  ('letter', 'Motivační dopis', 1, 0, 1, 1, 20),
  ('certificate', 'Certifikát, osvědčení', 0, 1, NULL, 0, 30),
  ('reference', 'Reference, doporučení', 0, 1, NULL, 0, 40),
  ('portfolio', 'Portfolio, ukázka práce', 0, 1, NULL, 0, 50),
  ('other', 'Jiný dokument', 0, 1, NULL, 0, 90);
