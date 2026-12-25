# Purchase orders

[Srpski](../sr/PURCHASE-ORDERS.md) · Status: **implemented and tested (service tests, HTTP walk-through on a scratch database, screenshots at phone and desktop width); not applied in production** (needs migration 0015).

Goal: every purchase order is one document for one supplier and one location (each location has its own account and delivery place) that procurement can read out over the phone, print, copy or e-mail.

| Rule | Text |
|---|---|
| PO-01 | *Order* creates a purchase order for **one location** of a supplier. On *Ordering* every location has its own button; there is no "Order all". If one call carries the needs of several locations (old form), one order per location is created. All in one transaction. |
| PO-02 | Exception: *Deliver everything to one location* (rare: the supplier drives everything to one place that day). One order is created for the chosen location with the needs of all locations; the document lists the split by location. Sharing out between locations is done by internal delivery notes outside ORBA (planned feature, see ROADMAP). Until closed by hand, the needs of the other locations stay "ordered". |
| PO-03 | The way of ordering (phone, e-mail, in person) is chosen on the supplier card, defaulting to the supplier data, and written on the order. Viber and WhatsApp exist in the model but the interface does not offer them yet. |
| PO-04 | Pressing *Order* is the **record that the order was placed**. Procurement that orders by phone or in person still presses it in ORBA; this is the agreed rule, because it is the only way to measure the time from requisition to order. |
| PO-05 | The order is a document: number, date, who orders and for which location, place of delivery, items with quantity and unit, contact. The same text is shown, copied, printed, shared from the phone and e-mailed. Only holders of `purchase_order.manage` see it, and only for their locations. |
| PO-06 | Sending by e-mail: the button is offered only when the supplier has a valid e-mail address. The message goes into the existing sending queue and is sent by cron (`tools/cron.php`), not by the web request, so it does not arrive instantly. ORBA records when and to which address it was queued. That proves it was queued, not that it arrived. The supplier's reply goes to the sender address set in the SMTP settings, not to the procurement person. |
| PO-07 | Orders from before update 25 have no location and no channel; they stay as they are and may contain several locations. |

Limitation: ORBA does not check the supplier's minimum order value; it is only a reminder in the card header.
