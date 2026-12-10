# ADR-0003 Migrations through an admin page
Status: proposed. As in NEBA ADR-0005: numbered SQL files, applied from a Super Admin page with a lock, a log, checksum recorded in `schema_migrations` and a backup warning before running. Reason: production drift caused by manual phpMyAdmin imports (0019 is applied but not recorded).
