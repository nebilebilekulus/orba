# Napomene na stavkama i ispravke

[English](../en/ITEM-NOTES.md) · Status: **implementirano i testirano (testovi servisa, HTTP prolaz na probnoj bazi); nije primenjeno u produkciji** (traži migraciju 0014).

Cilj: nabavka može da ostavi napomenu uz stavku (npr. „promenjen dobavljač, prođemo sutra zajedno“) i da ispravi pogrešno upisanu količinu ili jedinicu, uz trag ko je šta promenio.

| Pravilo | Tekst |
|---|---|
| IN-01 | Napomenu (1–500 znakova) uz stavku trebovanja piše svako ko ima `purchase_order.manage`, na stranici *Poručivanje*. Može imati oznaku *za razgovor*. Stavka mora pripadati organizaciji i, za članove ograničene na neke lokacije, jednoj od njihovih lokacija. |
| IN-02 | Napomene **vide samo oni sa pravom `purchase_order.manage`** (nabavka, menadžer, administrator). Zaposleni koji je tražio robu ih ne vidi ni na jednom svom ekranu. Obaveštenje podnosiocu trebovanja nije napravljeno. |
| IN-03 | Napomena se ne menja i ne briše. Oznaka *za razgovor* se zatvara dugmetom *Razgovarano*; napomena ostaje, sa vremenom zatvaranja. Stavka sa otvorenom oznakom ima žutu značku; napomene i ispravka su u meniju „⋯“ uz stavku. |
| IN-04 | Ispravka: stavka koja još čeka poručivanje (status `requested`) može da dobije drugu količinu i/ili jedinicu. Isto vrednosti ne prave ništa. Ispravka ide u istoriju statusa (razlog `corrected`) i kao automatska napomena vrste *correction* („1 g → 1 kom“). Ne menja proizvod: osnovna jedinica proizvoda ostaje ista, pa je i nju treba ispraviti u katalogu, inače se greška ponavlja. |
| IN-05 | Ista roba u dve jedinice je u listi za poručivanje dva reda i nikad jedan zbir; porudžbina grupiše po proizvodu i jedinici. |
| IN-06 | Ako baza još nema tabelu napomena, *Poručivanje* radi i prikazuje stavke bez napomena. Za sve ostale ekrane, nedostajuća tabela ili kolona daje poruku „Baza podataka nije ažurirana“ (HTTP 503) umesto praznog HTTP 500. |
