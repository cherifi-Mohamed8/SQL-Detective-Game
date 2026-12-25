-- Cases belong to a chapter, happen at a real place and time, and end with a
-- note about what is true. Tutorial cases have guided steps.

ALTER TABLE cases ADD COLUMN IF NOT EXISTS chapter VARCHAR(20) CHARACTER SET ascii NULL AFTER mode;
ALTER TABLE cases ADD COLUMN IF NOT EXISTS setting VARCHAR(120) NOT NULL DEFAULT '' AFTER title;
ALTER TABLE cases ADD COLUMN IF NOT EXISTS history_note TEXT NULL AFTER question;

CREATE TABLE IF NOT EXISTS case_steps (
  case_id       INT UNSIGNED NOT NULL,
  position      TINYINT UNSIGNED NOT NULL,
  title         VARCHAR(80) NOT NULL,
  body          TEXT NOT NULL,
  example       TEXT NOT NULL,
  task          TEXT NOT NULL,
  -- Its result is what the player's query must return.
  solution      TEXT NOT NULL,
  -- SQL words the player's query must contain, separated by commas.
  needs         VARCHAR(100) NOT NULL DEFAULT '',
  -- 1 when the order of the rows matters.
  ordered       TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (case_id, position),
  CONSTRAINT case_steps_case_fk FOREIGN KEY (case_id) REFERENCES cases (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE attempts ADD COLUMN IF NOT EXISTS steps_done TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER wrong_count;
