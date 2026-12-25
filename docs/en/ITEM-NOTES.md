# Item notes and corrections

[Srpski](../sr/ITEM-NOTES.md) · Status: **implemented and tested (service tests, HTTP walk-through on a scratch database); not applied in production** (needs migration 0014).

Goal: procurement can leave a note on an item (e.g. "supplier changed, let's go through it tomorrow") and correct a wrongly entered quantity or unit, with a trail of who changed what.

| Rule | Text |
|---|---|
| IN-01 | A note (1–500 characters) on a requisition item is written by anyone with `purchase_order.manage`, on the *To order* page. It may be flagged *to discuss*. The item must belong to the organisation and, for members limited to some locations, to one of theirs. |
| IN-02 | Notes are **visible only to holders of `purchase_order.manage`** (procurement, manager, administrator). The employee who requested the goods sees them on none of their screens. No notification to the requester has been built. |
| IN-03 | A note is never edited or deleted. A *to discuss* flag is closed with the *Discussed* button; the note stays, with the time of closing. An item with an open flag has a yellow pill; the notes and the correction are in the "⋯" menu of the item. |
| IN-04 | Correction: an item still waiting to be ordered (status `requested`) can get another quantity and/or unit. Identical values do nothing. The correction goes to the status history (reason `corrected`) and as an automatic note of kind *correction* ("1 g → 1 kom"). It does not change the product: the product's base unit stays as it is, so it must also be fixed in the catalogue or the mistake repeats. |
| IN-05 | The same goods in two units are two rows in the order list, never one sum; the purchase order groups by product and unit. |
| IN-06 | If the database has no notes table yet, *To order* still works and shows items without notes. On every other screen a missing table or column gives the message "The database is older than the files" (HTTP 503) instead of a bare HTTP 500. |
