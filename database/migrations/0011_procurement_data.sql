-- Procurement data per product (price with history, minimum stock, standard quantity), price-age settings, stock level on a need.
-- Additive: no existing row is changed except the new columns being filled from what is already known.
ALTER TABLE `product_attributes` ADD COLUMN `minimum_stock` decimal(12,2) NULL, ADD COLUMN `standard_quantity` decimal(12,2) NULL, ADD COLUMN `price_entered_at` datetime NULL;
UPDATE `product_attributes` SET `price_entered_at` = `updated_at` WHERE `indicative_price` IS NOT NULL;
CREATE TABLE `product_price_history` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `product_id` char(36) NOT NULL,
  `price` decimal(12,2) NOT NULL,
  `entered_by_membership_id` char(36) DEFAULT NULL,
  `entered_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_price_history_product` (`organization_id`, `product_id`, `entered_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `product_price_history` (`id`, `organization_id`, `product_id`, `price`, `entered_by_membership_id`, `entered_at`)
  SELECT UUID(), `organization_id`, `product_id`, `indicative_price`, `updated_by_membership_id`, `price_entered_at` FROM `product_attributes` WHERE `indicative_price` IS NOT NULL;
CREATE TABLE `price_age_settings` (
  `organization_id` char(36) NOT NULL,
  `warn_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `warn_value` smallint(5) UNSIGNED NOT NULL DEFAULT 2,
  `warn_unit` varchar(10) NOT NULL DEFAULT 'months',
  `alert_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `alert_value` smallint(5) UNSIGNED NOT NULL DEFAULT 3,
  `alert_unit` varchar(10) NOT NULL DEFAULT 'months',
  `updated_by_membership_id` char(36) DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- "Running out" (low) or "out" (out) on a need entered without a quantity.
ALTER TABLE `requisition_items` ADD COLUMN `stock_level` varchar(10) NULL;
-- New permission for prices, minimum stock and standard quantity; given to every role that already manages orders or the organisation.
INSERT INTO `permissions` (`id`, `code`, `description`) SELECT UUID(), 'pricing.manage', 'Prices, minimum stock and standard quantity of products' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `code` = 'pricing.manage');
INSERT INTO `role_permissions` (`organization_id`, `role_id`, `permission_id`)
  SELECT DISTINCT rp.`organization_id`, rp.`role_id`, np.`id` FROM `role_permissions` rp JOIN `permissions` p ON p.`id` = rp.`permission_id` JOIN `permissions` np ON np.`code` = 'pricing.manage'
   WHERE p.`code` IN ('purchase_order.manage', 'organization.manage')
     AND NOT EXISTS (SELECT 1 FROM `role_permissions` x WHERE x.`role_id` = rp.`role_id` AND x.`organization_id` = rp.`organization_id` AND x.`permission_id` = np.`id`);
