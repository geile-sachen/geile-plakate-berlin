-- SPDX-License-Identifier: AGPL-3.0-or-later
-- What the owner changed about the queue (openspec/changes/publish-from-queue/design.md).
-- The queue itself is every finished entry without a number; this table only keeps
-- the dates the owner chose and the entries taken out.

CREATE TABLE IF NOT EXISTS queue_choices (
  item_key VARCHAR(24) NOT NULL PRIMARY KEY,
  pinned_at DATETIME NULL,
  taken_out TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL,
  KEY idx_queue_pinned (pinned_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
