-- Supplier ordering details (all optional): days and cut-off time for ordering, delivery lead time, minimum order value, order channel.
-- Contact name, address, registration number, payment terms and notes already exist in the baseline table.
ALTER TABLE `suppliers`
  ADD COLUMN `order_days` varchar(20) NULL,
  ADD COLUMN `order_cutoff` time NULL,
  ADD COLUMN `lead_days_min` tinyint(3) UNSIGNED NULL,
  ADD COLUMN `lead_days_max` tinyint(3) UNSIGNED NULL,
  ADD COLUMN `min_order_value` decimal(12,2) NULL,
  ADD COLUMN `order_channel` varchar(20) NULL;
