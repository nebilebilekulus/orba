# ORBA architecture

**ORBA — Order · Receive · Balance · Audit** · [Srpski](../sr/ARCHITECTURE.md)

Status: **implemented**; the app runs on `orba.pantic.rs` (deployed by the owner, updates confirmed by him up to the connect-suppliers page). Telegram, web push and onboarding of a new client (first organisation and administrator, catalogue import) are **not built**.

## Environment (facts from the owner)
- cPanel shared hosting, PHP 8.5, MariaDB 10.11, no SSH, no terminal. Target: `orba.pantic.rs`.
- One cPanel cron job every 15 minutes is approved by the owner (same as NEBA).
- Migrations are applied from an admin page, not through phpMyAdmin (ADR-0003).

## Layers
```
public/        entry point, static assets
src/Infra      services over PDO: needs, ordering, receiving, approvals, metrics, product and supplier admin, roles, users, mail queue, migrator
src/Core       router support, config, i18n, session, CSRF, auth, DB
src/Http       controllers, forms
templates/     presentation only, text via t()
lang/          sr-Latn (default), en, ne (Nepali, machine draft); no UI text outside lang/
database/migrations/   numbered SQL, never edited after release
tools/         cron.php (mail queue), check-i18n.php, check-docs.php
```

## Principles
1. **The database is the asset.** ORBA starts from an existing schema design (ADR-0002), so every user, product, supplier, link and audit row carried over with the same ids.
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

## Screens and layout
One layout for every screen: on phones a top bar with a menu drawer (opened by the button, closed by tapping outside or Escape), on desktop a fixed side menu. The menu is grouped (Work, Catalogue, Administration, System) and shows only what the user's permissions allow; badges count needs waiting to be ordered and baskets waiting for approval. Tables marked `stack` become one block per row on narrow screens (each value carries its heading). Without JavaScript the menu stays a plain list.

## Notifications
E-mail through own SMTP client and `mail_queue` (ADR-0004), sent by `tools/cron.php`; implemented events: approval requested / decided. Telegram through a **new** ORBA bot (not the personal one) is planned and needs HTTPS and a token, optional web push later. SMS/Viber are off until the owner approves a cost (see ADR-0004).
