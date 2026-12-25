# ORBA

**Order · Receive · Balance · Audit**: procurement for multi-location hospitality businesses.

ORBA — by Pantić & Claude

## Status

Running at `orba.pantic.rs`, deployed by the owner. It replaced the earlier procurement application; the data cut-over was done on 14 Dec 2026 (see `docs/en/MIGRATION-PLAN.md`). Working today (each item tested on a scratch database; production confirmation noted in `docs/en/DEPLOY.md`): users and roles, role-based catalogue, product and supplier administration, needs (simple or with quantity), approval by indicative price, ordering, receiving with delivery-note photo and resale confirmation, lead-time report, e-mail notifications through a queue, Serbian / English / Nepali interface. **Not built:** onboarding of a new client (first organisation and administrator, catalogue import), Telegram, standard quantities, the remaining notifications.

## What it is

A requisition-driven procurement system: locations request goods, procurement orders them, locations confirm receipt per delivery note, and every step leaves an audit trail. It is not an accounting system: no postings, no payments.

## Stack

PHP 8.5 (no framework, no Composer), MariaDB, cPanel hosting without SSH (deploy = upload a zip, apply migrations from the admin page), one cron job every 15 minutes for the mail queue, CI on GitHub Actions. No text outside `lang/`; mobile first.

## Documentation

English in `docs/en`, Serbian in `docs/sr` (same file names; `php tools/check-docs.php` checks parity):
ARCHITECTURE, DATA-MODEL, REQUISITIONS (rules R-01…R-19), PRODUCTS, ROLES, USERS, I18N, SHELF-LIFE, ITEM-NOTES, PURCHASE-ORDERS, ROADMAP, MIGRATION-PLAN, ARCHITECTURE-REVIEW, DEPLOY (first install and numbered updates), `adr/`.
Also [docs/DECISIONS.md](docs/DECISIONS.md) (business decisions carried over from earlier conversations) and [docs/CREDITS.md](docs/CREDITS.md).

## Checks before a commit

`php tools/check-i18n.php`, `php tools/check-docs.php`, and the tests in `tests/` (they need a scratch MariaDB; see the CI workflow for the variables).

---

## Srpski

**ORBA** (Order, Receive, Balance, Audit) je sistem za nabavku u ugostiteljstvu sa više lokacija. Zamenila je raniju aplikaciju za nabavku; podaci su preneti 14. 12. 2026. (vidi `docs/sr/MIGRATION-PLAN.md`).

Radi na `orba.pantic.rs` (otpremio vlasnik). Radi: korisnici i uloge, katalog po ulozi, administracija proizvoda i dobavljača, trebovanja (jednostavno ili sa količinom), odobravanje po okvirnoj ceni, poručivanje, prijem sa fotografijom otpremnice i potvrdom za robu za prodaju, izveštaj o rokovima isporuke, e-mail obaveštenja kroz red, interfejs na srpskom, engleskom i nepalskom. **Nije građeno:** prelazak iz PROCURE (postoji samo ekran poređenja, samo za čitanje), Telegram, standardne količine, ostala obaveštenja.

Dokumentacija: `docs/sr` (isti nazivi fajlova kao u `docs/en`).

ORBA — by Pantić & Claude
