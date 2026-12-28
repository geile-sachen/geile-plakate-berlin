-- SPDX-License-Identifier: AGPL-3.0-or-later
-- One public number per entry, a single poster or a series, and the addresses it
-- gave up (openspec/changes/publish-website-mvp/design.md, "Numbers and moved addresses").

CREATE TABLE IF NOT EXISTS entries (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_no INT UNSIGNED NOT NULL,
  published_at DATETIME NOT NULL,
  last_motif_no SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_entries_public_no (public_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE posters
  ADD COLUMN IF NOT EXISTS entry_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS motif_no SMALLINT UNSIGNED NULL,
  ADD UNIQUE KEY IF NOT EXISTS uq_posters_motif (entry_id, motif_no);

ALTER TABLE posters
  ADD CONSTRAINT fk_posters_entry FOREIGN KEY IF NOT EXISTS (entry_id) REFERENCES entries(id);

-- An old address leads to a poster, or to the entry a joined series went into.
CREATE TABLE IF NOT EXISTS moved_addresses (
  public_no INT UNSIGNED NOT NULL,
  motif_no SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  poster_id INT UNSIGNED NULL,
  entry_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (public_no, motif_no),
  CONSTRAINT fk_moved_poster FOREIGN KEY (poster_id) REFERENCES posters(id) ON DELETE SET NULL,
  CONSTRAINT fk_moved_entry FOREIGN KEY (entry_id) REFERENCES entries(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Numbers given while the site was hidden were never seen by visitors: the beta starts with number 1.
UPDATE posters SET is_public = 0, published_at = NULL WHERE entry_id IS NULL;
UPDATE settings SET value = '0', updated_at = UTC_TIMESTAMP()
  WHERE name = 'last_public_no' AND NOT EXISTS (SELECT 1 FROM entries) AND NOT EXISTS (SELECT 1 FROM moved_addresses);

ALTER TABLE posters
  DROP INDEX IF EXISTS uq_posters_public_no,
  DROP INDEX IF EXISTS idx_posters_public,
  DROP COLUMN IF EXISTS public_no,
  ADD KEY IF NOT EXISTS idx_posters_public (is_public, entry_id);
