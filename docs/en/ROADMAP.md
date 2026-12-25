# Roadmap

[Srpski](../sr/ROADMAP.md) · These are **proposals and plans**, not promises and not finished work. The owner sets the order.

## Version 26: "Eye of God", procurement overview (proposed)
One overview of the critical points of procurement, visible by default only to the owner; access per role is configurable. Thresholds are configurable; proposal: 24 h from requisition without an order, and supplier lead time + 1 day. It shows: items waiting too long, items without a supplier, held items with reason and age, ordered but not received past the expected date, time from requisition to order per person and supplier, received less than ordered, cancelled, corrected. Depends on procurement actually recording orders in ORBA (PO-04); without that only receipt is measured.

## Internal delivery note (proposed, still to be elaborated)
A separate feature for the PO-02 case: when the supplier delivers everything to one location, the internal delivery note shares the goods out to the other locations and closes their items. Risk until it exists: locations that asked for goods have no receipt of their own in ORBA, and their items stay "ordered" until closed by hand. Content and flow are not worked out.

## Later (proposed)
- Notification to the requester when procurement corrects an item.
- Viber and WhatsApp as ways of sending the order.
- Shelf-life notifications (cron + e-mail).
- Gradual visual refresh (CSS variables, grouped menu with icons, per-client branding).
- Client overview, first-run installer, 2FA, security headers, shared core with NEBA.
