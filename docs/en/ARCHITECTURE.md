# ORBA architecture

**ORBA — Order · Receive · Balance · Audit** · [Srpski](../sr/ARCHITECTURE.md)

Status: **proposed**. Nothing here is implemented or deployed yet.

## Environment (facts from the owner)
- cPanel shared hosting, PHP 8.5, MariaDB 10.11, no SSH, no terminal. Target: `orba.pantic.rs`.
- One cPanel cron job every 15 minutes is approved by the owner (same as NEBA).
- Migrations are applied from an admin page, not through phpMyAdmin (ADR-0003).

## Layers
```
public/        entry point, static assets
src/Core       router, config, i18n, session, CSRF, DB
src/Domain     rules without database or HTTP (requisition, ordering, receiving)
src/Infra      PDO repositories, migrations, mail, Telegram, import
src/Http       controllers, forms
templates/     presentation only, text via t()
lang/          sr-Latn, en (no UI text outside lang/)
database/migrations/   numbered SQL, never edited after release
tools/         cron.php, check-i18n.php, check-docs.php, import tools
```

## Principles
1. **The database is the asset.** ORBA starts from the PROCURA schema (ADR-0002), so every user, product, supplier, link and audit row carries over with the same ids.
2. **Business rules are carried over, code is not** (see `docs/DECISIONS.md`, `docs/CREDITS.md`).
3. Tenant scope on every query; permissions and location scope are separate from job titles.
4. Deactivate, never delete (users, locations, suppliers, products).
5. Every status change writes history and audit in the same transaction.

## Interfaces per role
| Role | Interface | Device |
|---|---|---|
| Super Admin (new) | everything, users, roles, migrations, system | desktop |
| Admin | users, locations, catalog, suppliers | desktop |
| Procurement | worklist, ordering, receiving, suppliers | desktop first |
| Location manager | own location requisitions, receiving | mobile + desktop |
| Employee | create requisitions, track own | **mobile first** |

## Notifications
E-mail through own SMTP client and `mail_queue` (ADR-0004), Telegram through a **new** ORBA bot (not the personal one), optional web push later. SMS/Viber are off until the owner approves a cost (see ADR-0004).
