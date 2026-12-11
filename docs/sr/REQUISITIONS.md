# Trebovanja: od potrebe do prijema

[English](../en/REQUISITIONS.md) · Status: **PREDLOŽENO (specifikacija). Implementirano i testirano (probna baza + HTTP) je samo R-04 (pretraga i sličice, bez R-05 filtera); sve ostalo je samo predlog. Ništa nije provereno u produkciji.** Odluke Nebe iz 11. 12. 2026. su ugrađene; tačke označene „otvoreno“ čekaju njegov odgovor.

Cilj: najkraći put od „nestaje“ do „stiglo“, bez gubitka sledljivosti. Pojednostavljuje se tok i ekrani, ne temeljna šema: PROCURA tabele ostaju i žive podaci važe bez izmene.

## Polazište (činjenice)
- `requisition_items` nosi status; trenutne vrednosti u živim podacima: `requested`, `ordered_pending_delivery`, `delivered`.
- Tri količine već imaju odvojena mesta: tražena (`requisition_items.requested_quantity`), naručena (`purchase_order_allocations.allocated_quantity`), primljena (`delivery_allocations.allocated_received_quantity`).
- `product_suppliers.is_preferred` već postoji (primarni dobavljač); jedan proizvod može imati više aktivnih dobavljača.
- Prijem je vezan za porudžbinu (`deliveries.purchase_order_id`) i ima `delivery_number` (broj otpremnice).
- `requested_quantity` je `NOT NULL`, što onemogućava režim „samo nestaje“; to traži migraciju.
- Mišljenje (nije izmereno u ekranima PROCURE): zaključavanja potražnje, korekcije količina, alokacije i delegirani prijemi čine tok složenijim nego što radnja traži.

## Četiri stanja
| Vidljivo stanje | Status stavke | Ko menja |
|---|---|---|
| Potrebno | `requested` | radnik (jedan dodir) |
| Čeka odobrenje | `awaiting_approval` (novo) | samo ako važi pravilo R-09 |
| Naručeno | `ordered_pending_delivery` | nabavka („Poruči“) |
| Primljeno | `delivered` (ili `partially_delivered`, novo) | primalac |
| Zatvoreno / otkazano | `delivered` ili `cancelled` (novo) | automatski / uz razlog |

„Na čekanju“ nije status nego oznaka (`hold_reason_code`) na stavci u `requested` ili `ordered_pending_delivery`, kako je u PROCURI. Postojeće vrednosti statusa se ne menjaju.

## Pravila
| Oznaka | Pravilo |
|---|---|
| R-01 | Jedinica posla je potreba za **proizvodom na lokaciji**. Najviše jedna otvorena potreba po (lokacija, proizvod); to čuva `requisition_demand_locks`. Pri novom zahtevu za proizvod koji je već otvoren **ne blokira**: pokazuje ko je tražio, kada i u kom je statusu, i nudi „dodaj količinu“ ili „odustani“. |
| R-02 | Dva režima unosa: **jednostavan** (samo „nestaje“, količina prazna) i **sa količinom**. Podrazumevani režim je podešavanje organizacije, uz izmenu po lokaciji. Otvoreno: da li treba i po ulozi. |
| R-03 | Količina za jednostavan režim: nabavka unosi **standardnu količinu** po (proizvod, lokacija, jedinica). Kad za par postoji najmanje 3 isporuke, predlog postaje medijana poslednjih 5 primljenih količina, a standardna ostaje rezervna. Predlog je uvek izmenjiv i **ne primenjuje se tiho**: nabavka ga potvrđuje u radnoj listi. Do tada je predlog onoliko dobar koliko je dobar ručni unos. |
| R-04 | Brz unos: pretraga od **2 znaka**, bez razlike u veličini slova i dijakritika (č=c), po početku naziva i početku svake reči, po aliasima (`product_search_aliases`) i po prevodu na jeziku korisnika (`translations`). Najviše 8 rezultata, svaki sa **malom sličicom**; bez slike prikazuje se neutralna ikona. Jedan dodir dodaje stavku (jednostavan režim) ili otvara polje za količinu. Otvoreno: kucanje nepalskog romanizovano. |
| R-05 | Vidljivost: `membership_product_groups` (novo) ograničava članstvo na grupe (kategorije, uključujući podkategorije). Bez redova, članstvo vidi ceo katalog. Proizvodi bez kategorije vide samo neograničeni korisnici. Važi za pretragu i za prikaz postojećih potreba. |
| R-06 | Dobavljač: pri poručivanju se predlaže aktivan `is_preferred`; nabavka može izabrati bilo kog aktivnog dobavljača proizvoda. Dobavljač van veze je dozvoljen uz upozorenje i ponudu da se veza napravi. Radnik dobavljača ne bira. |
| R-07 | Radna lista nabavke: stavke u `requested`, grupisane po dobavljaču pa po proizvodu, količine sabrane preko lokacija, uz najstariju potrebu i broj lokacija. Stavke bez dobavljača su grupa „Bez dobavljača“. Kanal je svojstvo dobavljača (`suppliers.fulfilment_mode`: `delivery` ili `pickup`, novo): lista ima prikaz „Poruči“ i prikaz „Ide se po robu“. |
| R-08 | „Poruči“ je jedna radnja po grupi dobavljača: u jednoj transakciji pravi `purchase_orders`, `purchase_order_items` i `purchase_order_allocations`, postavlja stavke na `ordered_pending_delivery` i piše istoriju. Ponavljanje istog zahteva ne pravi dupli nalog (ključ idempotentnosti). Stavka bez potvrđene količine ne može da se poruči. |
| R-09 | Odobrenje (`approval_rules`, novo; opciono, po organizaciji): **po kategoriji** se proverava pri zahtevu i stavka ide u `awaiting_approval`; **po iznosu** se proverava u „Poruči“, jer pri zahtevu iznos nije poznat. Cena je poslednja `unit_price` te veze iz prethodnih porudžbina; ako je nema, pravilo se ne okida, a stavka se označava „bez cene“. Odobrava ko ima `requisitions.approve`. Otvoreno: izvor cene. |
| R-10 | Prijem: jedna isporuka po porudžbini, sa brojem otpremnice. Podrazumevana radnja je „Stiglo kako piše“ (primljeno = naručeno). Samo odstupanja se unose po stavci: manjak, višak, oštećeno, zamena, uz obaveznu napomenu. Delimičan prijem ostavlja ostatak otvorenim ili ga otkazuje uz razlog. Fotografija otpremnice je opciona ili obavezna po podešavanju. Prima ko ima `deliveries.receive` na toj lokaciji. Otvoreno: koja roba traži dodatnu potvrdu (rok trajanja, veći iznos). |
| R-11 | Tri količine se nikad ne prepisuju jedna preko druge. Izmena tražene količine ide kroz `requisition_quantity_adjustments` (sa razlogom). |
| R-12 | Svaki prelaz piše red u `requisition_status_history` (ko, kad, od, do, razlog). Kod aplikacije ne radi UPDATE ni DELETE nad tim redovima. |
| R-13 | Stavka se zatvara automatski kad je primljeno najmanje naručeno ili kad je otkazana uz razlog. |
| R-14 | Otkazivanje: podnosilac svoju potrebu dok je `requested`; posle porudžbine samo nabavka, uz razlog. |
| R-15 | Obaveštenja idu podnosiocu na **njegovom jeziku**, preko postojećeg reda: naručeno, primljeno (sa odstupanjem ako ga ima), na čekanju, otkazano. Nabavka ne dobija poruku po svakoj potrebi nego zbirni pregled; odobravaču ide odmah. |
| R-16 | Rokovi se računaju iz istorije: od potrebe do porudžbine, od porudžbine do prijema; kašnjenje je kad prođe `expected_delivery_at` bez prijema. |
| R-17 | Razlozi čekanja (predlog, u živim podacima ih nema): `no_supplier`, `price_check`, `supplier_out_of_stock`, `awaiting_info`, `other`. |
| R-18 | Ovaj modul **samo čita katalog**. Nijedna radnja trebovanja ne menja `products` ni dobavljačke veze, osim izričitog „napravi vezu“ iz R-06. |

## Predložene izmene šeme (jedna ili više aditivnih migracija; broj se dodeljuje pri implementaciji)
- `requisition_items.requested_quantity` postaje nullable (jednostavan režim).
- Novo: `product_location_defaults` (standardna količina), `membership_product_groups`, `approval_rules`, prilozi za fotografije otpremnica (van javnog direktorijuma).
- Nove kolone: `suppliers.fulfilment_mode`; podešavanja režima po organizaciji i lokaciji.
- Nove vrednosti statusa: `awaiting_approval`, `partially_delivered`, `cancelled`.
- Nijedan postojeći red se ne menja. Živih 13 stavki ostaje važeće.

## Van obima ove specifikacije
Prenos među lokacijama; poređenje porudžbine, otpremnice i fakture (SEF ili OCR); priprema za Octopus. Šema ostaje otvorena za njih.

## Otvoreno (čeka Nebu)
1. Režim unosa: samo po lokaciji, ili i po ulozi?
2. Izvor cene za odobrenje po iznosu.
3. Fotografija otpremnice: obavezna ili opciona?
4. Koja roba traži dodatnu potvrdu pri prijemu?
5. Ko sme da prima robu (pretpostavka: menadžer lokacije i ko je dodeljen)?
6. Postupak za „ide se po robu“: sama oznaka „kupljeno“ ili i račun?
