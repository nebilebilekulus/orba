-- Needs, ordering and receiving (docs/en/REQUISITIONS.md). Additive; no existing row is changed.
-- 1. A need may have no quantity ("running out" mode, R-02): requested_quantity becomes nullable.
ALTER TABLE `requisition_items` MODIFY `requested_quantity` decimal(18,4) NULL;
-- 2. Channel is a supplier property (R-07): 'delivery' (they bring it) or 'pickup' (we go and buy it).
ALTER TABLE `suppliers` ADD COLUMN `fulfilment_mode` varchar(20) NOT NULL DEFAULT 'delivery';
-- 3. Entry mode settings (R-02): the default per organisation, overridable per location and per role.
CREATE TABLE `requisition_modes` (
  `organization_id` char(36) NOT NULL,
  `scope_type` varchar(10) NOT NULL,
  `scope_id` char(36) NOT NULL DEFAULT '',
  `mode` varchar(20) NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`organization_id`, `scope_type`, `scope_id`),
  CONSTRAINT `fk_requisition_modes_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- 4. Worklist and "my needs" lookups.
ALTER TABLE `requisition_items` ADD KEY `ix_requisition_items_org_status` (`organization_id`, `status`);
