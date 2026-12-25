-- Version 2, step 2: Google sign-in, confirmed emails and password reset.

ALTER TABLE users ADD COLUMN IF NOT EXISTS google_sub VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER password_hash;
ALTER TABLE users ADD COLUMN IF NOT EXISTS email_verified_at DATETIME NULL AFTER google_sub;
CREATE UNIQUE INDEX IF NOT EXISTS users_google ON users (google_sub);

-- One-time links sent by email. Only the hash of a link is stored.
CREATE TABLE IF NOT EXISTS email_tokens (
  token_hash BINARY(32) NOT NULL PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  purpose    ENUM('verify','reset') NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY email_tokens_user (user_id, purpose),
  KEY email_tokens_expiry (expires_at),
  CONSTRAINT email_tokens_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Google users who still have to choose a username.
CREATE TABLE IF NOT EXISTS pending_signups (
  token_hash BINARY(32) NOT NULL PRIMARY KEY,
  google_sub VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  email      VARCHAR(190) NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY pending_signups_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
