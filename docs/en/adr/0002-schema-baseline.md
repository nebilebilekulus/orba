# ADR-0002 PROCURA schema as the baseline
Status: proposed. Reusing the **schema design** (not PHP code) keeps ids, hashes and history intact and makes the import a copy with checks. The schema is credited in `docs/CREDITS.md`. Alternative (new schema + transformation) was rejected: higher risk of data loss for no user benefit.
