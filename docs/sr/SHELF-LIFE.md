# Rok trajanja

[English](../en/SHELF-LIFE.md) · Status: **implementirano i testirano (testovi servisa, HTTP prolaz na probnoj bazi); nije primenjeno u produkciji** (traži migraciju 0013). Obaveštenja (e-mail, cron) **nisu napravljena**; značka u meniju jeste.

Cilj: za proizvode koji se kvare znati šta ističe, gde i kada, i imati trag koji može da posluži kao HACCP zapis.

| Pravilo | Tekst |
|---|---|
| SL-01 | Proizvod ima oznaku *Ima rok trajanja* i neobavezan prozor upozorenja u danima pre isteka (prazno = 3). Podešava se na stranici proizvoda (ko ima `catalog.manage`); svaka izmena ide u audit (`product.expiry`). |
| SL-02 | Pri prijemu, svaka primljena stavka označenog proizvoda traži datum isteka. Jedan datum važi za celu količinu. Više datuma (do tri po stavci) traži količinu uz svaki; ono što nije pokriveno postaje serija bez datuma. |
| SL-03 | Nedostajući datum **nikad ne blokira** prijem. Serija se pravi bez datuma i u pregledu stoji kao *Rok nije upisan* (i u značci u meniju) dok ga neko ne upiše. Nemoguć datum ili količine veće od primljene odbijaju ceo prijem uz sačuvan unos, kao ostale greške pri prijemu. |
| SL-04 | Serija pripada proizvodu i lokaciji (lokacija prijema izabrana u formi), čuva količinu i jedinicu i vezana je za stavku isporuke. Serije prave samo količine koje su stvarno stigle. Ponovljen unos (dupli klik) ne pravi ništa. |
| SL-05 | Pregled *Rokovi* vide **svi prijavljeni zaposleni** koji rade bar na jednoj lokaciji, za lokacije na kojima rade (super admin: sve). Filteri: lokacija, grupa (kategorija proizvoda), stanje. Prvo najhitnije: bez datuma, pa po datumu. |
| SL-06 | Stanje: *Rok nije upisan*; *Istekao* (datum pre danas); *Uskoro ističe* (od danas do prozora upozorenja); *U roku*. Značka u meniju broji prva tri. |
| SL-07 | **Zatvaranje je ručno** dok ne postoji veza sa kasom: *Potrošeno* ili *Bačeno*, sa količinom (prazno = sve što je ostalo) i neobaveznom napomenom. Delimično zatvaranje ostavlja ostatak otvoren; kad ništa ne ostane, serija je zatvorena. |
| SL-08 | Svaki zaposleni sa pristupom lokaciji sme da upiše ili izmeni datum i da zatvori; nema posebne dozvole. |
| SL-09 | **Ništa se ne briše.** Svaka serija ima dnevnik događaja koji se samo dopunjava: primljeno, datum upisan, datum izmenjen (pre → posle), potrošeno, bačeno, uz ko, kada (do mikrosekunde), količinu i napomenu. Zatvorena serija ostaje u bazi; pregled navodi šta je zatvoreno u poslednjih 90 dana. |
| SL-10 | Za sada van obima: obaveštenja e-poštom ili porukom, automatsko trošenje iz kase (Octopos nema praćenje serija, pa su serije u ORBI nov podatak), nalepnice, prozor upozorenja po lokaciji. |
