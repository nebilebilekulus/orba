# Requisitions: from need to receipt

[Srpski](../sr/REQUISITIONS.md) · Status: **PROPOSED (specification). Only R-04 (search and thumbnails, without the R-05 filter) is implemented and tested (scratch database + HTTP); everything else is only a proposal. Nothing is verified in production.** Neba's decisions of 11 Dec 2026 are built in; points marked "open" wait for his answer.

Goal: the shortest path from "running out" to "arrived", without losing traceability. The flow and screens are simplified, not the base schema: the PROCURA tables stay and live data remains valid unchanged.

## Starting point (facts)
- `requisition_items` carries the status; current values in live data: `requested`, `ordered_pending_delivery`, `delivered`.
- The three quantities already have separate homes: requested (`requisition_items.requested_quantity`), ordered (`purchase_order_allocations.allocated_quantity`), received (`delivery_allocations.allocated_received_quantity`).
- `product_suppliers.is_preferred` already exists (primary supplier); one product may have several active suppliers.
- Receiving is tied to the order (`deliveries.purchase_order_id`) and has `delivery_number` (delivery note number).
- `requested_quantity` is `NOT NULL`, which rules out a "just running out" mode; that needs a migration.
- Opinion (not measured in the PROCURA screens): demand locks, quantity adjustments, allocations and delegated receipts make the flow more complex than the work requires.

## Four states
| Visible state | Item status | Who changes it |
|---|---|---|
| Needed | `requested` | worker (one tap) |
| Awaiting approval | `awaiting_approval` (new) | only if rule R-09 applies |
| Ordered | `ordered_pending_delivery` | procurement ("Order") |
| Received | `delivered` (or `partially_delivered`, new) | receiver |
| Closed / cancelled | `delivered` or `cancelled` (new) | automatic / with a reason |

"On hold" is not a status but a flag (`hold_reason_code`) on an item in `requested` or `ordered_pending_delivery`, as in PROCURA. Existing status values do not change.

## Rules
| ID | Rule |
|---|---|
| R-01 | The unit of work is a need for a **product at a location**. At most one open need per (location, product); `requisition_demand_locks` keeps that. A new request for an already open product **does not block**: it shows who asked, when and in which status, and offers "add quantity" or "cancel". |
| R-02 | Two entry modes: **simple** (just "running out", quantity empty) and **with quantity**. The default is an organisation setting, overridable per location. Open: whether per role too. |
| R-03 | Quantity for simple mode: procurement enters a **standard quantity** per (product, location, unit). Once a pair has at least 3 deliveries, the suggestion becomes the median of the last 5 received quantities, with the standard as fallback. A suggestion is always editable and **never applied silently**: procurement confirms it in the worklist. Until history exists, the suggestion is only as good as the manual entry. |
| R-04 | Quick entry: search from **2 characters**, case- and diacritic-insensitive (č=c), by name prefix and the prefix of each word, by aliases (`product_search_aliases`) and by the translation in the user's language (`translations`). At most 8 results, each with a **small thumbnail**; a neutral icon when there is no image. One tap adds the item (simple mode) or opens the quantity field. Open: romanised Nepali typing. |
| R-05 | Visibility: `membership_product_groups` (new) restricts a membership to groups (categories, including subcategories). With no rows, the membership sees the whole catalogue. Uncategorised products are visible only to unrestricted users. Applies to search and to showing existing needs. |
| R-06 | Supplier: on ordering, the active `is_preferred` link is proposed; procurement may pick any active supplier of the product. A supplier without a link is allowed with a warning and an offer to create the link. The worker does not choose the supplier. |
| R-07 | Procurement worklist: items in `requested`, grouped by supplier then product, quantities summed across locations, with the oldest need and the number of locations. Items without a supplier form the "No supplier" group. Channel is a supplier property (`suppliers.fulfilment_mode`: `delivery` or `pickup`, new): the list has an "Order" view and a "To collect" view. |
| R-08 | "Order" is one action per supplier group: in one transaction it creates `purchase_orders`, `purchase_order_items` and `purchase_order_allocations`, sets the items to `ordered_pending_delivery` and writes history. Repeating the same request does not create a duplicate (idempotency key). An item without a confirmed quantity cannot be ordered. |
| R-09 | Approval (`approval_rules`, new; optional, per organisation): **by category** is checked at request time and the item goes to `awaiting_approval`; **by amount** is checked at "Order", because the amount is unknown at request time. The price is the latest `unit_price` of that link from earlier orders; if none exists the rule does not fire and the item is marked "no price". Approver holds `requisitions.approve`. Open: price source. |
| R-10 | Receiving: one delivery per order, with the delivery note number. The default action is "Arrived as written" (received = ordered). Only deviations are entered per item: short, over, damaged, substituted, with a mandatory note. A partial receipt leaves the remainder open or cancels it with a reason. A delivery-note photo is optional or required by setting. Whoever holds `deliveries.receive` at that location receives. Open: which goods need an extra confirmation (shelf life, larger value). |
| R-11 | The three quantities are never overwritten by each other. Changing the requested quantity goes through `requisition_quantity_adjustments` (with a reason). |
| R-12 | Every transition writes a `requisition_status_history` row (who, when, from, to, reason). Application code does no UPDATE or DELETE on those rows. |
| R-13 | An item closes automatically when received is at least ordered, or when cancelled with a reason. |
| R-14 | Cancelling: the requester their own need while `requested`; after ordering only procurement, with a reason. |
| R-15 | Notifications go to the requester **in their language**, through the existing queue: ordered, received (with the deviation if any), on hold, cancelled. Procurement gets a digest rather than a message per need; the approver is notified immediately. |
| R-16 | Lead times come from history: need to order, order to receipt; late means `expected_delivery_at` has passed without receipt. |
| R-17 | Hold reasons (proposal; none exist in live data): `no_supplier`, `price_check`, `supplier_out_of_stock`, `awaiting_info`, `other`. |
| R-18 | This module **only reads the catalogue**. No requisition action changes `products` or supplier links, except the explicit "create link" from R-06. |

## Proposed schema changes (one or more additive migrations; numbers assigned at implementation)
- `requisition_items.requested_quantity` becomes nullable (simple mode).
- New: `product_location_defaults` (standard quantity), `membership_product_groups`, `approval_rules`, attachments for delivery-note photos (outside the public directory).
- New columns: `suppliers.fulfilment_mode`; mode settings per organisation and location.
- New status values: `awaiting_approval`, `partially_delivered`, `cancelled`.
- No existing row is changed. The 13 live items stay valid.

## Out of scope for this specification
Transfers between locations; matching order, delivery note and invoice (SEF or OCR); Octopus preparation. The schema stays open for them.

## Open (waiting for Neba)
1. Entry mode: per location only, or per role too?
2. Price source for approval by amount.
3. Delivery-note photo: mandatory or optional?
4. Which goods need an extra confirmation at receipt?
5. Who may receive goods (assumption: location manager and whoever is assigned)?
6. Procedure for "to collect": just a "bought" mark, or the receipt too?
