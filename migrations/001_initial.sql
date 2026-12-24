-- SPDX-License-Identifier: AGPL-3.0-or-later
-- First schema for phase 1 (openspec/changes/collect-and-tag-posters/design.md).
-- Times are stored in UTC.

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  totp_secret VARCHAR(64) NOT NULL,
  totp_last_step BIGINT NOT NULL DEFAULT 0,
  ui_language CHAR(2) NOT NULL DEFAULT 'de',
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recovery_codes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  used_at DATETIME NULL,
  CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sessions (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  csrf_token CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  last_seen_at DATETIME NOT NULL,
  KEY idx_sessions_user (user_id),
  CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  attempted_at DATETIME NOT NULL,
  success TINYINT(1) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  KEY idx_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  name VARCHAR(64) NOT NULL PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vocabulary (ADR-0005): families and tags with German and English names.
CREATE TABLE IF NOT EXISTS families (
  family_key VARCHAR(40) NOT NULL PRIMARY KEY,
  name_de VARCHAR(100) NOT NULL,
  name_en VARCHAR(100) NOT NULL,
  rule_text VARCHAR(255) NOT NULL DEFAULT '',
  min_tags TINYINT UNSIGNED NOT NULL DEFAULT 0,
  max_tags TINYINT UNSIGNED NULL,
  note TEXT NULL,
  sort SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tags (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tag_key VARCHAR(60) NOT NULL,
  family_key VARCHAR(40) NOT NULL,
  name_de VARCHAR(100) NOT NULL,
  name_en VARCHAR(100) NOT NULL,
  definition TEXT NOT NULL,
  sort SMALLINT NOT NULL DEFAULT 0,
  edited_by_owner TINYINT(1) NOT NULL DEFAULT 0,
  retired_at DATETIME NULL,
  merged_into INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_tags_key (tag_key),
  KEY idx_tags_family (family_key),
  CONSTRAINT fk_tags_family FOREIGN KEY (family_key) REFERENCES families(family_key) ON UPDATE CASCADE,
  CONSTRAINT fk_tags_merged FOREIGN KEY (merged_into) REFERENCES tags(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tag_merges (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  from_tag_id INT UNSIGNED NOT NULL,
  from_tag_key VARCHAR(60) NOT NULL,
  to_tag_id INT UNSIGNED NOT NULL,
  posters_moved INT UNSIGNED NOT NULL DEFAULT 0,
  merged_at DATETIME NOT NULL,
  CONSTRAINT fk_merges_to FOREIGN KEY (to_tag_id) REFERENCES tags(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Places (ADR-0011): Berlin planning areas (Kiez) with their Ortsteil.
CREATE TABLE IF NOT EXISTS places (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(120) NOT NULL,
  ortsteil VARCHAR(120) NOT NULL DEFAULT '',
  bezirk VARCHAR(120) NOT NULL DEFAULT '',
  min_lat DECIMAL(9,6) NOT NULL,
  max_lat DECIMAL(9,6) NOT NULL,
  min_lng DECIMAL(9,6) NOT NULL,
  max_lng DECIMAL(9,6) NOT NULL,
  geometry MEDIUMTEXT NOT NULL,
  UNIQUE KEY uq_places_code (code),
  KEY idx_places_bbox (min_lat, max_lat, min_lng, max_lng)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Posters. Text fields hold the owner's version; NULL means "use the AI version".
-- Exact GPS stays here and is never published (ADR-0011).
CREATE TABLE IF NOT EXISTS posters (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  status ENUM('inbox','tagged') NOT NULL DEFAULT 'inbox',
  spotted_on DATE NULL,
  spotted_source ENUM('photo','upload','owner') NOT NULL DEFAULT 'upload',
  gps_lat DECIMAL(9,6) NULL,
  gps_lng DECIMAL(9,6) NULL,
  place_id INT UNSIGNED NULL,
  place_source ENUM('none','gps','owner','outside') NOT NULL DEFAULT 'none',
  title VARCHAR(255) NULL,
  dates VARCHAR(255) NULL,
  venue VARCHAR(255) NULL,
  organiser VARCHAR(255) NULL,
  languages VARCHAR(100) NULL,
  poster_text TEXT NULL,
  alt_text TEXT NULL,
  ai_status ENUM('waiting','running','done','failed','off') NOT NULL DEFAULT 'waiting',
  ai_tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ai_next_try_at DATETIME NULL,
  ai_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  reviewed_at DATETIME NULL,
  KEY idx_posters_status (status, created_at),
  KEY idx_posters_ai (ai_status, ai_next_try_at),
  CONSTRAINT fk_posters_place FOREIGN KEY (place_id) REFERENCES places(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Files per poster: the private original and cleaned copies. A replaced image
-- keeps its rows with replaced_at set.
CREATE TABLE IF NOT EXISTS poster_files (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  poster_id INT UNSIGNED NOT NULL,
  kind ENUM('original','large','thumb') NOT NULL,
  storage_key VARCHAR(60) NOT NULL,
  mime VARCHAR(40) NOT NULL,
  bytes INT UNSIGNED NOT NULL,
  width SMALLINT UNSIGNED NULL,
  height SMALLINT UNSIGNED NULL,
  sha256 CHAR(64) NULL,
  created_at DATETIME NOT NULL,
  replaced_at DATETIME NULL,
  UNIQUE KEY uq_files_key (storage_key),
  KEY idx_files_poster (poster_id, kind),
  KEY idx_files_sha (sha256),
  CONSTRAINT fk_files_poster FOREIGN KEY (poster_id) REFERENCES posters(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per AI request (ADR-0006). parsed holds the checked answer as JSON.
CREATE TABLE IF NOT EXISTS ai_runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  poster_id INT UNSIGNED NOT NULL,
  model VARCHAR(100) NOT NULL,
  prompt_version CHAR(8) NOT NULL,
  started_at DATETIME NOT NULL,
  ms INT UNSIGNED NULL,
  http_status SMALLINT NULL,
  cost DECIMAL(10,6) NULL,
  tokens INT UNSIGNED NULL,
  raw MEDIUMTEXT NULL,
  parsed MEDIUMTEXT NULL,
  confidence VARCHAR(10) NULL,
  error VARCHAR(255) NULL,
  KEY idx_runs_poster (poster_id, started_at),
  KEY idx_runs_month (started_at),
  CONSTRAINT fk_runs_poster FOREIGN KEY (poster_id) REFERENCES posters(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tags on posters: AI suggestions and confirmed tags.
CREATE TABLE IF NOT EXISTS poster_tags (
  poster_id INT UNSIGNED NOT NULL,
  tag_id INT UNSIGNED NOT NULL,
  source ENUM('ai','owner') NOT NULL,
  confirmed TINYINT(1) NOT NULL DEFAULT 0,
  ai_run_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (poster_id, tag_id),
  KEY idx_ptags_tag (tag_id, confirmed),
  CONSTRAINT fk_ptags_poster FOREIGN KEY (poster_id) REFERENCES posters(id) ON DELETE CASCADE,
  CONSTRAINT fk_ptags_tag FOREIGN KEY (tag_id) REFERENCES tags(id),
  CONSTRAINT fk_ptags_run FOREIGN KEY (ai_run_id) REFERENCES ai_runs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- New tag ideas from the AI, waiting for the owner's decision.
CREATE TABLE IF NOT EXISTS tag_proposals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  family_key VARCHAR(40) NULL,
  text VARCHAR(255) NOT NULL,
  status ENUM('open','accepted','mapped','rejected') NOT NULL DEFAULT 'open',
  tag_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  decided_at DATETIME NULL,
  KEY idx_proposals_status (status),
  CONSTRAINT fk_proposals_tag FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tag_proposal_posters (
  proposal_id INT UNSIGNED NOT NULL,
  poster_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (proposal_id, poster_id),
  CONSTRAINT fk_tpp_proposal FOREIGN KEY (proposal_id) REFERENCES tag_proposals(id) ON DELETE CASCADE,
  CONSTRAINT fk_tpp_poster FOREIGN KEY (poster_id) REFERENCES posters(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
