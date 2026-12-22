# Shelf life (expiry dates)

[Srpski](../sr/SHELF-LIFE.md) · Status: **implemented and tested (service tests, HTTP smoke on a scratch database); not applied in production** (needs migration 0013). Notifications (e-mail, cron) are **not built**; the menu badge is.

Goal: for products that spoil, know what expires where and when, and keep a trail that can stand as a HACCP record.

| Rule | Text |
|---|---|
| SL-01 | A product carries the flag *Has a shelf life* and an optional warning window in days before expiry (empty = 3). Set on the product page by holders of `catalog.manage`; every change is audited (`product.expiry`). |
| SL-02 | At receiving, each received line of a flagged product asks for an expiry date. One date takes the whole quantity. Several dates (up to three per line) each need a quantity; whatever is not covered becomes a batch without a date. |
| SL-03 | A missing date **never blocks** receiving. The batch is created without a date and appears in the overview as *Date not entered* (and in the menu badge) until someone enters it. An impossible date or quantities above what arrived reject the whole receipt with the entries kept, as for other receiving errors. |
| SL-04 | A batch belongs to a product and a location (the receiving location chosen on the form), keeps its quantity and unit, and links to the delivery line. Only quantities that actually arrived create batches. A repeated submit (double click) creates nothing. |
| SL-05 | The overview *Shelf life* is visible to **every signed-in employee** who works in at least one location, for the locations they work in (super admin: all). Filters: location, group (product category), status. Most urgent first: no date, then by date. |
| SL-06 | Status: *Date not entered*; *Expired* (date before today); *Expires soon* (today up to the warning window); *In date*. The menu badge counts the first three. |
| SL-07 | **Closing is manual** until a point-of-sale integration exists: *Used* or *Discarded*, with a quantity (empty = all that is left) and an optional note. Closing part of a batch leaves the rest open; when nothing is left the batch is closed. |
| SL-08 | Every employee with access to the location may enter or change a date and close; there is no extra permission. |
| SL-09 | **Nothing is deleted.** Every batch has an append-only list of events: received, date entered, date changed (before → after), used, discarded, each with who, when (to the microsecond), quantity and note. A closed batch stays in the database; the overview lists what was closed in the last 90 days. |
| SL-10 | Out of scope now: notifications by e-mail or messenger, automatic consumption from the point of sale (Octopos has no batch tracking, so batches are new data in ORBA), labels, per-location warning windows. |
