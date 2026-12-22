-- Shelf life ("rok trajanja"): per-product flag with warning days, batches created at receiving, an append-only trail of events.
-- Additive: nothing existing is changed. Records are never deleted (HACCP): a batch is closed, not removed.
ALTER TABLE `product_attributes` ADD COLUMN `has_expiry` tinyint(1) NOT NULL DEFAULT 0, ADD COLUMN `expiry_warn_days` smallint(5) UNSIGNED NULL;
CREATE TABLE `stock_batches` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `product_id` char(36) NOT NULL,
  `location_id` char(36) NOT NULL,
  `delivery_item_id` char(36) DEFAULT NULL,
  `unit_id` char(36) NOT NULL,
  `quantity` decimal(12,4) NOT NULL,
  `expires_on` date DEFAULT NULL,
  `received_at` datetime NOT NULL,
  `received_by_membership_id` char(36) DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_batches_open` (`organization_id`,`closed_at`,`location_id`,`expires_on`),
  KEY `ix_batches_product` (`organization_id`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `stock_batch_events` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `batch_id` char(36) NOT NULL,
  `kind` varchar(20) NOT NULL,
  `quantity` decimal(12,4) DEFAULT NULL,
  `date_before` date DEFAULT NULL,
  `date_after` date DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `actor_membership_id` char(36) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_batch_events_batch` (`batch_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
