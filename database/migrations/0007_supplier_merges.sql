-- Supplier merges: the merged supplier stays in the database (deactivated); this table records what was moved.
CREATE TABLE `supplier_merges` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `kept_supplier_id` char(36) NOT NULL,
  `merged_supplier_id` char(36) NOT NULL,
  `merged_name` varchar(190) NOT NULL,
  `moved` text DEFAULT NULL,
  `merged_by_membership_id` char(36) DEFAULT NULL,
  `merged_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_supplier_merges_merged` (`organization_id`,`merged_supplier_id`),
  KEY `ix_supplier_merges_kept` (`organization_id`,`kept_supplier_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
