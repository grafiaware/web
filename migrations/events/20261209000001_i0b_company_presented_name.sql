-- I0b (#247): název firmy pro prezentaci. company.name = jméno podle rejstříku (smlouva, IČ),
-- company.presented_name = jméno, pod kterým se vystavovatel prezentuje (NULL = zobrazuje se name).
-- MySQL i MariaDB.

ALTER TABLE company
  ADD COLUMN presented_name VARCHAR(250) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NULL DEFAULT NULL AFTER name;
