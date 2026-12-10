# Credits

- **Concept, business rules, testing and deployment:** Nebojša Pantić.
- **PROCURA** (`nebilebilekulus/procura`, from 2026-11-21): developed with ChatGPT (OpenAI).
  Its conversations, decisions and database structure are the specification for ORBA.
- **ORBA** (from 2026-12-10): developed with Claude (Anthropic).

Any code copied or adapted from PROCURA is listed below, with the file and the reason.
If this list is empty, ORBA was written from scratch using PROCURA only as a specification.

| ORBA file | Origin in PROCURA | Note |
|---|---|---|
| (none yet) | | |

---

## Srpski

- **Koncept, poslovna pravila, testiranje i deploy:** Nebojša Pantić.
- **PROCURA** (od 21.11.2026): razvijena uz ChatGPT (OpenAI). Njeni razgovori, odluke i struktura baze su specifikacija za ORBU.
- **ORBA** (od 10.12.2026): razvija se uz Claude (Anthropic).

Svaki kod preuzet ili prilagođen iz PROCURE navodi se u tabeli iznad, sa fajlom i razlogom.


## Reused design (not code)

| What | Source | Where |
|---|---|---|
| Database schema design, migrations 0001–0019 (35 tables) | PROCURA (Nebojša Pantić with ChatGPT) | `database/migrations/` baseline, ADR-0002 |
