-- SPDX-License-Identifier: AGPL-3.0-or-later
-- Key for the iPhone shortcut (openspec/changes/upload-from-share-sheet/design.md). Only its hash is stored.

CREATE TABLE IF NOT EXISTS upload_keys (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  key_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  UNIQUE KEY uq_upload_keys_hash (key_hash),
  CONSTRAINT fk_upload_keys_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
