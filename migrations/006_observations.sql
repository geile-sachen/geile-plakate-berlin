-- SPDX-License-Identifier: AGPL-3.0-or-later
-- The owner's optional sentence about a poster, written from the AI's observations (spec: poster-tagging).
-- The observations themselves stay in ai_runs.parsed.

ALTER TABLE posters
  ADD COLUMN IF NOT EXISTS note_de TEXT NULL,
  ADD COLUMN IF NOT EXISTS note_en TEXT NULL;
