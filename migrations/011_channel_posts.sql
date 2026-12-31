-- SPDX-License-Identifier: AGPL-3.0-or-later
-- One row per entry and network it was posted to (openspec/changes/publish-from-queue/design.md, "Channels").
-- The row is written before the network is called, so a repeated run never posts twice.
-- No foreign key: an entry joined into another series is deleted, and its post must still be found to delete it.

CREATE TABLE IF NOT EXISTS channel_posts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entry_id INT UNSIGNED NOT NULL,
  channel VARCHAR(20) NOT NULL,
  state ENUM('waiting','posted','failed','delete','deleted') NOT NULL DEFAULT 'waiting',
  idempotency_key CHAR(32) NOT NULL,
  remote_id VARCHAR(100) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL DEFAULT '',
  tries SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_error VARCHAR(500) NOT NULL DEFAULT '',
  warned TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  posted_at DATETIME NULL,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_channel_posts (entry_id, channel),
  KEY idx_channel_posts_state (state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
