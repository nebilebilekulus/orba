# ORBA

**Order · Receive · Balance · Audit**: procurement for multi-location hospitality businesses.

ORBA — by Pantić & Claude

## Status

Foundation phase. Nothing here is deployed. ORBA is the successor of PROCURA
(`nebilebilekulus/procura`), which stays in production until ORBA reaches
feature parity and the data is migrated and verified.

## What it is

A requisition-driven procurement system: locations request goods, procurement
orders them, locations confirm receipt per delivery note, and every step leaves an
audit trail. It is not an accounting system: no postings, no payments.

## Planned stack (proposal, not yet confirmed)

PHP 8.5, MariaDB, cPanel hosting (no terminal, no cron by default), multilingual
from day one (Serbian Latin + English, no hardcoded strings), CI on GitHub Actions.

## Documentation

- [docs/DECISIONS.md](docs/DECISIONS.md): business decisions carried over from PROCURA
- [docs/CREDITS.md](docs/CREDITS.md): who built what, and how PROCURA relates to ORBA

---

## Srpski

**ORBA** (Order, Receive, Balance, Audit) je sistem za nabavku u ugostiteljstvu
sa više lokacija. Naslednik je aplikacije PROCURA, koja ostaje u produkciji dok
ORBA ne dostigne isti nivo i dok se podaci ne prenesu i provere.

Trenutna faza: temelji. Ništa još nije pušteno u rad.

ORBA — by Pantić & Claude
