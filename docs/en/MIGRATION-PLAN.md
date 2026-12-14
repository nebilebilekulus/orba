# Migration plan: PROCURA → ORBA

[Srpski](../sr/MIGRATION-PLAN.md) · Status: **rehearsed, not performed**. The PROCURA production database is live: it is treated as read-only source data.

1. **Fresh dump** from the owner right before the switch (phpMyAdmin export). Never committed to git.
2. **Backup check:** the dump is stored by the owner; its SHA-256 is recorded in the import report.
3. **Dry run** into an empty ORBA database (`tools/import-procura.php --dry-run`): reports per-table row counts, orphan keys, duplicate keys. Writes nothing.
4. **Reconciliation:** source count = target count for every table; the tool refuses to continue on any mismatch.
5. **Real import** into the empty ORBA database. Ids and password hashes are kept as they are; nobody has to re-register.
6. **Verification** by the owner on screen: user list, product search, a supplier, open requisitions, the one delivery.
7. **Switch**: users are told the new address; PROCURA stays read-only until the owner decides.

Never: `DROP`, `TRUNCATE`, `DELETE` on the PROCURA database; cleanup of leftover rows; changing catalog rows during import.
Data changes after the dump (people keep ordering) are handled by a second dump and a repeatable import (idempotent by id) just before the switch.

## Tool
`php tools/import-procura.php DUMP.sql` runs a dry run (writes nothing). `--run` imports into an **empty** ORBA database in one transaction, compares row counts per table with the dump, checks every foreign key and rolls back on any mismatch. `schema_migrations` is never taken from the dump. Status: **implemented and tested** on synthetic fixtures and, locally, on the production dump of 2026-12-10 01:25 (all 31 data tables matched, 0 orphan rows). Not yet run on the real ORBA server.

## Cut-over rules (confirmed by the owner, 12 Dec 2026)
Based on the compare screen (*System → Compare with PROCURA*, writes nothing). Needs, orders, receipts and status history come from PROCURA (a merged supplier is redirected to the kept one). Audit logs and login attempts are united by content, with new ids (three login-attempt ids collide with different content). Suppliers, roles, role assignments, settings and translations stay as they are in ORBA. Users stay as in ORBA; only a later `last_login_at` from PROCURA is taken. PROCURA is frozen read-only on the night, a fresh dump is taken, and ORBA is the master afterwards; PROCURA stays as a read-only archive. **The executing step is not built**: it needs the real dump and a first run in rehearsal mode without writes, then the owner's explicit go-ahead.

**Addendum (owner, 12 Dec 2026, afternoon) — the import scope is narrowed:** from PROCURA only the **whole chain of active needs** is imported (needs in status requested / awaiting approval / ordered / partially delivered, with their orders, order items, allocations, receipts and status history). Nothing more: finished and cancelled needs, the audit log, login attempts and `last_login_at` are not imported; everything else stays as it is in ORBA, and PROCURA stays as a read-only archive. This replaces the earlier item "needs, orders, receipts and status history come from PROCURA" and the item about uniting the audit log and login attempts. Note for the dump: before importing, check that every product, supplier, user and location the active chain refers to exists in ORBA (a merged supplier is redirected to the kept one); whatever is missing goes into the report, not into a silent import. Status: **decision; the executing step is implemented** (see below).

**Executing step (14 Dec 2026): implemented and tested, not performed on the real ORBA.** `ProcuraActiveChain` (*System → Import from PROCURA*, `tools/import-procura-active.php`):
1. The **rehearsal** loads the dump into temporary tables (nothing is written to ORBA tables) and selects the chain: every line in status requested / awaiting approval / ordered / partially delivered, then everything connected to them until nothing new is added (the other lines of the same need, the whole order and its receipts, the other needs that order serves). The report shows separately how much was added only because of a link.
2. The products, units, locations, people and suppliers the chain refers to **must already exist in ORBA**; whatever is missing is listed with its name from the dump and the import does not run. A merged supplier is redirected to the kept one. A product–supplier link on an order line that ORBA does not have is left empty (the line is kept).
3. Also blocking: a need or order number that ORBA already uses for another row, and an open need in ORBA for the same product and location.
4. The **import** repeats the rehearsal, then in one transaction writes only new rows (rows whose id already exists are left alone, so a repeated import does not duplicate), verifies the counts, adds the duplicate-need locks and writes one audit row (`import.procura_active`) with the dump's SHA-256. Nothing is changed or deleted. Confirmation: backup + the word UVOZ.
5. **Deleting test needs in ORBA** (owner's decision, 14 Dec 2026: everything entered in ORBA so far is test data, deletion is forever): `NeedsReset` deletes all needs and the chain (orders, receipts, receipt photos, locks), leaves products, suppliers, links, people and settings alone, and writes an audit row `needs.reset` with the counts. Confirmation: backup + the word OBRISI. It refuses to run once the import has been performed.
The *Compare with PROCURA* screen stays as a diagnostic and is not part of the cut-over. Tried on the dump of 10 Dec: of 10 lines, 9 enter the chain, no problems. Left for the owner: a fresh dump, the rehearsal on the real ORBA and an explicit "go".
