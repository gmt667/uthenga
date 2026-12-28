-- Scan to pay. A payment request is one amount owed to one business; its token
-- is what the QR code carries. A counter code is the printed QR at a till: the
-- customer types the amount, which creates a payment request.
CREATE TABLE IF NOT EXISTS payment_requests (
  token        VARCHAR(40)   NOT NULL PRIMARY KEY,
  vendor_id    VARCHAR(30)   NOT NULL,
  amount       DECIMAL(15,2) NOT NULL,
  currency     CHAR(3)       NOT NULL DEFAULT 'MWK',
  description  VARCHAR(200)  NOT NULL,
  source       VARCHAR(10)   NOT NULL DEFAULT 'vendor',
  fee_category VARCHAR(30)   NOT NULL DEFAULT 'event',
  status       VARCHAR(12)   NOT NULL DEFAULT 'open',
  claimed_by   VARCHAR(30)   NULL,
  claimed_at   DATETIME      NULL,
  paid_by      VARCHAR(30)   NULL,
  paid_at      DATETIME      NULL,
  receipt_number VARCHAR(64) NULL,
  expires_at   DATETIME      NOT NULL,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_payment_requests_vendor (vendor_id, created_at),
  KEY idx_payment_requests_claim (claimed_by, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vendor_counter_codes (
  vendor_id  VARCHAR(30) NOT NULL PRIMARY KEY,
  code       VARCHAR(20) NOT NULL,
  is_active  TINYINT(1)  NOT NULL DEFAULT 1,
  created_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_vendor_counter_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
