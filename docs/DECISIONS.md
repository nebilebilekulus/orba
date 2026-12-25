# Business decisions carried over from earlier conversations

Source: the owner's decisions in earlier conversations. Marked as decided unless noted.
Serbian terms are the names users see.

## Scope
- Procurement and receiving, informational at delivery-note level (ordered / delivered / entered into stock).
- Not accounting: no postings, no payments, no invoices module.
- Pilot: Be Well (three locations). Long-term: multi-tenant product for sale.

## Requisition statuses
Trebovano, Poručeno–čeka isporuku, Na čekanju (reason required), Isporučeno.

## Purchase order statuses
Draft (nacrt), ordered (poručeno), partially received (delimično primljeno), received (primljeno), cancelled (otkazano).

## Receiving
- Confirmation is at whole delivery-note level, not per item.
- A location administrator or waiter confirms: the channel notification was sent (Slack; must be a configurable
  per-organization setting) and the goods were either entered from the delivery note or delegated.
- Delegated: entry is taken over by procurement, managers, finance or the owner; no named assignee. It stays open
  until any authorized member confirms the entry.
- The system cannot prove that goods were really entered. Keep "recorded", "documented" and "verified" distinct.

## Roles
Master Admin (owner only; its screen comes last), Administrator, Nabavka, Finansije, Menadžer lokacije, Korisnik.
A title grants no rights; privileges do. Procurement sees all locations by default (admin can change it).
Cancelling a sent order: Nabavka, Finansije, Administrator. A location manager may create, edit and deactivate
products and change categories, but has no rights over suppliers.

## Catalog (strictest protection)
No change may endanger existing products, categories, fields or forms. Before any risky operation: impact analysis,
verifiable backup, checks before and after. Product photo is optional; link is optional.

## Suppliers
Match by tax ID (PIB), then registration number, never by name alone. Arcadia Team and Arkadija are the same supplier.

## Reports
Ordered vs delivered, differences, missing documentation. Filters: location, supplier, period, category.
Export to Excel and PDF. Exports always separate locations clearly.

## Open from earlier conversations (to design out, not to copy)
- Category mapping put every product into "Higijena"; categories must be changeable afterwards.
- The "already ordered" warning was English and hard to read.

## Purchase orders (decided 25 Dec 2026)
One purchase order per supplier and location (own account, own delivery place). Everything delivered to one location is the rare exception; sharing out is done by internal delivery notes (a later feature, see ROADMAP). Procurement must record every order in ORBA, whatever channel it uses (phone, e-mail, in person; Viber and WhatsApp later); this is what makes the time from requisition to order measurable. The order can be e-mailed to the supplier from ORBA.
