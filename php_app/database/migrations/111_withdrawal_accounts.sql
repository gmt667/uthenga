-- Every account a business (or Uthenga itself, owner 'uthenga') can be paid into. One is chosen; the office checks each before money goes there.
CREATE TABLE IF NOT EXISTS uthenga_payout_accounts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  owner_id VARCHAR(30) NOT NULL,
  kind VARCHAR(10) NOT NULL,
  bank_name VARCHAR(120) NULL,
  holder_name VARCHAR(160) NOT NULL DEFAULT '',
  number VARCHAR(60) NOT NULL,
  branch VARCHAR(120) NULL,
  state VARCHAR(12) NOT NULL DEFAULT 'PENDING',
  is_main TINYINT(1) NOT NULL DEFAULT 0,
  wanted TINYINT(1) NOT NULL DEFAULT 1,
  checked_by VARCHAR(30) NULL,
  checked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  removed_at DATETIME NULL,
  KEY by_owner (owner_id, removed_at),
  KEY by_state (state, removed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- Money sent to a business through a payment service. A row is written before the service is asked, so a send is never lost or repeated.
CREATE TABLE IF NOT EXISTS uthenga_payout_sends (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  vendor_id VARCHAR(30) NOT NULL,
  account_id INT UNSIGNED NOT NULL,
  last_line BIGINT NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  service VARCHAR(20) NOT NULL,
  is_test TINYINT(1) NOT NULL DEFAULT 0,
  our_ref VARCHAR(40) NOT NULL,
  their_ref VARCHAR(80) NULL,
  state VARCHAR(12) NOT NULL DEFAULT 'SENDING',
  said VARCHAR(300) NULL,
  asked_by VARCHAR(30) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY once (our_ref),
  KEY open_ones (vendor_id, state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- Signed messages from OneKhusa, kept once each.
CREATE TABLE IF NOT EXISTS uthenga_service_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  service VARCHAR(20) NOT NULL,
  event VARCHAR(40) NOT NULL,
  our_ref VARCHAR(60) NOT NULL,
  their_ref VARCHAR(80) NOT NULL DEFAULT '',
  amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  state VARCHAR(4) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY one_each (service, event, our_ref, their_ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
