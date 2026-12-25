# ORBA data model

[Srpski](../sr/DATA-MODEL.md) · Status: **implemented** (migrations 0001–0011 in the repository; 0001–0007 are applied in the owner's production database, later ones are applied by him with each update)

## Baseline schema (migration 0001, `0001_baseline_procura.sql` — historical file name)
34 tables (+ `schema_migrations`, owned by the Migrator), CHAR(36) UUID keys, multi-tenant (`organization_id`). Groups:
- Access: `users`, `organizations`, `memberships`, `roles`, `permissions`, `role_permissions`, `membership_roles`, `membership_permissions`, `membership_location_access`, `locations`, `login_attempts`, `organization_password_policies`.
- Catalog: `products`, `product_categories`, `product_search_aliases`, `units_of_measure`, `catalog_import_batches`, `catalog_import_rows`.
- Suppliers: `suppliers`, `product_suppliers`, `supplier_import_batches`, `supplier_import_rows`.
- Demand: `requisitions` (header: location, requester), `requisition_items` (lines, own status), `requisition_status_history`, `requisition_quantity_adjustments`, `requisition_demand_locks`.
- Ordering and receiving: `purchase_orders`, `purchase_order_items`, `purchase_order_allocations`, `deliveries`, `delivery_items`, `delivery_allocations`.
- System: `audit_logs`, `schema_migrations`.

## Additions (first ORBA migrations, all additive)
ORBA numbering starts at 0001 (baseline). `schema_migrations` is owned by the Migrator, so no repair migration is needed; the rows of the former system are not part of it.

| Migration | Change |
|---|---|
| 0002 | `users.phone`, `users.must_change_password` — **implemented**
| 0003 | `notification_prefs`, `user_channels`, `mail_queue` — **implemented**
| 0004 | `translations` (translated names of products, categories, units; docs/en/I18N.md) — **implemented**
| 0005 | Starter roles `waiter`, `desk`, `hygienist` per organisation, with the permissions of `employee`; assigned to nobody — **implemented**
| 0006 | Needs core: `requisition_items.requested_quantity` becomes nullable (simple entry); `suppliers.fulfilment_mode` (`delivery` default / `pickup`); table `requisition_modes` (entry mode per organisation / location / role); index on `requisition_items (organization_id, status)` — **implemented, tested on a scratch database, not applied in production**
| 0007 | `supplier_merges` (merged name, kept id, what was moved, who, when) — **implemented, tested on a scratch database, not applied in production**. Unique PIB per organisation is enforced in the application (no index: existing data was not checked for it in production).
| 0008 | `roles.restricts_catalog` (0/1, default 0) and table `product_roles` (role–product) for the role-based catalogue (R-05) — **implemented, tested on a scratch database, not applied in production**. Existing roles stay unrestricted.
| 0009 | `delivery_photos` (delivery-note photos) and `receiving_settings` (photo policy per organisation/location) — **implemented, tested on a scratch database, not applied in production**. Files are in `storage/delivery-photos/`, not in the database.
| 0010 | `product_attributes` (indicative price, "for resale" mark per product; `products` stays untouched) and `approval_rules` (one rule per organisation: switch, optional threshold, approver person or role) — **implemented, tested on a scratch database, not applied in production**.
| 0011 | `product_attributes` gets `minimum_stock`, `standard_quantity`, `price_entered_at`; new `product_price_history` (append-only), `price_age_settings`; `requisition_items.stock_level` (`low` / `out`); permission `pricing.manage` granted to roles that already manage orders or the organisation. |
| 0012 | `suppliers` gets optional ordering fields: `order_days` (ISO days 1–7), `order_cutoff` (latest time), `lead_days_min` / `lead_days_max`, `min_order_value`, `order_channel`; columns only added — **implemented, tested on a scratch database, not applied in production**
| 0013 | `product_attributes` gets `has_expiry` and `expiry_warn_days`; new tables `stock_batches` (batches per product and location, with the expiry date) and `stock_batch_events` (append-only trail); additive — **implemented, tested on a scratch database, not applied in production** |
| 0014 | new table `requisition_item_notes` (procurement notes on requisition items, append-only); additive — **implemented, tested on a scratch database, not applied in production** |
| 0015 | `purchase_orders` gets `location_id`, `delivery_location_id`, `channel`, `emailed_at`, `emailed_to` and an index; old orders keep NULL; additive columns only — **implemented, tested on a scratch database, not applied in production** |

No existing column is dropped or renamed. A merge never deletes the old supplier row: it is deactivated and re-pointed with history.

## Known data issues carried from production (counts, not content)
- 20 suppliers without PIB; 26 of 265 products linked to a supplier; 150 products without category; 9 users never signed in; 0 verified e-mails; 13 employees with all-location scope.
- These are **fixed through the UI by the owner/procurement with a report**, not by silent scripts.
