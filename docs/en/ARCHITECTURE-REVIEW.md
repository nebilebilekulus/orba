# Architecture review for resale and easy administration

[Srpski](../sr/ARCHITECTURE-REVIEW.md) · Status: **review done (read-only), 22 Dec 2026; nothing in the code was changed.** ORBA was read as of update 23. NEBA: only the local copy of 10 Dec 2026 (commit `f2e995b`) was read; the review is repeated when the owner uploads the latest version. The effort figures are **rough estimates**, not measurements.

## Owner's starting decisions (22 Dec 2026)
The owner hosts the applications for clients himself, expects fewer than 10 clients in the first year, keeps full control and scales the hosting as needed. Be Well is client number 1 of both applications. The visual refresh is gradual, not in the next version.

## Proposed model (a proposal, not a decision)
**One code base, one database per client.** The application picks the client's configuration and database by domain. One code update serves all, migrations run over the databases, isolation is strong (a query bug cannot show another client's data), and backup, export and deletion per client are simple. `organization_id` stays for several sites inside one client. The decision is taken after this review and after the hosting choice.

## What was found (facts from the code)
- **A new empty installation cannot be started from the application.** After the migrations there is no organisation and no user, and the only way to the first user was the import, which is now removed. NEBA has an installer screen (`InstallController`: environment check, migrations, organisation, owner, default data) that can be ported.
- **One user, one organisation.** Sign-in takes the first active membership (`ORDER BY created_at LIMIT 1`), and the e-mail is unique across the database; a person cannot work in two organisations. With a database per client this is not a problem.
- **Super Admin is global:** an e-mail from `config.php` or the role `super_admin`; the `/system/*` pages (migrations, test e-mail) act on the whole database. In a shared database that would break isolation; with a database per client it stays within the client.
- **The look is hard-coded:** "ORBA" in `templates/layout/app.php` and `plain.php` (title, top bar, side menu, `theme-color`), in `lang/*/app.php` (name, footer) and in e-mail subjects. Colours are partly CSS variables (15 values in `:root`), but another 61 hex colours sit directly in rules.
- **One configuration:** `config/config.php` (database, `secret`, SMTP). There is no domain → client map. `tools/cron.php` handles one configuration, and its lock is one file in the system temp directory (`orba-cron.lock`): two clients on the same account would block each other.
- **Modules:** no per-client switching of features; the menu depends on permissions only.
- **Client administration:** Super Admin has only migrations and the test e-mail. There is no view of version, last cron run, mail queue, nor export and deactivation of a client. The application version is not shown anywhere.
- **Updating:** zip + manual deletion of removed files + migrations through a screen. For 10 installations that is 10 manual procedures and 10 places for a mistake.
- **Security (present):** bcrypt, throttling per e-mail and IP (HMAC fingerprints), CSRF, cookie `httponly` + `samesite=Lax` + `secure` under HTTPS, session renewal at sign-in, immediate sign-out of a deactivated account. **Missing:** e-mail verification (all 22 addresses were unverified at cut-over), two-step sign-in, security headers (CSP, `X-Content-Type-Options`, `Referrer-Policy`, HSTS), self-service password reset by e-mail.
- **Isolation tests:** 14 of 20 tests include a second organisation, but there is no systematic suite proving for every table and screen that client A cannot see client B. With a database per client that risk almost disappears.
- **Legal:** ORBA has no `LICENSE` file; NEBA is `proprietary` in `composer.json`. `docs/CREDITS.md` names the origin of the database schema (an earlier system, developed with ChatGPT). Ownership of the code towards Be Well is not confirmed in writing (an open condition before the first sale; a question for the owner and a lawyer, not for me).
- **There is no shared core between NEBA and ORBA:** the same-named classes (`Router`, `Session`, `Csrf`, `Config`, `I18n`, `Auth`, `View`) differ by 19–171 lines; different namespaces (`Orba\` / `Neba\`), different autoloaders (ORBA its own, NEBA through Composer with PHPUnit), different `Migrator`. NEBA has an `organizations` table and an `org_id` column (locations, employees, users, settings), named differently from ORBA's `organization_id`; whether isolation by organisation is enforced everywhere I did not check.

## Gap list, effort and order
Effort: S = up to 1 day, M = 2–4 days, L = 1–2 weeks of work, including tests and documentation, without waiting for the owner.

| # | Gap | Effort | Why this order |
|---|---|---|---|
| 1 | Written agreement on code ownership with Be Well; `LICENSE` | owner / lawyer | A condition before the first sale; independent of code |
| 2 | First start of an empty installation (organisation, administrator, locations, roles) | M | Without it there is no second client; NEBA already has a model |
| 3 | Configuration and database chosen by domain; cron and migrations over all clients | M | Foundation of the database-per-client model; changes the core, so early |
| 4 | Appearance variables (colours, spacing) with no visible change; then name, logo and accent colour per client | M | Same work as the visual refresh; low risk |
| 5 | Client overview for Super Admin: version, last cron, mail queue, deactivation, export | M | "Easy administration" |
| 6 | Security headers, e-mail verification, password reset by e-mail | M | Before a client outside Be Well gets access |
| 7 | Per-client modules (feature switches) | S–M | Only when a second client has different needs |
| 8 | Script to update all installations and show the version | M | Value grows with the number of clients |
| 9 | Two-step sign-in | M–L | On a client's request |
| 10 | Shared core of NEBA and ORBA | L | Most expensive, least urgent; first align autoload and `Migrator`, merge the core at packaging time |

Precondition for items 3, 7 and 10 in NEBA: the latest code, uploaded by the owner.

## Open questions
1. Hosting: does it stay on cPanel with several subdomains, or move to a VPS before the second client? It affects items 3 and 8.
2. Data processing agreement and liability for downtime (GDPR-equivalent Serbian law): a question for a lawyer.
3. How long Be Well stays the only client: it decides how far items 2 and 3 can be postponed.
