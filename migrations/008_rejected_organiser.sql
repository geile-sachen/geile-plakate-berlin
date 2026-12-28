-- SPDX-License-Identifier: AGPL-3.0-or-later
-- The AI's reading of the organiser that the owner unticked, so that it is not offered again (spec: designer-credits).
-- posters.organiser is no longer used: organisers are records since 007.

ALTER TABLE posters
  ADD COLUMN IF NOT EXISTS organiser_rejected VARCHAR(190) NULL;
