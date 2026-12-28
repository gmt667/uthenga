-- Event ticketing, check-in, customer CRM and marketing tables.
-- These were created only by hand-run scripts (api/tie/vendor/events/_schema_*.php)
-- that carried a hard-coded database password and sample campaign figures, so a
-- normal deployment never had them and paid event bookings could not issue tickets.


ALTER TABLE ticket_types ADD COLUMN IF NOT EXISTS category varchar(60) NULL DEFAULT NULL AFTER `name`;

ALTER TABLE ticket_types ADD COLUMN IF NOT EXISTS internal_code varchar(40) NULL DEFAULT NULL AFTER `category`;

ALTER TABLE ticket_types ADD COLUMN IF NOT EXISTS fee_percent decimal(5,2) NOT NULL DEFAULT 10.00 AFTER `price`;

ALTER TABLE ticket_types ADD COLUMN IF NOT EXISTS max_per_customer int(10) unsigned NOT NULL DEFAULT 0 AFTER `total_quantity`;

ALTER TABLE ticket_types ADD COLUMN IF NOT EXISTS min_qty int(10) unsigned NOT NULL DEFAULT 1 AFTER `max_per_customer`;

ALTER TABLE ticket_types ADD COLUMN IF NOT EXISTS ticket_status varchar(20) NOT NULL DEFAULT 'ACTIVE' AFTER `is_active`;

ALTER TABLE ticket_types ADD COLUMN IF NOT EXISTS access_rules longtext NULL DEFAULT NULL AFTER `ticket_status`;

ALTER TABLE ticket_types ADD COLUMN IF NOT EXISTS branding longtext NULL DEFAULT NULL AFTER `access_rules`;

CREATE TABLE IF NOT EXISTS event_tickets (
  id varchar(40) NOT NULL,
  listing_id varchar(30) NOT NULL,
  ticket_type_id bigint(20) unsigned NOT NULL,
  booking_id varchar(20) DEFAULT NULL,
  holder_name varchar(120) NOT NULL,
  holder_email varchar(180) DEFAULT NULL,
  holder_phone varchar(30) DEFAULT NULL,
  qr_token char(64) NOT NULL,
  verification_signature varchar(96) DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'ISSUED',
  checked_in_at datetime DEFAULT NULL,
  checked_in_by varchar(30) DEFAULT NULL,
  transferred_to_id varchar(40) DEFAULT NULL,
  last_sent_at datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_evticket_listing (listing_id),
  KEY idx_evticket_type (ticket_type_id),
  KEY idx_evticket_booking (booking_id),
  KEY idx_evticket_status (status),
  KEY idx_evticket_qr (qr_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_ticket_refunds (
  id varchar(30) NOT NULL,
  listing_id varchar(30) NOT NULL,
  booking_id varchar(20) DEFAULT NULL,
  ticket_id varchar(40) DEFAULT NULL,
  amount decimal(15,2) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT 'MWK',
  reason varchar(255) DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'PENDING',
  requested_by varchar(30) DEFAULT NULL,
  requested_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at datetime DEFAULT NULL,
  decided_by varchar(30) DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_refund_listing (listing_id),
  KEY idx_refund_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_ticket_transfers (
  id varchar(30) NOT NULL,
  listing_id varchar(30) NOT NULL,
  ticket_id varchar(40) NOT NULL,
  from_holder_name varchar(120) NOT NULL,
  to_holder_name varchar(120) NOT NULL,
  to_phone varchar(30) DEFAULT NULL,
  to_email varchar(180) DEFAULT NULL,
  initiated_by varchar(30) DEFAULT NULL,
  initiated_by_type varchar(20) NOT NULL DEFAULT 'CUSTOMER',
  reason varchar(255) DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'PENDING',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at datetime DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_transfer_ticket (ticket_id),
  KEY idx_transfer_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_ticket_audit (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  listing_id varchar(30) NOT NULL,
  ticket_type_id bigint(20) unsigned DEFAULT NULL,
  ticket_id varchar(40) DEFAULT NULL,
  booking_id varchar(20) DEFAULT NULL,
  actor_id varchar(30) DEFAULT NULL,
  actor_name varchar(120) DEFAULT NULL,
  action varchar(60) NOT NULL,
  details longtext DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_listing (listing_id),
  KEY idx_audit_ticket (ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS checkin_scans (
      id bigint unsigned NOT NULL AUTO_INCREMENT,
      request_id varchar(32) NOT NULL,
      listing_id varchar(30) NOT NULL,
      ticket_id varchar(64) DEFAULT NULL,
      booking_id varchar(20) DEFAULT NULL,
      decision varchar(20) NOT NULL,
      reason_code varchar(40) DEFAULT NULL,
      gate varchar(40) DEFAULT NULL,
      device_id varchar(40) DEFAULT NULL,
      operator_id varchar(30) DEFAULT NULL,
      operator_name varchar(120) DEFAULT NULL,
      source varchar(20) NOT NULL DEFAULT 'scan',
      idempotency_key varchar(48) DEFAULT NULL,
      details json DEFAULT NULL,
      created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      KEY idx_ck_listing (listing_id, created_at),
      KEY idx_ck_ticket (ticket_id),
      KEY idx_ck_key (idempotency_key)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE event_tickets ADD COLUMN IF NOT EXISTS checked_out_at datetime DEFAULT NULL;

ALTER TABLE event_tickets ADD COLUMN IF NOT EXISTS checked_out_by varchar(30) DEFAULT NULL;

ALTER TABLE event_tickets ADD COLUMN IF NOT EXISTS checked_out_gate varchar(40) DEFAULT NULL;

ALTER TABLE event_tickets ADD COLUMN IF NOT EXISTS checked_in_gate varchar(40) NULL DEFAULT NULL AFTER `checked_in_by`;

CREATE TABLE IF NOT EXISTS events_customer_notes (
  id varchar(40) NOT NULL,
  vendor_id varchar(40) NOT NULL,
  customer_id varchar(40) NOT NULL,
  note text NOT NULL,
  author_name varchar(100) NOT NULL DEFAULT 'Organizer',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cus_notes_vendor (vendor_id),
  KEY idx_cus_notes_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events_customer_segments (
  id varchar(40) NOT NULL,
  vendor_id varchar(40) NOT NULL,
  title varchar(150) NOT NULL,
  description varchar(255) DEFAULT NULL,
  rules_json text DEFAULT NULL,
  customer_count int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cus_seg_vendor (vendor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events_customer_tags (
  id varchar(40) NOT NULL,
  vendor_id varchar(40) NOT NULL,
  customer_id varchar(40) NOT NULL,
  tag_name varchar(60) NOT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_cus_tag (vendor_id, customer_id, tag_name),
  KEY idx_cus_tags_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events_marketing_campaigns (
  id varchar(40) NOT NULL,
  listing_id varchar(30) NOT NULL,
  title varchar(200) NOT NULL,
  objective varchar(60) NOT NULL DEFAULT 'Ticket Sales',
  status varchar(20) NOT NULL DEFAULT 'active',
  target_audience varchar(100) NOT NULL DEFAULT 'All Customers',
  offer_type varchar(40) DEFAULT 'none',
  offer_val varchar(100) DEFAULT NULL,
  channel varchar(40) NOT NULL DEFAULT 'marketplace',
  start_date date DEFAULT NULL,
  end_date date DEFAULT NULL,
  auto_stop tinyint(1) NOT NULL DEFAULT 1,
  reach_count int(11) NOT NULL DEFAULT 0,
  click_count int(11) NOT NULL DEFAULT 0,
  sales_count int(11) NOT NULL DEFAULT 0,
  revenue_attributed decimal(12,2) NOT NULL DEFAULT 0.00,
  conversion_rate decimal(5,2) NOT NULL DEFAULT 0.00,
  headline text DEFAULT NULL,
  body_text text DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mkt_cmp_listing (listing_id),
  KEY idx_mkt_cmp_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events_marketing_promotions (
  id varchar(40) NOT NULL,
  listing_id varchar(30) NOT NULL,
  title varchar(200) NOT NULL,
  discount_text varchar(100) NOT NULL,
  valid_until date DEFAULT NULL,
  usage_limit int(11) NOT NULL DEFAULT 100,
  used_count int(11) NOT NULL DEFAULT 0,
  revenue_attributed decimal(12,2) NOT NULL DEFAULT 0.00,
  status varchar(20) NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mkt_prm_listing (listing_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events_marketing_promocodes (
  id varchar(40) NOT NULL,
  code varchar(50) NOT NULL,
  listing_id varchar(30) DEFAULT NULL,
  discount_type varchar(50) NOT NULL,
  usage_cap int(11) NOT NULL DEFAULT 100,
  used_count int(11) NOT NULL DEFAULT 0,
  sales_count int(11) NOT NULL DEFAULT 0,
  revenue_attributed decimal(12,2) NOT NULL DEFAULT 0.00,
  status varchar(20) NOT NULL DEFAULT 'Active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY idx_mkt_code_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events_marketing_adcards (
  id varchar(40) NOT NULL,
  listing_id varchar(30) DEFAULT NULL,
  template varchar(40) NOT NULL DEFAULT 'announcement',
  headline varchar(255) NOT NULL,
  subtitle varchar(255) DEFAULT NULL,
  price_badge varchar(100) DEFAULT NULL,
  cta_text varchar(50) NOT NULL DEFAULT 'GET TICKETS',
  accent_color varchar(20) NOT NULL DEFAULT '#f97316',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vendor wallets, withdrawal requests and payouts. IDs match vendors.id / users.id.
CREATE TABLE IF NOT EXISTS vendor_wallets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vendor_id VARCHAR(30) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'MWK',
  balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  pending_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_vendor_wallet_vendor (vendor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS withdrawal_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_reference VARCHAR(150) NULL,
  vendor_id VARCHAR(30) NOT NULL,
  wallet_id BIGINT UNSIGNED NULL,
  amount DECIMAL(15,2) NOT NULL,
  charges DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  currency CHAR(3) NOT NULL DEFAULT 'MWK',
  request_method VARCHAR(100) NOT NULL,
  destination VARCHAR(255) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  reviewed_by VARCHAR(30) NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_withdrawals_vendor (vendor_id),
  KEY idx_withdrawals_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS vendor_payouts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vendor_id VARCHAR(30) NOT NULL,
  wallet_id BIGINT UNSIGNED NULL,
  amount DECIMAL(15,2) NOT NULL,
  charges DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  currency CHAR(3) NOT NULL DEFAULT 'MWK',
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  payout_method VARCHAR(100) NULL,
  transaction_reference VARCHAR(150) NULL,
  processed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_vendor_payouts_vendor (vendor_id),
  KEY idx_vendor_payouts_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
