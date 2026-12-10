-- ORBA baseline: PROCURA schema (migrations 0001-0019 as of 2026-12-10), structure only, no data. schema_migrations is owned by the Migrator and not part of the baseline.
-- Generated from a production dump; contains no rows. See docs/en/adr/0002-schema-baseline.md
SET FOREIGN_KEY_CHECKS=0;
CREATE TABLE `audit_logs` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `actor_membership_id` char(36) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(100) NOT NULL,
  `entity_id` char(36) DEFAULT NULL,
  `before_data` longtext DEFAULT NULL,
  `after_data` longtext DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `catalog_import_batches` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `uploaded_by_membership_id` char(36) NOT NULL,
  `source_filename` varchar(255) NOT NULL,
  `source_sha256` char(64) NOT NULL,
  `source_sheet` varchar(120) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'staged',
  `version` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `total_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `valid_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `warning_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `blocked_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `validated_at` datetime DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `approved_by_membership_id` char(36) DEFAULT NULL,
  `approved_version` int(10) UNSIGNED DEFAULT NULL,
  `applied_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `catalog_import_rows` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `batch_id` char(36) NOT NULL,
  `source_sheet` varchar(120) NOT NULL,
  `source_row_number` int(10) UNSIGNED NOT NULL,
  `source_id` varchar(100) DEFAULT NULL,
  `original_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`original_data`)),
  `normalized_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`normalized_data`)),
  `mapped_category_id` char(36) DEFAULT NULL,
  `category_resolved` tinyint(1) NOT NULL DEFAULT 0,
  `mapped_unit_id` char(36) DEFAULT NULL,
  `mapped_supplier_id` char(36) DEFAULT NULL,
  `supplier_resolution` varchar(24) NOT NULL DEFAULT 'unresolved',
  `resolved_active` tinyint(1) DEFAULT NULL,
  `mapping_confirmed` tinyint(1) NOT NULL DEFAULT 0,
  `applied_product_id` char(36) DEFAULT NULL,
  `validation_messages` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`validation_messages`)),
  `status` varchar(20) NOT NULL DEFAULT 'blocked',
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `deliveries` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `purchase_order_id` char(36) NOT NULL,
  `delivery_number` varchar(100) DEFAULT NULL,
  `idempotency_key` char(64) DEFAULT NULL,
  `request_fingerprint` char(64) DEFAULT NULL,
  `received_at` datetime NOT NULL,
  `received_at_location_id` char(36) NOT NULL,
  `received_by_membership_id` char(36) NOT NULL,
  `note` text DEFAULT NULL,
  `communication_notified` tinyint(1) NOT NULL DEFAULT 0,
  `stock_entry_status` enum('entered','delegated') DEFAULT NULL,
  `stock_entered_at` datetime DEFAULT NULL,
  `stock_entered_by_membership_id` char(36) DEFAULT NULL,
  `stock_entry_reference` varchar(120) DEFAULT NULL,
  `stock_delegated_to_membership_id` char(36) DEFAULT NULL,
  `confirmed_by_membership_id` char(36) DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `delivery_allocations` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `delivery_item_id` char(36) NOT NULL,
  `requisition_item_id` char(36) NOT NULL,
  `allocated_received_quantity` decimal(18,4) NOT NULL,
  `destination_location_id` char(36) NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `delivery_items` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `delivery_id` char(36) NOT NULL,
  `purchase_order_item_id` char(36) NOT NULL,
  `received_quantity` decimal(18,4) NOT NULL,
  `unit_id` char(36) NOT NULL,
  `discrepancy_note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `locations` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `code` varchar(50) NOT NULL,
  `name` varchar(190) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `login_attempts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `email_fingerprint` char(64) NOT NULL,
  `ip_fingerprint` char(64) NOT NULL,
  `attempted_at` datetime NOT NULL,
  `was_successful` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `memberships` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `user_id` char(36) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `location_access_scope` varchar(20) NOT NULL DEFAULT 'assigned',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `membership_location_access` (
  `organization_id` char(36) NOT NULL,
  `membership_id` char(36) NOT NULL,
  `location_id` char(36) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `membership_permissions` (
  `organization_id` char(36) NOT NULL,
  `membership_id` char(36) NOT NULL,
  `permission_id` char(36) NOT NULL,
  `granted_by_membership_id` char(36) NOT NULL,
  `granted_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `membership_roles` (
  `organization_id` char(36) NOT NULL,
  `membership_id` char(36) NOT NULL,
  `role_id` char(36) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `organizations` (
  `id` char(36) NOT NULL,
  `name` varchar(190) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `timezone` varchar(64) NOT NULL DEFAULT 'Europe/Belgrade',
  `default_language` varchar(10) DEFAULT NULL,
  `delivery_communication_channel` varchar(80) NOT NULL DEFAULT 'Slack',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `organization_password_policies` (
  `organization_id` char(36) NOT NULL,
  `minimum_length` tinyint(3) UNSIGNED NOT NULL DEFAULT 4,
  `require_uppercase` tinyint(1) NOT NULL DEFAULT 0,
  `require_lowercase` tinyint(1) NOT NULL DEFAULT 0,
  `require_number` tinyint(1) NOT NULL DEFAULT 0,
  `require_symbol` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by_membership_id` char(36) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `permissions` (
  `id` char(36) NOT NULL,
  `code` varchar(100) NOT NULL,
  `description` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `products` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `category_id` char(36) DEFAULT NULL,
  `base_unit_id` char(36) NOT NULL,
  `sku` varchar(80) DEFAULT NULL,
  `name` varchar(190) NOT NULL,
  `description` text DEFAULT NULL,
  `barcode` varchar(80) DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `external_url` varchar(2048) DEFAULT NULL,
  `replaced_by_product_id` char(36) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `product_categories` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `name` varchar(120) NOT NULL,
  `parent_id` char(36) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `product_search_aliases` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `product_id` char(36) NOT NULL,
  `alias` varchar(190) NOT NULL,
  `normalized_alias` varchar(190) NOT NULL,
  `created_by_membership_id` char(36) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `product_suppliers` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `product_id` char(36) NOT NULL,
  `supplier_id` char(36) NOT NULL,
  `supplier_sku` varchar(100) DEFAULT NULL,
  `order_unit_id` char(36) NOT NULL,
  `units_per_order_unit` decimal(18,6) NOT NULL DEFAULT 1.000000,
  `supplier_product_name` varchar(190) DEFAULT NULL,
  `is_preferred` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `purchase_orders` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `supplier_id` char(36) NOT NULL,
  `order_number` varchar(50) NOT NULL,
  `supplier_order_number` varchar(100) DEFAULT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'draft',
  `created_by_membership_id` char(36) NOT NULL,
  `ordered_at` datetime DEFAULT NULL,
  `expected_delivery_at` datetime DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'RSD',
  `note` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `purchase_order_allocations` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `purchase_order_item_id` char(36) NOT NULL,
  `requisition_item_id` char(36) NOT NULL,
  `allocated_quantity` decimal(18,4) NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `purchase_order_items` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `purchase_order_id` char(36) NOT NULL,
  `product_id` char(36) NOT NULL,
  `product_supplier_id` char(36) DEFAULT NULL,
  `quantity` decimal(18,4) NOT NULL,
  `unit_id` char(36) NOT NULL,
  `unit_price` decimal(18,4) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `requisitions` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `location_id` char(36) NOT NULL,
  `requested_by_membership_id` char(36) NOT NULL,
  `request_number` varchar(50) NOT NULL,
  `requested_at` datetime NOT NULL,
  `note` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `requisition_demand_locks` (
  `organization_id` char(36) NOT NULL,
  `location_id` char(36) NOT NULL,
  `product_id` char(36) NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `requisition_items` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `requisition_id` char(36) NOT NULL,
  `product_id` char(36) NOT NULL,
  `requested_quantity` decimal(18,4) NOT NULL,
  `unit_id` char(36) NOT NULL,
  `selected_supplier_id` char(36) DEFAULT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'requested',
  `hold_reason_code` varchar(60) DEFAULT NULL,
  `hold_note` varchar(500) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `requisition_quantity_adjustments` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `requisition_item_id` char(36) NOT NULL,
  `requested_by_membership_id` char(36) NOT NULL,
  `approved_by_membership_id` char(36) DEFAULT NULL,
  `previous_quantity` decimal(18,4) NOT NULL,
  `increment_quantity` decimal(18,4) NOT NULL,
  `resulting_quantity` decimal(18,4) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `reason` varchar(500) NOT NULL,
  `created_at` datetime NOT NULL,
  `approved_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `requisition_status_history` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `requisition_item_id` char(36) NOT NULL,
  `from_status` varchar(40) DEFAULT NULL,
  `to_status` varchar(40) NOT NULL,
  `reason_code` varchar(60) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `changed_by_membership_id` char(36) NOT NULL,
  `changed_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `roles` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `code` varchar(60) NOT NULL,
  `name` varchar(100) NOT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `role_permissions` (
  `organization_id` char(36) NOT NULL,
  `role_id` char(36) NOT NULL,
  `permission_id` char(36) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `suppliers` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `code` varchar(60) DEFAULT NULL,
  `pib` varchar(9) DEFAULT NULL,
  `registration_number` varchar(8) DEFAULT NULL,
  `jbkjs` varchar(20) DEFAULT NULL,
  `vat_registered` tinyint(1) DEFAULT NULL,
  `is_customer` tinyint(1) NOT NULL DEFAULT 0,
  `is_supplier` tinyint(1) NOT NULL DEFAULT 1,
  `name` varchar(190) NOT NULL,
  `contact_name` varchar(190) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(80) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `payment_terms` varchar(255) DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'RSD',
  `notes` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `supplier_import_batches` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `uploaded_by_membership_id` char(36) NOT NULL,
  `source_filename` varchar(255) NOT NULL,
  `source_sha256` char(64) NOT NULL,
  `source_sheet` varchar(120) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'validated',
  `version` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `total_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `matched_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `new_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `manual_review_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `excluded_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `approved_version` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `approved_at` datetime DEFAULT NULL,
  `applied_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `supplier_import_rows` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `batch_id` char(36) NOT NULL,
  `source_sheet` varchar(120) NOT NULL,
  `source_row_number` int(10) UNSIGNED NOT NULL,
  `original_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`original_data`)),
  `normalized_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`normalized_data`)),
  `match_status` varchar(30) NOT NULL,
  `match_method` varchar(40) DEFAULT NULL,
  `match_reason` text DEFAULT NULL,
  `matched_supplier_id` char(36) DEFAULT NULL,
  `resolution` varchar(30) NOT NULL DEFAULT 'pending',
  `applied_supplier_id` char(36) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `units_of_measure` (
  `id` char(36) NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(80) NOT NULL,
  `symbol` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `users` (
  `id` char(36) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(190) NOT NULL,
  `language_preference` varchar(10) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `email_verified_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- keys and auto-increment
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ix_audit_org_date` (`organization_id`,`created_at`),
  ADD KEY `ix_audit_entity` (`organization_id`,`entity_type`,`entity_id`),
  ADD KEY `fk_audit_actor` (`actor_membership_id`,`organization_id`);
ALTER TABLE `catalog_import_batches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_catalog_import_batch_org` (`id`,`organization_id`),
  ADD KEY `ix_catalog_import_batches_org_date` (`organization_id`,`created_at`),
  ADD KEY `fk_cib_member` (`uploaded_by_membership_id`,`organization_id`),
  ADD KEY `fk_cib_approved_member` (`approved_by_membership_id`,`organization_id`);
ALTER TABLE `catalog_import_rows`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_catalog_import_row_source` (`batch_id`,`source_sheet`,`source_row_number`),
  ADD KEY `ix_catalog_import_rows_batch_status` (`batch_id`,`status`),
  ADD KEY `fk_cir_batch` (`batch_id`,`organization_id`),
  ADD KEY `fk_cir_mapped_category` (`mapped_category_id`,`organization_id`),
  ADD KEY `fk_cir_mapped_unit` (`mapped_unit_id`),
  ADD KEY `fk_cir_mapped_supplier` (`mapped_supplier_id`,`organization_id`),
  ADD KEY `fk_cir_applied_product` (`applied_product_id`,`organization_id`),
  ADD KEY `ix_cir_applied_product` (`applied_product_id`);
ALTER TABLE `deliveries`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_deliveries_id_org` (`id`,`organization_id`),
  ADD UNIQUE KEY `uq_deliveries_idempotency` (`organization_id`,`purchase_order_id`,`received_by_membership_id`,`idempotency_key`),
  ADD KEY `fk_deliveries_po` (`purchase_order_id`,`organization_id`),
  ADD KEY `fk_deliveries_location` (`received_at_location_id`,`organization_id`),
  ADD KEY `fk_deliveries_member` (`received_by_membership_id`,`organization_id`),
  ADD KEY `ix_deliveries_confirmation` (`organization_id`,`confirmed_at`),
  ADD KEY `fk_deliveries_confirmed_by` (`confirmed_by_membership_id`,`organization_id`),
  ADD KEY `fk_deliveries_stock_entered_by` (`stock_entered_by_membership_id`,`organization_id`),
  ADD KEY `fk_deliveries_stock_delegated_to` (`stock_delegated_to_membership_id`,`organization_id`);
ALTER TABLE `delivery_allocations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_da_delivery_item` (`delivery_item_id`,`organization_id`),
  ADD KEY `fk_da_requisition_item` (`requisition_item_id`,`organization_id`),
  ADD KEY `fk_da_location` (`destination_location_id`,`organization_id`);
ALTER TABLE `delivery_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_delivery_items_id_org` (`id`,`organization_id`),
  ADD KEY `fk_di_delivery` (`delivery_id`,`organization_id`),
  ADD KEY `fk_di_poi` (`purchase_order_item_id`,`organization_id`),
  ADD KEY `fk_di_unit` (`unit_id`);
ALTER TABLE `locations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_locations_org_code` (`organization_id`,`code`),
  ADD UNIQUE KEY `uq_locations_id_org` (`id`,`organization_id`);
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ix_login_attempts_email_time` (`email_fingerprint`,`attempted_at`),
  ADD KEY `ix_login_attempts_ip_time` (`ip_fingerprint`,`attempted_at`);
ALTER TABLE `memberships`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_memberships_org_user` (`organization_id`,`user_id`),
  ADD UNIQUE KEY `uq_memberships_id_org` (`id`,`organization_id`),
  ADD KEY `fk_memberships_user` (`user_id`);
ALTER TABLE `membership_location_access`
  ADD PRIMARY KEY (`membership_id`,`location_id`),
  ADD KEY `fk_mla_membership` (`membership_id`,`organization_id`),
  ADD KEY `fk_mla_location` (`location_id`,`organization_id`);
ALTER TABLE `membership_permissions`
  ADD PRIMARY KEY (`organization_id`,`membership_id`,`permission_id`),
  ADD KEY `idx_membership_permissions_permission` (`permission_id`),
  ADD KEY `fk_membership_permissions_membership` (`membership_id`,`organization_id`),
  ADD KEY `fk_membership_permissions_granted_by` (`granted_by_membership_id`,`organization_id`);
ALTER TABLE `membership_roles`
  ADD PRIMARY KEY (`membership_id`,`role_id`),
  ADD KEY `fk_membership_roles_membership` (`membership_id`,`organization_id`),
  ADD KEY `fk_membership_roles_role` (`role_id`,`organization_id`);
ALTER TABLE `organizations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_organizations_slug` (`slug`),
  ADD UNIQUE KEY `uq_organizations_id_scope` (`id`);
ALTER TABLE `organization_password_policies`
  ADD PRIMARY KEY (`organization_id`),
  ADD KEY `fk_password_policy_actor` (`updated_by_membership_id`,`organization_id`);
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_permissions_code` (`code`);
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_products_id_org` (`id`,`organization_id`),
  ADD UNIQUE KEY `uq_products_org_sku` (`organization_id`,`sku`),
  ADD KEY `ix_products_org_name` (`organization_id`,`name`),
  ADD KEY `fk_products_category` (`category_id`,`organization_id`),
  ADD KEY `fk_products_uom` (`base_unit_id`),
  ADD KEY `ix_products_replaced_by` (`replaced_by_product_id`,`organization_id`);
ALTER TABLE `product_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_categories_id_org` (`id`,`organization_id`),
  ADD KEY `ix_categories_org_name` (`organization_id`,`name`),
  ADD KEY `fk_categories_parent` (`parent_id`,`organization_id`);
ALTER TABLE `product_search_aliases`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_product_search_alias` (`organization_id`,`normalized_alias`,`product_id`),
  ADD KEY `ix_product_search_alias_lookup` (`organization_id`,`normalized_alias`),
  ADD KEY `fk_psa_product` (`product_id`,`organization_id`),
  ADD KEY `fk_psa_creator` (`created_by_membership_id`,`organization_id`);
ALTER TABLE `product_suppliers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_product_suppliers_id_org` (`id`,`organization_id`),
  ADD UNIQUE KEY `uq_product_supplier_pair` (`organization_id`,`product_id`,`supplier_id`),
  ADD KEY `fk_ps_product` (`product_id`,`organization_id`),
  ADD KEY `fk_ps_supplier` (`supplier_id`,`organization_id`),
  ADD KEY `fk_ps_uom` (`order_unit_id`);
ALTER TABLE `purchase_orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_po_id_org` (`id`,`organization_id`),
  ADD UNIQUE KEY `uq_po_org_number` (`organization_id`,`order_number`),
  ADD KEY `fk_po_supplier` (`supplier_id`,`organization_id`),
  ADD KEY `fk_po_member` (`created_by_membership_id`,`organization_id`);
ALTER TABLE `purchase_order_allocations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_poa_id_org` (`id`,`organization_id`),
  ADD KEY `ix_poa_requisition_item` (`requisition_item_id`),
  ADD KEY `fk_poa_poi` (`purchase_order_item_id`,`organization_id`),
  ADD KEY `fk_poa_ri` (`requisition_item_id`,`organization_id`);
ALTER TABLE `purchase_order_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_poi_id_org` (`id`,`organization_id`),
  ADD KEY `fk_poi_po` (`purchase_order_id`,`organization_id`),
  ADD KEY `fk_poi_product` (`product_id`,`organization_id`),
  ADD KEY `fk_poi_product_supplier` (`product_supplier_id`,`organization_id`),
  ADD KEY `fk_poi_unit` (`unit_id`);
ALTER TABLE `requisitions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_requisitions_id_org` (`id`,`organization_id`),
  ADD UNIQUE KEY `uq_requisitions_org_number` (`organization_id`,`request_number`),
  ADD KEY `fk_requisitions_location` (`location_id`,`organization_id`),
  ADD KEY `fk_requisitions_member` (`requested_by_membership_id`,`organization_id`);
ALTER TABLE `requisition_demand_locks`
  ADD PRIMARY KEY (`organization_id`,`location_id`,`product_id`),
  ADD KEY `fk_rdl_location` (`location_id`,`organization_id`),
  ADD KEY `fk_rdl_product` (`product_id`,`organization_id`);
ALTER TABLE `requisition_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_requisition_items_id_org` (`id`,`organization_id`),
  ADD KEY `ix_req_items_org_status` (`organization_id`,`status`),
  ADD KEY `ix_req_items_requisition` (`requisition_id`),
  ADD KEY `fk_ri_requisition` (`requisition_id`,`organization_id`),
  ADD KEY `fk_ri_product` (`product_id`,`organization_id`),
  ADD KEY `fk_ri_supplier` (`selected_supplier_id`,`organization_id`),
  ADD KEY `fk_ri_unit` (`unit_id`);
ALTER TABLE `requisition_quantity_adjustments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ix_rqa_item_date` (`requisition_item_id`,`created_at`),
  ADD KEY `fk_rqa_item` (`requisition_item_id`,`organization_id`),
  ADD KEY `fk_rqa_requester` (`requested_by_membership_id`,`organization_id`),
  ADD KEY `fk_rqa_approver` (`approved_by_membership_id`,`organization_id`),
  ADD KEY `ix_rqa_org_status` (`organization_id`,`status`);
ALTER TABLE `requisition_status_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ix_rsh_item_date` (`requisition_item_id`,`changed_at`),
  ADD KEY `fk_rsh_item` (`requisition_item_id`,`organization_id`),
  ADD KEY `fk_rsh_member` (`changed_by_membership_id`,`organization_id`);
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_roles_org_code` (`organization_id`,`code`),
  ADD UNIQUE KEY `uq_roles_id_org` (`id`,`organization_id`);
ALTER TABLE `role_permissions`
  ADD PRIMARY KEY (`role_id`,`permission_id`),
  ADD KEY `ix_role_permissions_org` (`organization_id`),
  ADD KEY `fk_role_permissions_role` (`role_id`,`organization_id`),
  ADD KEY `fk_role_permissions_permission` (`permission_id`);
ALTER TABLE `suppliers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_suppliers_id_org` (`id`,`organization_id`),
  ADD UNIQUE KEY `uq_suppliers_org_code` (`organization_id`,`code`),
  ADD KEY `ix_suppliers_org_name` (`organization_id`,`name`),
  ADD KEY `ix_suppliers_org_pib` (`organization_id`,`pib`),
  ADD KEY `ix_suppliers_org_registration` (`organization_id`,`registration_number`),
  ADD KEY `ix_suppliers_org_jbkjs` (`organization_id`,`jbkjs`);
ALTER TABLE `supplier_import_batches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_supplier_import_batch_org` (`id`,`organization_id`),
  ADD KEY `ix_supplier_import_batches_org_date` (`organization_id`,`created_at`),
  ADD KEY `fk_sib_member` (`uploaded_by_membership_id`,`organization_id`);
ALTER TABLE `supplier_import_rows`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_supplier_import_row_source` (`batch_id`,`source_sheet`,`source_row_number`),
  ADD KEY `ix_supplier_import_rows_batch_status` (`batch_id`,`match_status`,`resolution`),
  ADD KEY `fk_sir_batch` (`batch_id`,`organization_id`),
  ADD KEY `fk_sir_matched_supplier` (`matched_supplier_id`,`organization_id`),
  ADD KEY `fk_sir_applied_supplier` (`applied_supplier_id`,`organization_id`);
ALTER TABLE `units_of_measure`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_uom_code` (`code`);
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD UNIQUE KEY `uq_users_id` (`id`);
ALTER TABLE `login_attempts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

-- foreign keys
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_audit_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);
ALTER TABLE `catalog_import_batches`
  ADD CONSTRAINT `fk_cib_approved_member` FOREIGN KEY (`approved_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_cib_member` FOREIGN KEY (`uploaded_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_cib_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);
ALTER TABLE `catalog_import_rows`
  ADD CONSTRAINT `fk_cir_applied_product` FOREIGN KEY (`applied_product_id`,`organization_id`) REFERENCES `products` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_cir_batch` FOREIGN KEY (`batch_id`,`organization_id`) REFERENCES `catalog_import_batches` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_cir_mapped_category` FOREIGN KEY (`mapped_category_id`,`organization_id`) REFERENCES `product_categories` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_cir_mapped_supplier` FOREIGN KEY (`mapped_supplier_id`,`organization_id`) REFERENCES `suppliers` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_cir_mapped_unit` FOREIGN KEY (`mapped_unit_id`) REFERENCES `units_of_measure` (`id`);
ALTER TABLE `deliveries`
  ADD CONSTRAINT `fk_deliveries_confirmed_by` FOREIGN KEY (`confirmed_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_deliveries_location` FOREIGN KEY (`received_at_location_id`,`organization_id`) REFERENCES `locations` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_deliveries_member` FOREIGN KEY (`received_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_deliveries_po` FOREIGN KEY (`purchase_order_id`,`organization_id`) REFERENCES `purchase_orders` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_deliveries_stock_delegated_to` FOREIGN KEY (`stock_delegated_to_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_deliveries_stock_entered_by` FOREIGN KEY (`stock_entered_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`);
ALTER TABLE `delivery_allocations`
  ADD CONSTRAINT `fk_da_delivery_item` FOREIGN KEY (`delivery_item_id`,`organization_id`) REFERENCES `delivery_items` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_da_location` FOREIGN KEY (`destination_location_id`,`organization_id`) REFERENCES `locations` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_da_requisition_item` FOREIGN KEY (`requisition_item_id`,`organization_id`) REFERENCES `requisition_items` (`id`, `organization_id`);
ALTER TABLE `delivery_items`
  ADD CONSTRAINT `fk_di_delivery` FOREIGN KEY (`delivery_id`,`organization_id`) REFERENCES `deliveries` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_di_poi` FOREIGN KEY (`purchase_order_item_id`,`organization_id`) REFERENCES `purchase_order_items` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_di_unit` FOREIGN KEY (`unit_id`) REFERENCES `units_of_measure` (`id`);
ALTER TABLE `locations`
  ADD CONSTRAINT `fk_locations_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);
ALTER TABLE `memberships`
  ADD CONSTRAINT `fk_memberships_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  ADD CONSTRAINT `fk_memberships_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
ALTER TABLE `membership_location_access`
  ADD CONSTRAINT `fk_mla_location` FOREIGN KEY (`location_id`,`organization_id`) REFERENCES `locations` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_mla_membership` FOREIGN KEY (`membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`);
ALTER TABLE `membership_permissions`
  ADD CONSTRAINT `fk_membership_permissions_granted_by` FOREIGN KEY (`granted_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_membership_permissions_membership` FOREIGN KEY (`membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_membership_permissions_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`);
ALTER TABLE `membership_roles`
  ADD CONSTRAINT `fk_membership_roles_membership` FOREIGN KEY (`membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_membership_roles_role` FOREIGN KEY (`role_id`,`organization_id`) REFERENCES `roles` (`id`, `organization_id`);
ALTER TABLE `organization_password_policies`
  ADD CONSTRAINT `fk_password_policy_actor` FOREIGN KEY (`updated_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_password_policy_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);
ALTER TABLE `products`
  ADD CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`,`organization_id`) REFERENCES `product_categories` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_products_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  ADD CONSTRAINT `fk_products_replaced_by` FOREIGN KEY (`replaced_by_product_id`,`organization_id`) REFERENCES `products` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_products_uom` FOREIGN KEY (`base_unit_id`) REFERENCES `units_of_measure` (`id`);
ALTER TABLE `product_categories`
  ADD CONSTRAINT `fk_categories_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  ADD CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`,`organization_id`) REFERENCES `product_categories` (`id`, `organization_id`);
ALTER TABLE `product_search_aliases`
  ADD CONSTRAINT `fk_psa_creator` FOREIGN KEY (`created_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_psa_product` FOREIGN KEY (`product_id`,`organization_id`) REFERENCES `products` (`id`, `organization_id`);
ALTER TABLE `product_suppliers`
  ADD CONSTRAINT `fk_ps_product` FOREIGN KEY (`product_id`,`organization_id`) REFERENCES `products` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_ps_supplier` FOREIGN KEY (`supplier_id`,`organization_id`) REFERENCES `suppliers` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_ps_uom` FOREIGN KEY (`order_unit_id`) REFERENCES `units_of_measure` (`id`);
ALTER TABLE `purchase_orders`
  ADD CONSTRAINT `fk_po_member` FOREIGN KEY (`created_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_po_supplier` FOREIGN KEY (`supplier_id`,`organization_id`) REFERENCES `suppliers` (`id`, `organization_id`);
ALTER TABLE `purchase_order_allocations`
  ADD CONSTRAINT `fk_poa_poi` FOREIGN KEY (`purchase_order_item_id`,`organization_id`) REFERENCES `purchase_order_items` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_poa_ri` FOREIGN KEY (`requisition_item_id`,`organization_id`) REFERENCES `requisition_items` (`id`, `organization_id`);
ALTER TABLE `purchase_order_items`
  ADD CONSTRAINT `fk_poi_po` FOREIGN KEY (`purchase_order_id`,`organization_id`) REFERENCES `purchase_orders` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_poi_product` FOREIGN KEY (`product_id`,`organization_id`) REFERENCES `products` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_poi_product_supplier` FOREIGN KEY (`product_supplier_id`,`organization_id`) REFERENCES `product_suppliers` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_poi_unit` FOREIGN KEY (`unit_id`) REFERENCES `units_of_measure` (`id`);
ALTER TABLE `requisitions`
  ADD CONSTRAINT `fk_requisitions_location` FOREIGN KEY (`location_id`,`organization_id`) REFERENCES `locations` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_requisitions_member` FOREIGN KEY (`requested_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`);
ALTER TABLE `requisition_demand_locks`
  ADD CONSTRAINT `fk_rdl_location` FOREIGN KEY (`location_id`,`organization_id`) REFERENCES `locations` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_rdl_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  ADD CONSTRAINT `fk_rdl_product` FOREIGN KEY (`product_id`,`organization_id`) REFERENCES `products` (`id`, `organization_id`);
ALTER TABLE `requisition_items`
  ADD CONSTRAINT `fk_ri_product` FOREIGN KEY (`product_id`,`organization_id`) REFERENCES `products` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_ri_requisition` FOREIGN KEY (`requisition_id`,`organization_id`) REFERENCES `requisitions` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_ri_supplier` FOREIGN KEY (`selected_supplier_id`,`organization_id`) REFERENCES `suppliers` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_ri_unit` FOREIGN KEY (`unit_id`) REFERENCES `units_of_measure` (`id`);
ALTER TABLE `requisition_quantity_adjustments`
  ADD CONSTRAINT `fk_rqa_approver` FOREIGN KEY (`approved_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_rqa_item` FOREIGN KEY (`requisition_item_id`,`organization_id`) REFERENCES `requisition_items` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_rqa_requester` FOREIGN KEY (`requested_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`);
ALTER TABLE `requisition_status_history`
  ADD CONSTRAINT `fk_rsh_item` FOREIGN KEY (`requisition_item_id`,`organization_id`) REFERENCES `requisition_items` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_rsh_member` FOREIGN KEY (`changed_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`);
ALTER TABLE `roles`
  ADD CONSTRAINT `fk_roles_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);
ALTER TABLE `role_permissions`
  ADD CONSTRAINT `fk_role_permissions_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`),
  ADD CONSTRAINT `fk_role_permissions_role` FOREIGN KEY (`role_id`,`organization_id`) REFERENCES `roles` (`id`, `organization_id`);
ALTER TABLE `suppliers`
  ADD CONSTRAINT `fk_suppliers_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);
ALTER TABLE `supplier_import_batches`
  ADD CONSTRAINT `fk_sib_member` FOREIGN KEY (`uploaded_by_membership_id`,`organization_id`) REFERENCES `memberships` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_sib_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);
ALTER TABLE `supplier_import_rows`
  ADD CONSTRAINT `fk_sir_applied_supplier` FOREIGN KEY (`applied_supplier_id`,`organization_id`) REFERENCES `suppliers` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_sir_batch` FOREIGN KEY (`batch_id`,`organization_id`) REFERENCES `supplier_import_batches` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_sir_matched_supplier` FOREIGN KEY (`matched_supplier_id`,`organization_id`) REFERENCES `suppliers` (`id`, `organization_id`);

SET FOREIGN_KEY_CHECKS=1;
