# Data cut-over record

[Srpski](../sr/MIGRATION-PLAN.md) · Status: **performed by the owner on 14 Dec 2026 and verified in production**; the previous procurement application is retired and kept only as a read-only archive outside this repository.

This page used to be the plan and the rules for moving the data. The move is done, so the import and comparison code, screens and tools were **removed in update 23**. What remains is the record:

1. The database design was reused (ADR-0002), so users, products, suppliers, links and history kept their ids and password hashes; nobody had to register again.
2. Only the chain of active needs (status requested / awaiting approval / ordered / partially delivered, with orders, receipts and status history) was brought over. Finished and cancelled needs, the old audit log and login attempts were not.
3. Test needs entered in ORBA before the cut-over were deleted once, with a backup, before the import.
4. Two audit rows document the run and stay in the database as history: `import.procura_active` (counts and SHA-256 of the dump) and `needs.reset` (counts of deleted test rows).
5. No dump or personal data from the old system belongs in this repository. A dump left in `storage/import/` on the server contains personal data and is deleted by the owner.

The last version that could still import is preserved in git as branch `claude/procura-import-final` (commit `0f87a6c`).

Onboarding a **new client** (empty database, first organisation and administrator, catalogue import) is not covered here and is not built yet; see ARCHITECTURE-REVIEW.
