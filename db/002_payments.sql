-- Trillion Joy order backend: schema version 2 (online payment of the hamper amount with Paystack)
-- Import ONCE, after 001_init.sql, in phpMyAdmin > (your database) > Import.
-- Works on MariaDB 10.4+ and MySQL 8.0.16+.
-- Holds no customer personal data: the payer is identified only through the order.

SET NAMES utf8mb4;

-- One row per payment attempt. An order can have several attempts (abandoned, failed, then paid).
-- An order is marked paid only from here, after the payment provider confirmed the attempt server-to-server
-- and the confirmed amount and currency matched this row and the order.
CREATE TABLE payments (
  id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id                BIGINT UNSIGNED NOT NULL,
  reference               VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  provider                ENUM('paystack') NOT NULL DEFAULT 'paystack',
  mode                    ENUM('test','live') NOT NULL,
  purpose                 ENUM('hamper') NOT NULL DEFAULT 'hamper',
  amount_kobo             BIGINT UNSIGNED NOT NULL,
  currency                CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT 'NGN',
  status                  ENUM('initializing','initialized','success','failed','abandoned','amount_mismatch','init_failed') NOT NULL DEFAULT 'initializing',
  provider_transaction_id BIGINT UNSIGNED NULL DEFAULT NULL,
  channel                 VARCHAR(30) NULL DEFAULT NULL,
  gateway_response        VARCHAR(120) NULL DEFAULT NULL,
  paid_at                 DATETIME(3) NULL DEFAULT NULL,
  verified_at             DATETIME(3) NULL DEFAULT NULL,
  created_at              DATETIME(3) NOT NULL,
  updated_at              DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_reference (reference),
  KEY ix_payments_order (order_id, created_at),
  KEY ix_payments_status (status, created_at),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE RESTRICT,
  CONSTRAINT ck_payments_amount CHECK (amount_kobo > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Two more emails per paid order: the customer's payment receipt and the team's "paid" notice.
ALTER TABLE email_outbox
  MODIFY kind ENUM('team_notification','customer_confirmation','customer_payment_receipt','team_payment_notification') NOT NULL;

-- Payments that need a person: a confirmed amount that did not match the order (never marked paid),
-- or an order paid more than once (refund the extra payment in the Paystack dashboard).
-- Check this daily in phpMyAdmin, next to orders_needing_attention.
CREATE VIEW payments_needing_attention AS
  SELECT p.id, o.reference AS order_reference, o.is_test, p.reference AS payment_reference, p.mode, p.status,
         p.amount_kobo, o.items_subtotal_kobo, p.paid_at, p.gateway_response
  FROM payments p
  JOIN orders o ON o.id = p.order_id
  WHERE p.status = 'amount_mismatch'
     OR (p.status = 'success' AND (SELECT COUNT(*) FROM payments p2 WHERE p2.order_id = p.order_id AND p2.status = 'success') > 1);

INSERT INTO schema_migrations (version, applied_at) VALUES (2, UTC_TIMESTAMP());
