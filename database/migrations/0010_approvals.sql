-- R-09 approvals and R-10 resale confirmation: per-product attributes (kept out of `products`) and the approval rule.
CREATE TABLE `product_attributes` (
  `organization_id` char(36) NOT NULL,
  `product_id` char(36) NOT NULL,
  `indicative_price` decimal(12,2) DEFAULT NULL,
  `for_resale` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by_membership_id` char(36) DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`organization_id`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `approval_rules` (
  `organization_id` char(36) NOT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `threshold` decimal(12,2) DEFAULT NULL,
  `approver_type` varchar(10) NOT NULL,
  `approver_id` char(36) NOT NULL,
  `updated_by_membership_id` char(36) DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
