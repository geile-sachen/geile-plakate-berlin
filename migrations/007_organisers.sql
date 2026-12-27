-- SPDX-License-Identifier: AGPL-3.0-or-later
-- Organisers become records like designers and replace the tag group Absender (spec: designer-credits).
-- Organisers typed in earlier become records: one per name, capital letters ignored.

CREATE TABLE IF NOT EXISTS organisers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  url VARCHAR(2600) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS poster_organisers (
  poster_id INT UNSIGNED NOT NULL,
  organiser_id INT UNSIGNED NOT NULL,
  sort TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (poster_id, organiser_id),
  KEY idx_porganisers_organiser (organiser_id),
  CONSTRAINT fk_porganisers_poster FOREIGN KEY (poster_id) REFERENCES posters(id) ON DELETE CASCADE,
  CONSTRAINT fk_porganisers_organiser FOREIGN KEY (organiser_id) REFERENCES organisers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Several links per designer, one per line (website, Instagram ...).
ALTER TABLE designers MODIFY url VARCHAR(2600) NOT NULL DEFAULT '';

INSERT INTO organisers (name, created_at, updated_at)
SELECT MIN(LEFT(TRIM(p.organiser), 190)), UTC_TIMESTAMP(), UTC_TIMESTAMP() FROM posters p
WHERE TRIM(p.organiser) <> ''
  AND NOT EXISTS (SELECT 1 FROM organisers o WHERE LOWER(o.name) COLLATE utf8mb4_bin = LOWER(LEFT(TRIM(p.organiser), 190)) COLLATE utf8mb4_bin)
GROUP BY LOWER(LEFT(TRIM(p.organiser), 190)) COLLATE utf8mb4_bin;

INSERT IGNORE INTO poster_organisers (poster_id, organiser_id, sort)
SELECT p.id, MIN(o.id), 0 FROM posters p
JOIN organisers o ON LOWER(o.name) COLLATE utf8mb4_bin = LOWER(LEFT(TRIM(p.organiser), 190)) COLLATE utf8mb4_bin
WHERE TRIM(p.organiser) <> ''
  AND NOT EXISTS (SELECT 1 FROM poster_organisers po WHERE po.poster_id = p.id)
GROUP BY p.id;
