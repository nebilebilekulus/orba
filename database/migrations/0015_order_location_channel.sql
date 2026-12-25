-- One purchase order per supplier and location (v25). Older orders keep NULL in the new columns (they may mix locations).
-- location_id: the location the order is made for (own account / own delivery address).
-- delivery_location_id: only when the supplier delivers elsewhere (e.g. everything to one location); NULL = delivered to location_id.
-- channel: how the order was passed on (phone, email, in_person, ...). emailed_at / emailed_to: set when the order was queued for e-mail.
ALTER TABLE `purchase_orders`
  ADD COLUMN `location_id` char(36) NULL,
  ADD COLUMN `delivery_location_id` char(36) NULL,
  ADD COLUMN `channel` varchar(20) NULL,
  ADD COLUMN `emailed_at` datetime NULL,
  ADD COLUMN `emailed_to` varchar(190) NULL,
  ADD KEY `ix_po_location` (`organization_id`, `location_id`);
