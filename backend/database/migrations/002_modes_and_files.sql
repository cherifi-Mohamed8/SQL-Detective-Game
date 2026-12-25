-- Version 2, step 1: single player and 1v1 are separate, case files live in
-- the database, and solving time no longer counts in single player.

ALTER TABLE users ADD COLUMN IF NOT EXISTS wrong_total INT UNSIGNED NOT NULL DEFAULT 0 AFTER solved_count;
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_solved_at DATETIME(3) NULL AFTER wrong_total;
ALTER TABLE users DROP COLUMN IF EXISTS solve_ms;

UPDATE users u
JOIN (SELECT user_id, SUM(wrong_count) AS wrong, MAX(solved_at) AS last_solved
      FROM attempts WHERE solved_at IS NOT NULL GROUP BY user_id) t ON t.user_id = u.id
SET u.wrong_total = t.wrong, u.last_solved_at = t.last_solved;

ALTER TABLE cases ADD COLUMN IF NOT EXISTS mode ENUM('solo','versus') NOT NULL DEFAULT 'solo' AFTER slug;
CREATE INDEX IF NOT EXISTS cases_mode_listing ON cases (mode, status, sort_order);

-- SQLite files in parts, so one part always fits in a database packet.
CREATE TABLE IF NOT EXISTS case_files (
  file_key CHAR(32) CHARACTER SET ascii NOT NULL,
  part     SMALLINT UNSIGNED NOT NULL,
  data     MEDIUMBLOB NOT NULL,
  PRIMARY KEY (file_key, part)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
