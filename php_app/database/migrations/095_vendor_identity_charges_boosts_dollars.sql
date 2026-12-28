-- Who is behind each business. The ID number is stored encrypted; only the last four are readable.
ALTER TABLE vendor_profiles ADD COLUMN IF NOT EXISTS nationality VARCHAR(60) NULL;
ALTER TABLE vendor_profiles ADD COLUMN IF NOT EXISTS id_type VARCHAR(20) NULL;
ALTER TABLE vendor_profiles ADD COLUMN IF NOT EXISTS id_number_enc VARCHAR(255) NULL;
ALTER TABLE vendor_profiles ADD COLUMN IF NOT EXISTS id_last4 VARCHAR(4) NULL;
ALTER TABLE vendor_profiles ADD COLUMN IF NOT EXISTS date_of_birth DATE NULL;
ALTER TABLE vendor_profiles ADD COLUMN IF NOT EXISTS tax_number VARCHAR(40) NULL;
ALTER TABLE vendor_profiles ADD COLUMN IF NOT EXISTS district VARCHAR(60) NULL;

-- New terms: 2% platform fee and 1% tax on every vendor sale. Older rules are closed, never rewritten.
-- Rows that already exist keep a tax rate of 0; rules made from now on carry 1.
ALTER TABLE uthenga_fee_rules ADD COLUMN IF NOT EXISTS tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0.000;
ALTER TABLE uthenga_fee_rules ALTER COLUMN tax_rate SET DEFAULT 1.000;
UPDATE uthenga_fee_rules SET effective_to = NOW()
 WHERE effective_to IS NULL AND service_category IN ('event','accommodation','tour','transport')
   AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM uthenga_fee_rules WHERE id LIKE 'terms2-%') done);
INSERT IGNORE INTO uthenga_fee_rules (id, service_category, commission_rate, service_fee, tax_rate, effective_from, created_at) VALUES
  ('terms2-event', 'event', 2.000, 0.00, 1.000, NOW(), NOW()),
  ('terms2-accommodation', 'accommodation', 2.000, 0.00, 1.000, NOW(), NOW()),
  ('terms2-tour', 'tour', 2.000, 0.00, 1.000, NOW(), NOW()),
  ('terms2-transport', 'transport', 2.000, 0.00, 1.000, NOW(), NOW());

-- One line per paid sale: what was taken and what is the business's.
CREATE TABLE IF NOT EXISTS uthenga_ticket_charges (
  booking_id   VARCHAR(20) NOT NULL PRIMARY KEY,
  vendor_id    VARCHAR(30) NOT NULL,
  listing_id   VARCHAR(30) NOT NULL,
  tickets      INT UNSIGNED NOT NULL,
  gross_amount DECIMAL(15,2) NOT NULL,
  fee_rate     DECIMAL(6,3) NOT NULL,
  fee_amount   DECIMAL(15,2) NOT NULL,
  tax_rate     DECIMAL(6,3) NOT NULL,
  tax_amount   DECIMAL(15,2) NOT NULL,
  net_amount   DECIMAL(15,2) NOT NULL,
  sold_at      DATETIME NOT NULL,
  voided_at    DATETIME NULL,
  KEY idx_charges_vendor (vendor_id, sold_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- A poster a business pays to show at the top of the home page.
CREATE TABLE IF NOT EXISTS uthenga_poster_boosts (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vendor_id   VARCHAR(30) NOT NULL,
  listing_id  VARCHAR(30) NOT NULL,
  image_url   VARCHAR(500) NOT NULL,
  days        SMALLINT UNSIGNED NOT NULL,
  daily_rate  DECIMAL(12,2) NOT NULL,
  amount      DECIMAL(12,2) NOT NULL,
  status      VARCHAR(12) NOT NULL DEFAULT 'pending',
  note        VARCHAR(300) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL,
  reviewed_by VARCHAR(30) NULL,
  starts_at   DATETIME NULL,
  ends_at     DATETIME NULL,
  KEY idx_boost_live (status, ends_at),
  KEY idx_boost_vendor (vendor_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- The books stay in kwacha. When a customer chooses dollars, what they are charged is kept beside it.
ALTER TABLE uthenga_payment_intents ADD COLUMN IF NOT EXISTS charge_currency CHAR(3) NULL;
ALTER TABLE uthenga_payment_intents ADD COLUMN IF NOT EXISTS charge_amount DECIMAL(12,2) NULL;
ALTER TABLE shop_orders ADD COLUMN IF NOT EXISTS charge_currency CHAR(3) NULL;
ALTER TABLE shop_orders ADD COLUMN IF NOT EXISTS charge_amount DECIMAL(12,2) NULL;

-- Whether someone has confirmed that a shop price is right.
ALTER TABLE shop_products ADD COLUMN IF NOT EXISTS price_checked TINYINT(1) NOT NULL DEFAULT 0;
