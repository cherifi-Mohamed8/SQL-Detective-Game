-- SQL Detective Game: MariaDB / MySQL schema.
-- All times are UTC. DATETIME(3) keeps milliseconds, which a future
-- first-to-solve mode needs.

CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  role          ENUM('guest','player','admin') NOT NULL DEFAULT 'guest',
  username      VARCHAR(24)  NULL,
  email         VARCHAR(190) NULL,
  password_hash VARCHAR(255) NULL,
  -- Stored totals, recalculated in the same transaction as every solve.
  score         INT UNSIGNED NOT NULL DEFAULT 0,
  solved_count  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  solve_ms      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY users_username (username),
  UNIQUE KEY users_email (email),
  KEY users_ranking (role, score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sessions (
  token_hash   BINARY(32) NOT NULL PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at   DATETIME NOT NULL,
  KEY sessions_user (user_id),
  KEY sessions_expiry (expires_at),
  CONSTRAINT sessions_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cases (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug           VARCHAR(80)  NOT NULL,
  title          VARCHAR(120) NOT NULL,
  summary        VARCHAR(255) NOT NULL,
  story          TEXT NOT NULL,
  question       TEXT NOT NULL,
  difficulty     ENUM('easy','medium','hard') NOT NULL,
  answer_type    ENUM('text','integer','decimal','date') NOT NULL,
  points         SMALLINT UNSIGNED NOT NULL,
  starter_query  TEXT NOT NULL,
  solution_query TEXT NOT NULL,
  -- The SQLite file is storage/case-files/<file_key>.sqlite
  file_key       CHAR(32) CHARACTER SET ascii NOT NULL,
  file_sha256    CHAR(64) CHARACTER SET ascii NOT NULL,
  file_size      INT UNSIGNED NOT NULL,
  table_count    SMALLINT UNSIGNED NOT NULL,
  status         ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  sort_order     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  verified_at    DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY cases_slug (slug),
  KEY cases_listing (status, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS case_answers (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  case_id    INT UNSIGNED NOT NULL,
  answer     VARCHAR(200) NOT NULL,
  -- utf8mb4_bin: the PHP normalizer alone decides which answers are equal.
  normalized VARCHAR(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  UNIQUE KEY case_answers_value (case_id, normalized),
  CONSTRAINT case_answers_case_fk FOREIGN KEY (case_id) REFERENCES cases (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS case_hints (
  case_id  INT UNSIGNED NOT NULL,
  position TINYINT UNSIGNED NOT NULL,
  body     VARCHAR(1000) NOT NULL,
  PRIMARY KEY (case_id, position),
  CONSTRAINT case_hints_position CHECK (position BETWEEN 1 AND 3),
  CONSTRAINT case_hints_case_fk FOREIGN KEY (case_id) REFERENCES cases (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per player and case. Cases with attempts cannot be hard-deleted.
CREATE TABLE IF NOT EXISTS attempts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  case_id     INT UNSIGNED NOT NULL,
  started_at  DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  solved_at   DATETIME(3) NULL,
  hints_used  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  wrong_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  score       SMALLINT UNSIGNED NULL,
  UNIQUE KEY attempts_user_case (user_id, case_id),
  KEY attempts_case (case_id),
  CONSTRAINT attempts_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT attempts_case_fk FOREIGN KEY (case_id) REFERENCES cases (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submissions (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  attempt_id INT UNSIGNED NOT NULL,
  answer     VARCHAR(200) NOT NULL,
  is_correct TINYINT(1) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY submissions_recent (attempt_id, created_at),
  CONSTRAINT submissions_attempt_fk FOREIGN KEY (attempt_id) REFERENCES attempts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  bucket     VARCHAR(100) CHARACTER SET ascii NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY rate_limits_recent (bucket, created_at),
  KEY rate_limits_age (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
