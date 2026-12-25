-- Version 2, step 3: 1v1 matches.

ALTER TABLE users ADD COLUMN IF NOT EXISTS rating SMALLINT UNSIGNED NOT NULL DEFAULT 1000;
ALTER TABLE users ADD COLUMN IF NOT EXISTS versus_played INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN IF NOT EXISTS versus_wins INT UNSIGNED NOT NULL DEFAULT 0;
-- The match a player waits for or plays. It allows one match at a time.
ALTER TABLE users ADD COLUMN IF NOT EXISTS active_match_id INT UNSIGNED NULL;
CREATE INDEX IF NOT EXISTS users_versus_ranking ON users (role, rating);

-- A match with one player is waiting: for anyone (ranked) or for a friend with the code.
CREATE TABLE IF NOT EXISTS matches (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind        ENUM('ranked','friend') NOT NULL,
  status      ENUM('waiting','playing','finished','cancelled') NOT NULL DEFAULT 'waiting',
  invite_code CHAR(16) CHARACTER SET ascii NULL,
  case_id     INT UNSIGNED NULL,
  rated       TINYINT NOT NULL DEFAULT 0,
  created_at  DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  starts_at   DATETIME(3) NULL,
  ends_at     DATETIME(3) NULL,
  finished_at DATETIME(3) NULL,
  winner_id   INT UNSIGNED NULL,
  end_reason  ENUM('solved','left','time') NULL,
  UNIQUE KEY matches_invite (invite_code),
  KEY matches_waiting (status, kind, created_at),
  KEY matches_case (case_id),
  KEY matches_winner (winner_id),
  CONSTRAINT matches_case_fk FOREIGN KEY (case_id) REFERENCES cases (id),
  CONSTRAINT matches_winner_fk FOREIGN KEY (winner_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_players (
  match_id      INT UNSIGNED NOT NULL,
  user_id       INT UNSIGNED NOT NULL,
  last_seen_at  DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  wrong_count   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until  DATETIME(3) NULL,
  rating_before SMALLINT UNSIGNED NULL,
  rating_after  SMALLINT UNSIGNED NULL,
  PRIMARY KEY (match_id, user_id),
  KEY match_players_user (user_id, match_id),
  CONSTRAINT match_players_match_fk FOREIGN KEY (match_id) REFERENCES matches (id) ON DELETE CASCADE,
  CONSTRAINT match_players_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_submissions (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  match_id   INT UNSIGNED NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  answer     VARCHAR(200) NOT NULL,
  is_correct TINYINT NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY match_submissions_match (match_id),
  KEY match_submissions_user (user_id),
  CONSTRAINT match_submissions_match_fk FOREIGN KEY (match_id) REFERENCES matches (id) ON DELETE CASCADE,
  CONSTRAINT match_submissions_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
