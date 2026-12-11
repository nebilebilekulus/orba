-- Delivery-note photos (R-10) and the photo policy per organisation / location (off, recommended, required).
CREATE TABLE `delivery_photos` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `delivery_id` char(36) NOT NULL,
  `file_name` varchar(80) NOT NULL,
  `bytes` int(10) unsigned NOT NULL,
  `width` smallint(5) unsigned NOT NULL,
  `height` smallint(5) unsigned NOT NULL,
  `uploaded_by_membership_id` char(36) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_delivery_photos_delivery` (`organization_id`,`delivery_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `receiving_settings` (
  `organization_id` char(36) NOT NULL,
  `scope_type` varchar(10) NOT NULL,
  `scope_id` char(36) NOT NULL DEFAULT '',
  `photo_policy` varchar(12) NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`organization_id`,`scope_type`,`scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
