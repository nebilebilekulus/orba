# Migration plan: PROCURA → ORBA

[Srpski](../sr/MIGRATION-PLAN.md) · Status: **proposed**. The PROCURA production database is live: it is treated as read-only source data.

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
