# Product administration

[Srpski](../sr/PRODUCTS.md) · Status: **implemented and tested (service tests, HTTP smoke on a scratch database); not yet verified in production.** No migration: the baseline tables `products`, `product_categories`, `product_search_aliases`, `product_suppliers` are used as they are.

Menu *Products* (permission `catalog.manage`). Pages: `/products` (list), `/products/new`, `/products/{id}` (edit), `/categories` (product groups).

## Rules
| ID | Rule |
|---|---|
| PR-01 | Nothing is deleted. A product, a group and a supplier link are **deactivated** (untick *Active*); history, needs and orders keep pointing at them. An inactive product disappears from quick search and from new needs. |
| PR-02 | List with a small picture per product (48 px, from the same thumbnails as quick search): search by name, code, barcode or alias (accent-insensitive), filter by group (also "no group") and status (active by default), 50 per page. Shows the group, unit and the primary supplier (+ number of others). |
| PR-03 | Product: name (required, at most 190, unique in the organisation, case-insensitive), group (optional), base unit (required), code, barcode, link, description, active. Saving without a change writes nothing. |
| PR-04 | Aliases: up to 20 per product, one per line, duplicates collapsed after normalising; quick search (R-04) finds the product by them. |
| PR-05 | Supplier links: supplier, order unit, number of base units per order unit (> 0), supplier code. **One primary supplier per product** (the one suggested when ordering); choosing another clears the old mark; an inactive link cannot be primary. Links are added or edited, never deleted; a supplier of another organisation is refused. |
| PR-06 | Picture: JPEG, PNG or WebP, re-encoded as JPEG (long side 800 px, EXIF orientation applied), stored in `storage/product-images/`. The previous file stays on disk (it may be the original). A photo larger than the hosting limit gives a clear message. |
| PR-07 | Groups: name (at most 120; unique among **active** groups, case-insensitive — an inactive group does not hold a name), optional parent (no cycles), active. Never deleted. The name is checked only on create, on rename and on switching a group back on; a row that was not changed is not checked, so an old duplicate cannot block saving the other rows. |
| PR-08 | Every change runs in one transaction with its `audit_logs` row (`product.create/update/aliases/links/image`, `category.create/update`; for an update only the changed fields, before and after). |
| PR-10 | **Connect suppliers** (`/products/link`, button on the list with the number of unlinked products): filter (search, group, "no supplier" or "linked to X"), tick products (select all), choose one supplier, save. A new link uses the product's base unit and 1 unit per order unit; an existing inactive link is switched back on; the supplier becomes primary only where the product has no active primary, unless *make primary* is ticked. Up to 500 at a time, one transaction, one audit row. Repeating is harmless. |
| PR-09 | Everything is scoped to the organisation: another organisation's product, group or supplier is "not found" / refused. |
| PR-11 | The indicative price (optional, positive, two decimals) and the "for resale" mark are kept in `product_attributes`, with an audit row only when a value changes. |
| PR-12 | Procurement data (permission `pricing.manage`, given by migration 0011 to every role that manages orders or the organisation; others neither see nor change it): **price** with the date of the last entry and a history that is only ever appended to (`product_price_history`; entering the same price again is a confirmation that renews the date); **minimum stock** and **standard order quantity** (both optional, a guide for procurement, not warehouse stock). The price has its own form, separate from the rest of the product. A user needs `catalog.manage` as well to reach the product page. |
| PR-13 | Price age: orange after 2 months, red after 3 (defaults), per organisation under *Settings → Price age*: each threshold can be switched off or set in days or months. Shown on the product and in the product list; products without a price show "no price". The age is judged by the database clock. |

## Not built yet
- Bulk import and merging duplicate products.
- Translated names are edited on the existing translations screen.
