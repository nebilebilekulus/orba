# Requisitions: from need to receipt

[Srpski](../sr/REQUISITIONS.md) · Status: **IMPLEMENTED and tested on a scratch database (service tests, HTTP smoke): R-01, R-02, R-04, R-10 delivery-note photo (up to 3 per receipt, policy off / recommended / required per organisation and location, tested), R-05 (role catalogue, tested: scope rule, search, send check, list), R-06, R-07, R-08, R-09 approval by indicative price (rule, threshold, approver person or role, *Approvals* screen, price and "for resale" mark per product; tested), R-10 resale confirmation at receipt (goods marked "for resale" need a ticked confirmation, audited; tested), R-15 first slice (e-mail to the approver when a basket waits and to the requester when it is decided, in the recipient's language, per-user switch in *My account*; tested), R-14 cancelling after ordering (procurement only, mandatory reason, only while nothing has been received; tested), R-16 lead times per supplier (*Lead times* screen: median need→order and order→receipt, open and late orders; tested), R-11, R-12, R-13, R-17, R-18, and the parts of R-10 (receiving, "arrived as written", deviation note, partial, close the rest) and R-14 (cancel while requested / awaiting approval, add quantity) that do not need photos. PROPOSED only (not built): R-03 standard quantities, the rest of R-15 (ordered / received / on hold / cancelled messages, procurement digest, in-app badge beyond Approvals), receipt amount and photo for pickup (R-19; only the supplier flag `fulfilment_mode` exists). Nothing is verified in production.** Neba's decisions of 11 Dec 2026 are built in; points marked "open" wait for his answer.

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
| R-02 | Two entry modes: **simple** (just "running out", quantity empty) and **with quantity**. The default is an organisation setting, overridable **per location and per role** (Neba's decision, 11 Dec). Proposed precedence when settings differ: role over location, location over organisation; a user with several roles gets the quantity mode if any role requires it. |
| R-03 | Quantity for simple mode: procurement enters a **standard quantity** per (product, location, unit). Once a pair has at least 3 deliveries, the suggestion becomes the median of the last 5 received quantities, with the standard as fallback. A suggestion is always editable and **never applied silently**: procurement confirms it in the worklist. Until history exists, the suggestion is only as good as the manual entry. |
| R-04 | Quick entry: search from **2 characters**, case- and diacritic-insensitive (č=c), by name prefix and the prefix of each word, by aliases (`product_search_aliases`) and by the translation in the user's language (`translations`). At most 8 results, each with a **small thumbnail**; a neutral icon when there is no image. One tap adds the item (simple mode) or opens the quantity field. Open: romanised Nepali typing. |
| R-05 | Visibility is **per role**, and one product may belong to **several roles** (Neba's decision, 11 Dec): `product_roles` (new, product–role link). A role marked restricted (`roles.restricts_catalog`, new) sees only the products linked to it; a role without the mark sees the whole catalogue. A user with several roles sees the union. A product with no link is visible only to unrestricted roles. Applies to search, to the check when a need is sent and to showing existing needs (*Needs*); not to *Ordering* and *Receiving*. **Implemented** (migration 0008, screen *Roles → Role catalogue*); products are picked per product with a "whole group" shortcut. This replaces the earlier `membership_product_groups` proposal. |
| R-06 | Supplier: on ordering, the active `is_preferred` link is proposed; procurement may pick any active supplier of the product. A supplier without a link is allowed with a warning and an offer to create the link. The worker does not choose the supplier. |
| R-07 | Procurement worklist: items in `requested`, grouped by supplier then product, quantities summed across locations, with the oldest need and the number of locations. Items without a supplier form the "No supplier" group. Channel is a supplier property (`suppliers.fulfilment_mode`: `delivery` or `pickup`, new): the list has an "Order" view and a "To collect" view. **User proposal (11 Dec, from Momčilo via Neba, written for PROCURA, carried into ORBA):** the "Ordering" menu item opens this list at once, already filled with **everything waiting to be ordered**, with no filtering; the menu item shows a count. Items on hold sit in a section below, and "No supplier" is always visible. |
| R-08 | "Order" is one action per supplier group: in one transaction it creates `purchase_orders`, `purchase_order_items` and `purchase_order_allocations`, sets the items to `ordered_pending_delivery` and writes history. Repeating the same request does not create a duplicate (idempotency key). An item without a confirmed quantity cannot be ordered. |
| R-09 | Approval (`approval_rules`, optional, one rule per organisation). The rule is switched on with an **optional threshold** and a **mandatory approver, a person or a role** chosen in the rule (Neba's decision, 11 Dec: for us a person; a rule without an approver cannot be switched on). The value is known at request time from the **indicative price** kept per product (`product_attributes`, optional, entered by an administrator; Neba's decision, 12 Dec). Value of a basket (one submission) = sum of quantity × indicative price; a missing quantity counts as 1; a product without a price counts as 0 (the price screen shows how many have none). Basket value ≥ threshold, or no threshold set, sends all its needs to `awaiting_approval` instead of `requested`. The approver sees them in *Approvals* and approves (→ `requested`) or rejects with a mandatory reason (→ `cancelled`, reason `rejected`). Only the designated approver (and Super Admin) decides; no separate permission. Every decision is in the status history. Needs awaiting approval are not in the Ordering worklist. Changing the rule does not touch needs already waiting. Implemented in migration 0010 (`product_attributes`, `approval_rules`); screens *Approvals* (`/approvals`, with a badge for the approver) and *Settings → Approving needs*; the indicative price and the "for resale" mark are on the product form. The earlier idea of checking the amount at "Order" is dropped. |
| R-10 | Receiving: one delivery per order, with the delivery note number. The default action is "Arrived as written" (received = ordered). Only deviations are entered per item: short, over, damaged, substituted, with a mandatory note. A partial receipt leaves the remainder open or cancels it with a reason. **The delivery-note photo (implemented, migration 0009): the policy is set per organisation and location in *Settings* (off / recommended / required); the default is "recommended" = optional with a warning** (Neba's decision; without it the receipt is saved and shows "no photo" in *Recent receipts*, where a photo can be added later). Up to 3 photos per receipt, re-encoded as JPEG (max 1600 px, EXIF orientation applied), stored outside the web root (`storage/delivery-photos/`), visible only to signed-in users with `delivery.receive` or `purchase_order.view`. Whoever holds `delivery.receive` at that location receives: **waiters, desk and management** (Neba's decision). **Goods for resale** (flag `products.is_resale`, new) need an extra confirmation at receipt: such items are confirmed one by one, not with the single shared button. |
| R-11 | The three quantities are never overwritten by each other. Changing the requested quantity goes through `requisition_quantity_adjustments` (with a reason). |
| R-12 | Every transition writes a `requisition_status_history` row (who, when, from, to, reason). Application code does no UPDATE or DELETE on those rows. |
| R-13 | An item closes automatically when received is at least ordered, or when cancelled with a reason. |
| R-14 | Cancelling: the requester their own need while `requested`; after ordering only procurement, with a reason. |
| R-15 | Notifications go to the requester **in their language**, through the existing queue: ordered, received (with the deviation if any), on hold, cancelled. Procurement gets a digest rather than a message per need; the approver is notified immediately. |
| R-16 | Lead times come from history: need to order, order to receipt; late means `expected_delivery_at` has passed without receipt. |
| R-20 | A need entered without a quantity carries a **level**: *running low* or *out* (required in simple entry). Procurement sees the level first in the worklist, *out* before *running low*. |
| R-21 | **Usual quantity** from the product's minimum stock and standard quantity: running low = standard; out = minimum + standard; no level = the larger of the two; with one rule only, that one; with none there is no rule. It fills the quantity field, and a quantity above it shows a text warning (nothing is blocked), both when entering a need and when ordering. The order form is prefilled with it when the need has no quantity. |
| R-22 | Procurement (and higher) see minimum and standard next to the product in the worklist; an approval basket with a price older than the red threshold is flagged as indicative. |
| R-23 | Shopping list (`/shopping`, permission `purchase_order.manage`): open orders of suppliers whose channel is *pickup*, with what is still owed, per supplier; plus needs already assigned to a pickup supplier but not ordered yet. Print (clean print layout), *Share* (the phone's share menu, where the browser offers it) and *Copy* (only items not ticked). Ticks are kept only in the browser and change nothing in the system; receipt is recorded on the Receiving screen. Direct export to Google Keep is not built (its API is for Workspace accounts only, as far as is known). |
| R-17 | Hold reasons (proposal; none exist in live data): `no_supplier`, `price_check`, `supplier_out_of_stock`, `awaiting_info`, `other`. |
| R-18 | This module **only reads the catalogue**. No requisition action changes `products` or supplier links, except the explicit "create link" from R-06. |
| R-19 | "To collect" (`pickup`): the item is closed by a "bought" mark **together with the receipt** (amount and photo; the photo is optional with a warning as in R-10). The receipt is the receiving document for that item. |

## Proposed schema changes (one or more additive migrations; numbers assigned at implementation)
- `requisition_items.requested_quantity` becomes nullable (simple mode).
- New: `product_location_defaults` (standard quantity), `product_roles`, `roles.restricts_catalog`, `products.is_resale`, `approval_rules`, attachments for delivery-note photos (outside the public directory).
- New columns: `suppliers.fulfilment_mode`; mode settings per organisation and location.
- New status values: `awaiting_approval`, `partially_delivered`, `cancelled`.
- No existing row is changed. The 13 live items stay valid.

## Out of scope for this specification
Transfers between locations; matching order, delivery note and invoice (SEF or OCR); Octopus preparation. The schema stays open for them.

## Neba's decisions (11 Dec 2026)
1. Entry mode: per location and per role; a product may belong to several roles (R-02, R-05).
3. Delivery-note photo: optional with a warning (R-10).
4. Extra confirmation at receipt: goods for resale (R-10).
5. Receiving: waiters, desk, management (R-10).
6. "To collect": mark and receipt (R-19).

## Open
1. Price source for approval by amount: decided (indicative price per product) and built. The threshold is optional and entered when the rule is switched on. The approver is a person or a role, as chosen (R-09); in Neba's ORBA installation it is a person, chosen when the rule is switched on.
2. Roles: role administration is built (`ROLES.md`) and migration 0005 creates `waiter`, `desk` and `hygienist`; `management` and others are created by Neba in the admin and assigned to each user by hand.
3. The "goods for resale" flag and the product–role links must be entered for 265 products; until then restricted roles see nothing and receiving has no extra confirmation.
4. The precedence of mode settings (R-02) is a proposal.
