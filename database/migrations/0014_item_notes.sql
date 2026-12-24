-- Notes on requisition items, written by procurement staff (permission purchase_order.manage) and never shown to the requesting employee.
-- Additive: nothing existing is changed. Notes are never edited or deleted; "for discussion" notes are resolved, not removed.
CREATE TABLE `requisition_item_notes` (
  `id` char(36) NOT NULL,
  `organization_id` char(36) NOT NULL,
  `requisition_item_id` char(36) NOT NULL,
  `author_membership_id` char(36) NOT NULL,
  `kind` varchar(12) NOT NULL DEFAULT 'note',
  `body` varchar(500) NOT NULL,
  `for_discussion` tinyint(1) NOT NULL DEFAULT 0,
  `resolved_at` datetime DEFAULT NULL,
  `resolved_by_membership_id` char(36) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_rin_item` (`organization_id`,`requisition_item_id`,`created_at`),
  KEY `ix_rin_open` (`organization_id`,`for_discussion`,`resolved_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
