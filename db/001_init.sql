-- Trillion Joy order backend: schema version 1
-- Import ONCE in cPanel > phpMyAdmin > (your database) > Import.
-- Works on MariaDB 10.4+ and MySQL 8.0.16+ (CHECK constraints are enforced on both).
-- All times are stored in UTC. All money is stored in kobo (1 naira = 100 kobo) as whole numbers.

SET NAMES utf8mb4;

CREATE TABLE orders (
  id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference               CHAR(15) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  idempotency_key         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  request_hash            BINARY(32) NOT NULL,
  is_test                 TINYINT(1) NOT NULL DEFAULT 0,

  order_status            ENUM('new','confirmed','processing','ready','dispatched','delivered','cancelled') NOT NULL DEFAULT 'new',

  -- Hamper payment and delivery payment are tracked separately and are never combined.
  hamper_payment_status   ENUM('unpaid','pending','paid','refunded','failed') NOT NULL DEFAULT 'unpaid',
  delivery_fee_kobo       BIGINT UNSIGNED NULL DEFAULT NULL,
  delivery_payment_status ENUM('not_quoted','quoted','paid','waived') NOT NULL DEFAULT 'not_quoted',

  currency                CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT 'NGN',
  items_subtotal_kobo     BIGINT UNSIGNED NOT NULL,
  item_count              SMALLINT UNSIGNED NOT NULL,
  catalog_version         CHAR(12) CHARACTER SET ascii NOT NULL,

  customer_name           VARCHAR(80)  NOT NULL,
  customer_email          VARCHAR(254) NOT NULL,
  customer_phone          VARCHAR(16)  CHARACTER SET ascii NOT NULL,
  delivery_state          VARCHAR(40)  NOT NULL,
  delivery_city_lga       VARCHAR(80)  NOT NULL,
  delivery_address        VARCHAR(300) NOT NULL,
  delivery_instructions   VARCHAR(500) NULL DEFAULT NULL,

  possible_duplicate_of   BIGINT UNSIGNED NULL DEFAULT NULL,
  ip_hash                 BINARY(32) NULL DEFAULT NULL,
  personal_data_erased_at DATETIME(3) NULL DEFAULT NULL,
  created_at              DATETIME(3) NOT NULL,
  updated_at              DATETIME(3) NOT NULL,

  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_reference (reference),
  UNIQUE KEY uq_orders_idempotency (idempotency_key),
  KEY ix_orders_created (created_at),
  KEY ix_orders_status (order_status, created_at),
  KEY ix_orders_hamper_payment (hamper_payment_status, created_at),
  KEY ix_orders_delivery_payment (delivery_payment_status, created_at),
  KEY ix_orders_email (customer_email),
  KEY ix_orders_phone (customer_phone),
  KEY ix_orders_test (is_test),
  CONSTRAINT fk_orders_duplicate FOREIGN KEY (possible_duplicate_of) REFERENCES orders (id) ON DELETE SET NULL,
  -- A delivery fee exists only once it has been quoted; until then it is NULL.
  CONSTRAINT ck_orders_delivery_fee CHECK (
       (delivery_payment_status = 'not_quoted' AND delivery_fee_kobo IS NULL)
    OR (delivery_payment_status IN ('quoted','paid') AND delivery_fee_kobo IS NOT NULL)
    OR (delivery_payment_status = 'waived' AND (delivery_fee_kobo IS NULL OR delivery_fee_kobo = 0))
  ),
  CONSTRAINT ck_orders_items CHECK (item_count >= 1 AND items_subtotal_kobo > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_items (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id          BIGINT UNSIGNED NOT NULL,
  product_id        VARCHAR(32) CHARACTER SET ascii NOT NULL,
  product_name      VARCHAR(120) NOT NULL,
  unit_price_kobo   BIGINT UNSIGNED NOT NULL,
  quantity          SMALLINT UNSIGNED NOT NULL,
  line_total_kobo   BIGINT UNSIGNED NOT NULL,
  contents_snapshot JSON NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_items_order_product (order_id, product_id),
  KEY ix_items_product (product_id),
  CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE RESTRICT,
  CONSTRAINT ck_items_quantity CHECK (quantity BETWEEN 1 AND 99),
  CONSTRAINT ck_items_total CHECK (line_total_kobo = unit_price_kobo * quantity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit trail. Holds no personal data.
CREATE TABLE order_events (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id   BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(40) CHARACTER SET ascii NOT NULL,
  detail     VARCHAR(255) NULL DEFAULT NULL,
  actor      VARCHAR(40) NOT NULL DEFAULT 'system',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_events_order (order_id, created_at),
  CONSTRAINT fk_events_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Emails waiting to be sent. Written in the same transaction as the order.
-- Recipients are not copied here: they are read from the order (customer) or the private config (team).
-- message_id is fixed when the row is created, so every retry of one email carries the same Message-ID.
CREATE TABLE email_outbox (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id        BIGINT UNSIGNED NOT NULL,
  kind            ENUM('team_notification','customer_confirmation') NOT NULL,
  message_id      VARCHAR(190) CHARACTER SET ascii NOT NULL,
  status          ENUM('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME(3) NOT NULL,
  locked_until    DATETIME(3) NULL DEFAULT NULL,
  lease_token     CHAR(32) CHARACTER SET ascii NULL DEFAULT NULL,
  last_error      VARCHAR(255) NULL DEFAULT NULL,
  outcome_unknown TINYINT(1) NOT NULL DEFAULT 0,
  sent_at         DATETIME(3) NULL DEFAULT NULL,
  created_at      DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_outbox_order_kind (order_id, kind),
  UNIQUE KEY uq_outbox_message_id (message_id),
  KEY ix_outbox_due (status, next_attempt_at),
  CONSTRAINT fk_outbox_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_limits (
  bucket       VARCHAR(80) CHARACTER SET ascii NOT NULL,
  window_start DATETIME NOT NULL,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket, window_start),
  KEY ix_rate_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

CREATE TABLE schema_migrations (
  version    INT UNSIGNED NOT NULL,
  applied_at DATETIME NOT NULL,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

-- Orders whose team notification has not been sent 30 minutes after the order was placed.
-- Check this daily in phpMyAdmin until there is an admin page. The order itself is always safe in `orders`.
CREATE VIEW orders_needing_attention AS
  SELECT o.id, o.reference, o.is_test, o.created_at, e.kind, e.status AS email_status, e.attempts, e.last_error, e.outcome_unknown
  FROM orders o
  JOIN email_outbox e ON e.order_id = o.id
  WHERE e.status <> 'sent' AND o.created_at < UTC_TIMESTAMP() - INTERVAL 30 MINUTE;

INSERT INTO schema_migrations (version, applied_at) VALUES (1, UTC_TIMESTAMP());
