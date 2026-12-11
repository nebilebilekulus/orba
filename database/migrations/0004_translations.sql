-- Translated names for catalog data (docs/en/I18N.md). The Serbian name stays in the source table (products.name, ...)
-- and is the fallback; this table only adds other languages. Additive: nothing existing is touched.
CREATE TABLE `translations` (
  `organization_id` char(36) NOT NULL,
  `entity_type` varchar(20) NOT NULL,
  `entity_id` char(36) NOT NULL,
  `locale` varchar(10) NOT NULL,
  `name` varchar(190) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'draft',
  `updated_by_membership_id` char(36) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`entity_type`,`entity_id`,`locale`),
  KEY `ix_translations_review` (`organization_id`,`locale`,`status`,`entity_type`),
  KEY `ix_translations_name` (`organization_id`,`locale`,`name`(100)),
  CONSTRAINT `fk_translations_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
