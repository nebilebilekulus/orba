# Zapis o prelasku podataka

[English](../en/MIGRATION-PLAN.md) · Status: **izveo vlasnik 14. 12. 2026. i proverio u produkciji**; prethodna aplikacija za nabavku je ugašena i čuva se samo kao arhiva za čitanje van ovog repozitorijuma.

Ova stranica je ranije bila plan i pravila prenosa podataka. Prenos je završen, pa su kod, ekrani i alati za uvoz i poređenje **uklonjeni u ažuriranju 23**. Ostaje zapis:

1. Šema baze je preuzeta (ADR-0002), pa su korisnici, proizvodi, dobavljači, veze i istorija zadržali id-jeve i heševe lozinki; niko nije morao ponovo da se registruje.
2. Preneti su samo lanac aktivnih trebovanja (status zatraženo / čeka odobrenje / naručeno / delimično isporučeno, sa porudžbinama, prijemima i istorijom statusa). Završena i otkazana trebovanja, stari audit i pokušaji prijave nisu.
3. Probna trebovanja uneta u ORBU pre prelaska obrisana su jednom, uz rezervnu kopiju, pre uvoza.
4. Dva audit zapisa dokumentuju izvođenje i ostaju u bazi kao istorija: `import.procura_active` (brojevi i SHA-256 dump-a) i `needs.reset` (brojevi obrisanih probnih redova).
5. Dump i lični podaci iz stare aplikacije ne pripadaju ovom repozitorijumu. Dump koji ostane u `storage/import/` na serveru sadrži lične podatke i vlasnik ga briše.

Poslednja verzija koja je još mogla da uvozi sačuvana je u git-u kao grana `claude/procura-import-final` (commit `0f87a6c`).

Uvođenje **novog klijenta** (prazna baza, prva organizacija i administrator, uvoz kataloga) ovde nije pokriveno i još nije napravljeno; vidi ARCHITECTURE-REVIEW.
