-- One-time codes that confirm a new account's email (or phone), and the
-- counters that throttle password and code guessing.
CREATE TABLE IF NOT EXISTS account_verification_codes (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       VARCHAR(30) NOT NULL,
  channel       VARCHAR(10) NOT NULL DEFAULT 'email',
  code_hash     VARCHAR(255) NOT NULL,
  attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at    DATETIME NOT NULL,
  consumed_at   DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_verification_user (user_id, created_at),
  CONSTRAINT fk_verification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auth_throttle (
  bucket        CHAR(64) NOT NULL PRIMARY KEY,
  failures      INT UNSIGNED NOT NULL DEFAULT 0,
  window_start  DATETIME NOT NULL,
  KEY idx_auth_throttle_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Referral code used at sign-up; rewards are paid only once the account is verified.
ALTER TABLE users ADD COLUMN IF NOT EXISTS pending_referral_code VARCHAR(50) NULL;
