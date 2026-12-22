# Uloge i dozvole

[English](../en/ROLES.md) · Status: **implementirano i testirano (probna MariaDB + HTTP provera); još nije potvrđeno u produkciji**

Administrator pravi uloge i bira im dozvole; uloge se potom dodeljuju korisnicima na stranici *Korisnici*. Nova tabela nije potrebna: koriste se `roles`, `role_permissions`, `permissions` iz osnovne šeme.

## Činjenice iz žive baze u trenutku prelaska (samo zbirni podaci)
- 24 dozvole (`permissions` je zajednička tabela, bez organizacije), grupisane po prefiksu: `audit`, `catalog`, `dashboard`, `delivery`, `financial`, `organization`, `purchase_order`, `reports`, `requisition`, `roles`, `supplier`, `users`.
- Sistemske uloge: `employee` (6 dozvola), `location_manager` (11), `procurement` (14), `org_admin` (20). Dozvolu `roles.manage` ima samo `org_admin`.
- Dozvole se proveravaju pri svakom zahtevu (nema keširanja), pa izmena važi odmah.

## Pravila
| Oznaka | Pravilo |
|---|---|
| RL-01 | `/roles*` traži dozvolu `roles.manage` (Super Admin uvek prolazi). Stavka menija *Uloge* se vidi samo njima. |
| RL-02 | Nova uloga: naziv je obavezan (najviše 100 znakova) i jedinstven u organizaciji bez razlike u veličini slova. Šifra se pravi sama iz naziva (mala slova, bez dijakritika, `_` umesto razmaka; „Menadžment“ → `menadzment`) i dobija sufiks `_2`, `_3` ako je zauzeta. Šifra se kasnije ne menja. |
| RL-03 | Bez podizanja ovlašćenja: ko nije Super Admin, može da **dodeli i ukloni samo dozvole koje i sam ima** (preko uloge ili direktno). Ostale se prikazuju zaključane i ostaju kakve jesu. |
| RL-04 | „Kopiraj“ otvara obrazac za novu ulogu sa dozvolama već štikliranim po izabranoj ulozi; ništa se ne snima dok administrator ne potvrdi. |
| RL-05 | Zaštita od zaključavanja: uloga `org_admin` uvek zadržava `roles.manage` i `users.manage`, bez obzira na štikliranje. |
| RL-06 | Uloge se **ne brišu** (ni sistemske ni sopstvene). Naziv i dozvole se menjaju. Deaktivacija uloga nije napravljena (traži kolonu; otvoreno). |
| RL-07 | Izmena važi od sledećeg zahteva svakog korisnika sa tom ulogom. |
| RL-08 | Pravljenje i izmena upisuju `audit_logs` (`role.create`, `role.update`: ko, naziv i spisak dozvola pre i posle, IP, agent). |
| RL-09 | Lista uloga pokazuje vrstu (sistemska/sopstvena), broj aktivnih korisnika i broj dozvola. |
| RL-10 | Uloge su vezane za organizaciju; uloga druge organizacije se ne vidi ni ne menja (404). Naziv dozvole se prikazuje na jeziku korisnika (`perm.*`), a ako prevoda nema, prikazuje se opis iz baze. |

| RL-11 | Katalog po ulozi (R-05, migracija 0008): na *Uloge → Katalog uloge* uloga se može označiti kao **ograničena** i vezati za izabrane proizvode (grupisano po grupi proizvoda, sa kvačicom „cela grupa“). Korisnik je ograničen samo ako ima bar jednu ulogu i **sve** njegove uloge su ograničene; tada vidi uniju proizvoda vezanih za te uloge. Svaka neograničena uloga (ili nijedna uloga, ili Super Admin) znači ceo katalog. Ograničena uloga bez proizvoda ne vidi ništa (ekran upozorava). |
| RL-12 | Ograničenje važi za brzu pretragu, za proveru na serveru pri slanju trebovanja (ručno sastavljen zahtev za drugi proizvod se odbija) i za listu *Trebovanja*. Ne menja katalog i ne važi za *Poručivanje* i *Prijem robe*, koje rade nabavljači i primaoci. |
| RL-13 | Izmena oznake ili veza upisuje `audit_logs` (`role.catalog`: ograničena da/ne i broj proizvoda pre i posle). |
| RL-14 | `pricing.manage` (cene, minimalna zaliha, standardna količina; podešavanje starosti cene koristi `organization.manage`) pravi migracija 0011 i daje je ulogama koje već imaju `purchase_order.manage` ili `organization.manage`. Nova uloga, npr. *management*, dobija je na ekranu uloga. |

## Početne uloge (migracija 0005)
Migracija pravi po organizaciji tri uloge: `waiter` („Konobar“), `desk` („Desk“) i `hygienist` („Higijeničar“). Počinju sa dozvolama uloge `employee`, nisu sistemske i **ne dodeljuju se nikome**; korisnici zadržavaju postojeću ulogu dok administrator ne promeni. Migracija ne dira postojeće: uloga sa istom šifrom ostaje kakva jeste, a uloga koja već ima dozvole ih zadržava. Dalje uloge (npr. `management`) pravi administrator na stranici *Uloge*.

## Otvoreno
- Deaktivacija uloga (bez brisanja) i razlog zašto je uloga prestala da se koristi.
- Nepalski prevod naziva dozvola: administratorski ekrani ostaju na engleskom kad se izabere nepalski.
