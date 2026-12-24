-- SPDX-License-Identifier: AGPL-3.0-or-later
-- Publishing, designers and visible tag groups (openspec/changes/publish-website-mvp/design.md).
-- Every migration must be safe to run again after stopping halfway (tests/Database/MigrationTest.php).

-- public_no and published_at are set once, at the first publication, and never change.
ALTER TABLE posters
  ADD COLUMN IF NOT EXISTS public_no INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS published_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS is_public TINYINT(1) NOT NULL DEFAULT 0,
  ADD UNIQUE KEY IF NOT EXISTS uq_posters_public_no (public_no),
  ADD KEY IF NOT EXISTS idx_posters_public (is_public, public_no);

-- A counter instead of MAX(public_no) + 1, which would give a deleted poster's number away again.
INSERT IGNORE INTO settings (name, value, updated_at) VALUES ('last_public_no', '0', UTC_TIMESTAMP());

-- Smaller copies for the website, made when a poster is published.
ALTER TABLE poster_files MODIFY kind ENUM('original','large','thumb','web_s','web_l') NOT NULL;

-- Which tag groups visitors see. New databases get the same start from seed_vocabulary().
ALTER TABLE families ADD COLUMN IF NOT EXISTS is_public TINYINT(1) NOT NULL DEFAULT 0;
UPDATE families SET is_public = 1 WHERE family_key IN ('occasion', 'typography', 'imagery', 'style');

CREATE TABLE IF NOT EXISTS designers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  url VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS poster_designers (
  poster_id INT UNSIGNED NOT NULL,
  designer_id INT UNSIGNED NOT NULL,
  sort TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (poster_id, designer_id),
  KEY idx_pdesigners_designer (designer_id),
  CONSTRAINT fk_pdesigners_poster FOREIGN KEY (poster_id) REFERENCES posters(id) ON DELETE CASCADE,
  CONSTRAINT fk_pdesigners_designer FOREIGN KEY (designer_id) REFERENCES designers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
