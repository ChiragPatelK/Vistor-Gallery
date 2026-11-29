-- Visitor Photo Slideshow: database schema (Milestone 2)
-- Follows ARCHITECTURE.md section 5 and the assumptions in ASSUMPTIONS.md.
--
-- How to run: php bin/install.php
-- It can also be imported with phpMyAdmin or the mysql client.
-- Safe to run more than once: tables use IF NOT EXISTS and the seed uses INSERT IGNORE.
--
-- Notes
-- All times are stored in UTC. The app sets the session time zone to +00:00.
-- Every table uses InnoDB (transactions, row locks, foreign keys) and utf8mb4.
-- Every statement ends with a semicolon at the end of a line. Comments never contain one.

-- Visitors: one row per registered visitor.
-- name_key is the sign-in name lowercased, trimmed and single-spaced by PHP (V2).
-- It uses a binary collation so uniqueness is exact after that normalisation.
CREATE TABLE IF NOT EXISTS visitors (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name_key VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  display_name VARCHAR(30) NOT NULL,
  pin_hash VARCHAR(255) NOT NULL,
  failed_pin_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_visitors_name_key (name_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Uploads: one row per completed upload.
-- completion_seq records upload completion order. It is unique and assigned
-- inside the upload transaction from the upload_seq counter in settings.
CREATE TABLE IF NOT EXISTS uploads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  visitor_id BIGINT UNSIGNED NOT NULL,
  completion_seq BIGINT UNSIGNED NOT NULL,
  consented_at DATETIME NOT NULL,
  photo_count TINYINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_uploads_completion_seq (completion_seq),
  KEY idx_uploads_visitor_created (visitor_id, created_at),
  CONSTRAINT fk_uploads_visitor FOREIGN KEY (visitor_id) REFERENCES visitors (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Photos: one row per stored photo.
-- uploaded_at is used for retention only and never for ordering.
CREATE TABLE IF NOT EXISTS photos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  visitor_id BIGINT UNSIGNED NOT NULL,
  upload_id BIGINT UNSIGNED NOT NULL,
  file_name VARCHAR(64) NOT NULL,
  is_hidden TINYINT(1) NOT NULL DEFAULT 0,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_photos_file_name (file_name),
  KEY idx_photos_visitor_uploaded (visitor_id, uploaded_at),
  KEY idx_photos_uploaded (uploaded_at),
  KEY idx_photos_upload (upload_id),
  CONSTRAINT fk_photos_visitor FOREIGN KEY (visitor_id) REFERENCES visitors (id) ON DELETE CASCADE,
  CONSTRAINT fk_photos_upload FOREIGN KEY (upload_id) REFERENCES uploads (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Displays: playback state of each open slideshow page.
-- turn_visitor_id, turn_kind and resume_visitor_id hold the mode B turn state.
-- play_seq, plan_ver, cur_slot, cur_ver and issued_plan protect the playback sequence.
CREATE TABLE IF NOT EXISTS displays (
  display_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  baseline_seq BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `mode` CHAR(1) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'A',
  pass_number INT UNSIGNED NOT NULL DEFAULT 1,
  shuffle_seed INT UNSIGNED NOT NULL DEFAULT 0,
  turn_visitor_id BIGINT UNSIGNED NULL DEFAULT NULL,
  turn_kind ENUM('normal', 'priority') NULL DEFAULT NULL,
  resume_visitor_id BIGINT UNSIGNED NULL DEFAULT NULL,
  play_seq BIGINT UNSIGNED NOT NULL DEFAULT 0,
  plan_ver INT UNSIGNED NOT NULL DEFAULT 1,
  cur_slot BIGINT UNSIGNED NULL DEFAULT NULL,
  cur_ver INT UNSIGNED NULL DEFAULT NULL,
  issued_plan JSON NULL,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (display_id),
  KEY idx_displays_last_seen (last_seen_at),
  KEY idx_displays_turn_visitor (turn_visitor_id),
  KEY idx_displays_resume_visitor (resume_visitor_id),
  CONSTRAINT fk_displays_turn_visitor FOREIGN KEY (turn_visitor_id) REFERENCES visitors (id) ON DELETE SET NULL,
  CONSTRAINT fk_displays_resume_visitor FOREIGN KEY (resume_visitor_id) REFERENCES visitors (id) ON DELETE SET NULL,
  CONSTRAINT chk_displays_mode CHECK (`mode` IN ('A', 'B', 'C'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Display plays: a marker table, not a log.
-- It keeps the latest pass in which each photo or name card played on a display.
-- Exactly one of photo_id and card_visitor_id must be set.
-- MySQL does not allow a CHECK constraint on columns used by cascading foreign keys,
-- so the PHP code enforces that rule.
CREATE TABLE IF NOT EXISTS display_plays (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  display_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  photo_id BIGINT UNSIGNED NULL DEFAULT NULL,
  card_visitor_id BIGINT UNSIGNED NULL DEFAULT NULL,
  last_pass_number INT UNSIGNED NOT NULL,
  last_mode CHAR(1) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  confirmed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plays_display_photo (display_id, photo_id),
  UNIQUE KEY uq_plays_display_card (display_id, card_visitor_id),
  KEY idx_plays_photo (photo_id),
  KEY idx_plays_card_visitor (card_visitor_id),
  CONSTRAINT fk_plays_display FOREIGN KEY (display_id) REFERENCES displays (display_id) ON DELETE CASCADE,
  CONSTRAINT fk_plays_photo FOREIGN KEY (photo_id) REFERENCES photos (id) ON DELETE CASCADE,
  CONSTRAINT fk_plays_card_visitor FOREIGN KEY (card_visitor_id) REFERENCES visitors (id) ON DELETE CASCADE,
  CONSTRAINT chk_plays_last_mode CHECK (last_mode IN ('A', 'B', 'C'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pending file deletions: files that must still be deleted, plus upload staging records.
-- It stores a file name and not a foreign key, so a row survives after its photo row is gone.
-- For upload_staging rows, delete_after is a lease that the upload keeps extending.
CREATE TABLE IF NOT EXISTS pending_file_deletions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  file_name VARCHAR(64) NOT NULL,
  reason ENUM('upload_staging', 'deleted_photo', 'abandoned_upload') NOT NULL,
  delete_after DATETIME NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  last_error VARCHAR(255) NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pending_file_name (file_name),
  KEY idx_pending_delete_after (delete_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Settings: admin-editable settings and a little system state.
CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(50) NOT NULL,
  setting_value VARCHAR(255) NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed values. Admin-editable: slideshow_mode, still_seconds, retention_days, effects_level.
-- System state: upload_seq, last_cleanup_at, admin_failed_attempts, admin_locked_until.
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('slideshow_mode', 'A'),
  ('still_seconds', '4'),
  ('retention_days', '7'),
  ('effects_level', 'auto'),
  ('upload_seq', '0'),
  ('last_cleanup_at', '1970-01-01 00:00:00'),
  ('admin_failed_attempts', '0'),
  ('admin_locked_until', '1970-01-01 00:00:00');
