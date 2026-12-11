-- R-05: catalogue visibility per role. A role marked restricted sees only the products linked to it.
ALTER TABLE `roles` ADD COLUMN `restricts_catalog` tinyint(1) NOT NULL DEFAULT 0;
CREATE TABLE `product_roles` (
  `organization_id` char(36) NOT NULL,
  `role_id` char(36) NOT NULL,
  `product_id` char(36) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`role_id`,`product_id`),
  KEY `ix_product_roles_product` (`organization_id`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
