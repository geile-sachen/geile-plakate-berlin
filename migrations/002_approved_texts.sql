-- SPDX-License-Identifier: AGPL-3.0-or-later
-- Every migration must be safe to run again after stopping halfway (tests/Database/MigrationTest.php).

-- Texts are fixed when a poster is marked done. Posters reviewed before this
-- change still follow the AI's version where the text is NULL: fix them now.
UPDATE posters p
  LEFT JOIN (SELECT poster_id, MAX(id) AS id FROM ai_runs WHERE error IS NULL GROUP BY poster_id) latest ON latest.poster_id = p.id
  LEFT JOIN ai_runs r ON r.id = latest.id
SET p.title = COALESCE(p.title, JSON_UNQUOTE(JSON_EXTRACT(r.parsed, '$.text.title')), ''),
  p.dates = COALESCE(p.dates, JSON_UNQUOTE(JSON_EXTRACT(r.parsed, '$.text.dates')), ''),
  p.venue = COALESCE(p.venue, JSON_UNQUOTE(JSON_EXTRACT(r.parsed, '$.text.venue')), ''),
  p.organiser = COALESCE(p.organiser, JSON_UNQUOTE(JSON_EXTRACT(r.parsed, '$.text.organiser')), ''),
  p.languages = COALESCE(p.languages, JSON_UNQUOTE(JSON_EXTRACT(r.parsed, '$.text.languages')), ''),
  p.poster_text = COALESCE(p.poster_text, JSON_UNQUOTE(JSON_EXTRACT(r.parsed, '$.text.poster_text')), ''),
  p.alt_text = COALESCE(p.alt_text, JSON_UNQUOTE(JSON_EXTRACT(r.parsed, '$.text.alt_text')), '')
WHERE p.reviewed_at IS NOT NULL;

-- AI costs stay when a poster is deleted, so the monthly spending stop counts them.
ALTER TABLE ai_runs DROP FOREIGN KEY IF EXISTS fk_runs_poster;
ALTER TABLE ai_runs MODIFY poster_id INT UNSIGNED NULL;
ALTER TABLE ai_runs ADD CONSTRAINT fk_runs_poster FOREIGN KEY (poster_id) REFERENCES posters(id) ON DELETE SET NULL;
