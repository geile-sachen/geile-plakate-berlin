-- SPDX-License-Identifier: AGPL-3.0-or-later
-- Posters whose motifs belong together (openspec/changes/publish-website-mvp/design.md, "Series").

CREATE TABLE IF NOT EXISTS series (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE posters
  ADD COLUMN IF NOT EXISTS series_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS series_sort SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD KEY IF NOT EXISTS idx_posters_series (series_id, series_sort);

ALTER TABLE posters
  ADD CONSTRAINT fk_posters_series FOREIGN KEY IF NOT EXISTS (series_id) REFERENCES series(id);
