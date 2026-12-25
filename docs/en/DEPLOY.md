# First install on orba.pantic.rs

[Srpski](../sr/DEPLOY.md) · Status: **performed by the owner on `orba.pantic.rs`**; the updates below were uploaded by him one by one (those up to 12 reported working). Before wide use: HTTPS (AutoSSL in cPanel), `upload_max_filesize` of at least 12M (delivery-note photos), `setup_token` set to `''`, `secret` rotated, `storage/` writable and not public.

1. cPanel: create the subdomain `orba.pantic.rs` (document root = the `public` folder), an empty MariaDB database and a user with all privileges on it. Select PHP 8.5 in MultiPHP and click Apply.
2. Upload the package (all folders next to `public/`). Copy `config/config.example.php` to `config/config.php` and fill in database, `secret` (long random), `smtp`, `super_admin_emails` (your e-mail) and `setup_token` (20+ random characters). Never send these values in chat.
3. Open `https://orba.pantic.rs/system/migrations?token=<setup_token>` → tick the backup box → *Apply migrations*.
4. On this installation the data was moved on 14 Dec 2026 (see MIGRATION-PLAN). The import no longer exists; the first organisation and administrator for a new, empty installation are not built yet (see ARCHITECTURE-REVIEW).
5. Sign in with your existing account. Remove `setup_token` from `config.php`.
6. Sign in → *System → Test e-mail* → *Send test e-mail*. It sends to your own address using the `smtp` block of `config.php` and shows the exact error if it fails (e.g. a certificate that does not match the `host` name).
7. cPanel → Cron Jobs: every 15 minutes `php <path>/tools/cron.php` (use the path cPanel shows; do not guess it). cPanel may run the CGI PHP binary: the script accepts both CLI and CGI and writes `php=<version>/<sapi>` into each log line, so `storage/cron.log` also shows which PHP runs.

The token only works while the `users` table is empty or missing, so it stops working by itself after the import.

## Update 2: users and account (no migration)
Upload the changed files over the same paths (File Manager → Upload → Extract). No new migration and no change to `config.php` is required; optional `'base_url' => 'https://orba.pantic.rs'` sets the link in invitation e-mails (otherwise it is taken from the address used by the administrator). New pages: *Users* (list, create, edit, reset, deactivate) and *My account* (language, phone, notifications, password). See `docs/en/USERS.md`.

## Update 3: translations and Nepali (needs migration 0004)
1. Upload the changed files (File Manager → Upload → Extract).
2. Sign in as Super Admin → *System* → tick the backup box → *Apply migrations* (applies `0004_translations.sql`, adds one new table, changes nothing existing).
3. Language switcher: SR · EN · नेपाली (also on the sign-in page). Nepali text is a **machine draft**; a native speaker must review it. Admin screens stay in English when Nepali is chosen.

## Update 4: quick product search (no migration)
1. Upload the changed files (File Manager → Upload → Extract). New menu item: *Quick search*.
2. **Pictures:** the database only holds the file name (`products.image_path`); the images themselves were not imported. To show thumbnails, copy the contents of the earlier application's product-image folder into ORBA's `storage/product-images/` (outside the public directory; same file names). Without it the search still works and shows an empty frame instead of a picture. ORBA makes the small copies (96 px) itself in `storage/cache/` (needs the PHP GD extension; without it the original is shown).
3. Check: *Quick search* → type two letters of a known product.

## Update 5: roles (needs migration 0005)
Upload the changed files (File Manager → Upload → Extract), then as Super Admin → *System* → backup → *Apply migrations* (0005 adds the roles Konobar, Desk and Higijeničar with the permissions of `employee`; assigns them to nobody and changes nothing existing). New menu item *Roles* (visible only to holders of `roles.manage`). First action: *Roles → New role* → name "Management" → choose permissions (or *Copy* on `location_manager` and adjust) → *Create role*; then assign it to users on the *Users* page. See `docs/en/ROLES.md`.

## Update 6: needs, ordering, receiving (needs migration 0006)
Upload the changed files, then as Super Admin → *System* → backup → *Apply migrations* (0006 makes the requested quantity optional, adds `suppliers.fulfilment_mode` and the table `requisition_modes`; existing data is untouched). New menu items *Needs*, *Ordering* (with a count of what waits), *Receiving* and *Settings*; each shows only to holders of the matching permission (`requisition.create`/`requisition.view_own`, `purchase_order.manage`, `delivery.receive`, `organization.manage`). Nothing in the existing data is changed except: choosing a supplier on a need may add one `product_suppliers` link (only when the box is ticked). Pickup suppliers: set in *Suppliers* (Update 7).

## Update 7: suppliers and merging duplicates (needs migration 0007)
Upload the changed files, then as Super Admin → backup → *Apply migrations* (0007 adds the table `supplier_merges`). New menu item *Suppliers* (holders of `supplier.manage`): edit name, PIB and fulfilment (delivery / pickup), merge two suppliers, and the button *Apply confirmed merges* (the 7 pairs confirmed on 11 Dec 2026; safe to press twice). A merged supplier is deactivated, not deleted; its product links, orders and needs move to the kept one; import history rows are untouched.

## Update 8: cut-over rehearsal (no migration)
Cut-over rehearsal (the compare screen). Removed in update 23.

## Update 9: role catalogue (needs migration 0008)
Upload the changed files, then as Super Admin → backup → *Apply migrations* (0008 adds `roles.restricts_catalog` and the table `product_roles`; all roles stay unrestricted). New: *Roles → Role catalogue* per role: tick "Restrict this role" and the products it may see (for the hygienist role, the hygiene products). Nothing changes for anyone until a role is marked restricted *and* assigned. Test with a user who has only that role.

## Update 10: delivery-note photo (needs migration 0009)
Upload the changed files, then as Super Admin → backup → *Apply migrations* (0009: tables `delivery_photos`, `receiving_settings`). Photos are stored in `storage/delivery-photos/` (created automatically; it must be writable and not public). Default policy is "recommended"; change it under *Settings → Delivery-note photo at receipt*. Upload limit is set by the hosting (`upload_max_filesize`, `post_max_size`); an oversize photo gives a clear message and nothing is saved.

## Update 11: product administration (no migration)
Upload the changed files (no migration). New menu item *Products* (holders of `catalog.manage`): list with search, new/edit product, aliases, supplier links with the primary supplier, picture, and *Product groups*. Nothing is deleted, only deactivated; every change is in the audit log. Take a database backup before the first bulk edits of the catalogue.

## Update 12: connect suppliers, clearer product list (no migration)
Upload the changed files. *Products*: picture per row, filter by supplier and "no supplier", and the new page *Connect suppliers* (tick products, choose one supplier, save).

## Update 13: approving needs (migration 0010)
Upload the changed files, then as Super Admin → backup → *Apply migrations* (0010: `product_attributes`, `approval_rules`). Nothing changes until the rule is switched on: *Settings → Approving needs* (switch, optional threshold, who approves). Enter indicative prices on the product form (*Indicative price and resale*); a product without a price counts as 0 in the basket value.

## Update 14: resale confirmation, approval e-mails (no migration)
Upload the changed files. Goods marked "for resale" (product form) now show a tag at *Receiving* and need the confirmation tick. When approval is on, the approver gets an e-mail for each waiting basket and the requester one for the decision; each user can switch these off in *My account*. E-mail leaves through the queue, so `tools/cron.php` must be running.

## Update 15: cancel after ordering, lead times (no migration)
Upload the changed files. *Needs*: where procurement sees an ordered need it can cancel it with a reason (only while nothing has been received; the purchase order stays as sent). New menu item *Lead times* (procurement): medians per supplier for the last 30 / 90 / 365 days. "Late" needs the expected delivery date on the order, which is not entered yet.

## Update 16: add supplier (no migration)
Upload the changed files. *Suppliers* has a *New supplier* button (name, PIB, fulfilment mode, optional phone and e-mail). The same name or PIB cannot be entered twice; link products to the new supplier under *Products → Connect suppliers*.

## Update 17: connect groups (no migration)
Upload the changed files. *Products → Connect groups* works like *Connect suppliers*: tick products (the default filter shows those without a group), choose a group, save. Products already in the group are skipped, every change is audited, and an empty choice removes the group. Hygienists see only products of their own group, so grouping decides what they see.

## Update 18: password rules (no migration)
Upload the changed files. *Settings → Password rules* sets the minimum length (default now 4, was a fixed 8) and the required kinds of characters. The table already exists in the database, so no migration is needed.

## Update 19: procurement data, levels, Trebovanja (migration 0011)
Upload the changed files, then as Super Admin → backup → *Apply migrations* (0011: price history and age settings, minimum stock and standard quantity, need level, permission `pricing.manage`). Product page: *Price and stock* (only for roles with `pricing.manage`, which also need `catalog.manage` to open the product page). *Settings → Price age* sets the orange and red thresholds. Entering a need without a quantity asks for *running low* or *out*. The Serbian interface now says *Trebovanja* instead of *Potrebe*.

## Update 20: shopping list (no migration)
Upload the changed files. New menu item *Shopping list* (for roles with `purchase_order.manage`): print it, share it from the phone or copy it. Ticking an item does not record receipt; that stays on *Receiving*.

## Update 21: import of the active-needs chain and deleting test needs (no migration)
Import of the active-needs chain and deleting test needs; performed on 14 Dec 2026. Removed in update 23.

## Update 22: receiving on the phone, supplier details, product link (migration 0012)
Upload the changed files, then as Super Admin → backup → *Apply migrations* (0012: optional supplier fields). *Receiving*: on a phone each line is its own block, so the *Note* field is always on screen; after a rejected entry you return to the same shipment with the delivery-note number, quantities and notes kept (the photo has to be chosen again). *Suppliers*: the form has contact person, address, registration number, ordering days and cut-off time, delivery lead time, minimum order value, how the order is sent, payment terms and a note; everything is optional and for now only a reminder (ORBA does not check it when ordering). *Products*: the name is a plain-text link, *External link ↗* stands beside the category when a URL is entered, and the product page shows the URL as a site name with an *Edit* button.

## Update 23: shelf life (migration 0013) and removal of the earlier import
Upload the changed files (the package also contains update 22, so if you have not applied it yet this covers it), then as Super Admin → backup → *Apply migrations* (0012 and 0013; 0013 adds the shelf-life flag on products and the batch tables, changes nothing existing). **The zip only adds and overwrites, so delete these files by hand in File Manager** (no longer used): `src/Infra/ProcuraImporter.php`, `src/Infra/ProcuraActiveChain.php`, `src/Infra/ProcuraCompare.php`, `src/Infra/NeedsReset.php`, `tools/import-procura.php`, `tools/import-procura-active.php`, `templates/system/import.php`, `templates/system/compare.php`, `templates/system/reset_needs.php`, `lang/sr-Latn/chain.php`, `lang/sr-Latn/compare.php`, `lang/sr-Latn/import.php`, `lang/en/chain.php`, `lang/en/compare.php`, `lang/en/import.php`. If they stay they do no harm, but they are dead code. Also delete `storage/import/` with the dump (it holds personal data). The menu items *Import from PROCURA* and *Compare with PROCURA* are gone. New: a *Shelf life* card on the product page (flag and warning days), expiry-date rows at receiving for flagged products, and the menu item *Shelf life* (visible to all employees) with a badge. Try it: flag one product, receive it with a date, open *Shelf life*.

## Update 24: procurement notes, quantity correction, a clear message instead of HTTP 500 (migration 0014)
Upload the changed files, then as Super Admin → backup → *Apply migrations* (0014: notes table; if 0012 and 0013 are not applied yet they go first). Nothing is deleted by hand. On *To order*, under each group, there is a block *Notes and corrections (procurement only)*: a note on the item (optionally *to discuss*) and a *Correct* button for quantity and unit. Employees do not see notes. The warning "Quantity exceeds the usual" that showed on every item is fixed (CSS overrode the hiding). If the files are newer than the database you now get a message to apply migrations instead of a bare HTTP 500. Note: *Needed* is on both *Needs* (what the worker asked for) and *To order* (what waits for an order); it is the same item seen from two sides until it is ordered.

## Update 25: UX package (migration 0015)
Upload the changed files (the zip contains every change since update 24), then as Super Admin → backup → *Apply migrations* (0015: location, delivery place and channel on the purchase order; changes nothing existing). Nothing is deleted by hand. What changes: *Ordering* now has, per supplier, blocks per location, each with its own *Order* button, a summary for the call, a "⋯" menu per item (note, correction, move, hold) and a location filter; after *Order* the purchase order opens (read, print, copy, e-mail to the supplier). *Requisitions* are by location and phase, with finished items folded away. *Shelf life* is renamed in the Serbian menu to *Rokovi trajanja*. Every page has a short description. After editing, *Products* returns to the filtered list. CSS and JS carry a version in the address, so Ctrl+F5 is no longer needed. Sending by e-mail goes through the existing queue and cron; if cron does not run, the order waits in the queue.

## Update 26: Receiving (no migration)
Upload the changed files (the zip contains everything since update 25); no migration is needed. *Receiving*: orders by location, closed cards with age and a "late" mark, one item per row (note and shelf-life dates in "⋯"), a confirmation before closing the remainder. For procurement (`purchase_order.manage`): *Did not arrive, close* on an order and *Close old orders* in bulk; they cancel the items that did not arrive, with a reason, and cannot be undone. You close the old "Ordered" items in production yourself: first check on the spot what really arrived, only then close in bulk.

## Update 27: Receiving, who asked and closing an item (no migration)
Upload the changed files (the zip contains everything since update 25); no migration is needed. On *Receiving* every item shows who asked for it. Anyone who may receive at the location can close a single item as "did not arrive" (reason mandatory); it cannot be undone, and the history keeps who closed it.

## Update 28: Product groups, saving no longer stops on an old duplicate (no migration)
Upload the changed files (the zip contains everything since update 25); no migration is needed. A group name must be unique only among active groups, and unchanged rows are not checked. An inactive group no longer holds a name.
