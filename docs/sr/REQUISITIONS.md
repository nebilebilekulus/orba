# Trebovanja: od trebovanja do prijema

[English](../en/REQUISITIONS.md) · Status: **IMPLEMENTIRANO i testirano na probnoj bazi (testovi servisa, HTTP prolaz): R-01, R-02, R-04, R-10 fotografija otpremnice (do 3 po prijemu, pravilo isključeno / preporučeno / obavezno po organizaciji i lokaciji, testirano), R-05 (katalog po ulozi, testirano: pravilo opsega, pretraga, provera pri slanju, lista), R-06, R-07, R-08, R-09 odobravanje po okvirnoj ceni (pravilo, prag, odobravalac osoba ili uloga, ekran *Odobravanja*, cena i oznaka „za dalju prodaju“ po proizvodu; testirano), R-10 potvrda pri prijemu za robu „za dalju prodaju“ (obavezna štikla, upisuje se u audit; testirano), R-15 prvi deo (e-mail odobravaocu kad korpa čeka i podnosiocu kad se odluči, na jeziku primaoca, prekidač po korisniku u *Moj nalog*; testirano), R-14 otkazivanje posle poručivanja (samo nabavka, razlog obavezan, samo dok ništa nije primljeno; testirano), R-16 rokovi isporuke po dobavljaču (ekran *Rokovi isporuke*: medijana trebovanja→porudžbina i porudžbina→prijem, otvorene i zakasnele porudžbine; testirano), R-11, R-12, R-13, R-17, R-18, kao i delovi R-10 (prijem, „stiglo kako piše“, napomena kod odstupanja, delimičan prijem, zatvaranje ostatka) i R-14 (otkazivanje dok je „potrebno“ / „čeka odobrenje“, dodavanje količine) koji ne traže fotografije. SAMO PREDLOG (nije građeno): R-03 standardne količine, ostatak R-15 (poruke poručeno / primljeno / zadržano / otkazano, dnevni pregled za nabavku, značka van Odobravanja), iznos i fotografija računa za preuzimanje (R-19; postoji samo oznaka dobavljača `fulfilment_mode`). Ništa nije provereno u produkciji.** Odluke Nebe iz 11. 12. 2026. su ugrađene; tačke označene „otvoreno“ čekaju njegov odgovor.

Cilj: najkraći put od „nestaje“ do „stiglo“, bez gubitka sledljivosti. Pojednostavljuje se tok i ekrani, ne temeljna šema: tabele osnovne šeme ostaju i žive podaci važe bez izmene.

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
| R-01 | Jedinica posla je stavka trebovanja za **proizvod na lokaciji**. Najviše jedno otvoreno trebovanje po (lokacija, proizvod); to čuva `requisition_demand_locks`. Pri novom zahtevu za proizvod koji je već otvoren **ne blokira**: pokazuje ko je tražio, kada i u kom je statusu, i nudi „dodaj količinu“ ili „odustani“. |
| R-02 | Dva režima unosa: **jednostavan** (samo „nestaje“, količina prazna) i **sa količinom**. Podrazumevani režim je podešavanje organizacije, uz izmenu **po lokaciji i po ulozi** (odluka Nebe, 11. 12.). Predlog redosleda kad se podešavanja razlikuju: uloga ispred lokacije, lokacija ispred organizacije; korisnik sa više uloga dobija režim sa količinom ako ga bar jedna uloga traži. |
| R-03 | Količina za jednostavan režim: nabavka unosi **standardnu količinu** po (proizvod, lokacija, jedinica). Kad za par postoji najmanje 3 isporuke, predlog postaje medijana poslednjih 5 primljenih količina, a standardna ostaje rezervna. Predlog je uvek izmenjiv i **ne primenjuje se tiho**: nabavka ga potvrđuje u radnoj listi. Do tada je predlog onoliko dobar koliko je dobar ručni unos. |
| R-04 | Brz unos: pretraga od **2 znaka**, bez razlike u veličini slova i dijakritika (č=c), po početku naziva i početku svake reči, po aliasima (`product_search_aliases`) i po prevodu na jeziku korisnika (`translations`). Najviše 8 rezultata, svaki sa **malom sličicom**; bez slike prikazuje se neutralna ikona. Jedan dodir dodaje stavku (jednostavan režim) ili otvara polje za količinu. Otvoreno: kucanje nepalskog romanizovano. |
| R-05 | Vidljivost je **po ulozi**, a jedan proizvod može pripadati **više uloga** (odluka Nebe, 11. 12.): `product_roles` (novo, veza proizvod–uloga). Uloga označena kao ograničena (`roles.restricts_catalog`, novo) vidi samo proizvode vezane za nju; uloga bez oznake vidi ceo katalog. Korisnik sa više uloga vidi uniju. Proizvod bez ijedne veze vide samo neograničene uloge. Važi za pretragu, za proveru pri slanju trebovanja i za prikaz postojećih trebovanja (*Trebovanja*); ne važi za *Poručivanje* i *Prijem robe*. **Implementirano** (migracija 0008, ekran *Uloge → Katalog uloge*); proizvodi se biraju pojedinačno, uz prečicu „cela grupa“. Ovo zamenjuje raniji predlog `membership_product_groups`. |
| R-06 | Dobavljač: pri poručivanju se predlaže aktivan `is_preferred`; nabavka može izabrati bilo kog aktivnog dobavljača proizvoda. Dobavljač van veze je dozvoljen uz upozorenje i ponudu da se veza napravi. Radnik dobavljača ne bira. |
| R-07 | Radna lista nabavke: stavke u `requested`, grupisane po dobavljaču pa po proizvodu, količine sabrane preko lokacija, uz najstarije trebovanje i broj lokacija. Stavke bez dobavljača su grupa „Bez dobavljača“. Kanal je svojstvo dobavljača (`suppliers.fulfilment_mode`: `delivery` ili `pickup`, novo): lista ima prikaz „Poruči“ i prikaz „Ide se po robu“. **Predlog korisnika (11. 12., Momčilo preko Nebe, za PROCURU, prenet u ORBU):** stavka menija „Poručivanje“ otvara ovu listu odmah, već popunjenu **svim što čeka poručivanje**, bez filtriranja; pored stavke menija stoji broj. Stavke na čekanju su u odeljku ispod, a „Bez dobavljača“ je uvek vidljivo. |
| R-08 | „Poruči“ je jedna radnja po grupi dobavljača: u jednoj transakciji pravi `purchase_orders`, `purchase_order_items` i `purchase_order_allocations`, postavlja stavke na `ordered_pending_delivery` i piše istoriju. Ponavljanje istog zahteva ne pravi dupli nalog (ključ idempotentnosti). Stavka bez potvrđene količine ne može da se poruči. |
| R-09 | Odobravanje (`approval_rules`, opciono, jedno pravilo po organizaciji). Pravilo se uključuje sa **opcionim pragom** i **obaveznim odobravaocem, osobom ili ulogom** koji se biraju u pravilu (odluka Nebe, 11. 12.: kod nas osoba; pravilo bez odobravaoca ne može da se uključi). Vrednost je poznata pri zahtevu iz **okvirne cene** po proizvodu (`product_attributes`, opciona, unosi administrator; odluka Nebe, 12. 12.). Vrednost korpe (jedno slanje) = zbir količina × okvirna cena; nedostajuća količina računa se kao 1; proizvod bez cene računa se kao 0 (ekran cena pokazuje koliko ih nema cenu). Vrednost korpe ≥ prag, ili prag nije zadat, šalje sve njene trebovanja u `awaiting_approval` umesto `requested`. Odobravalac ih vidi u *Odobravanja* i odobrava (→ `requested`) ili odbija uz obavezan razlog (→ `cancelled`, razlog `rejected`). Odlučuje samo određeni odobravalac (i Super Admin); posebna dozvola nije potrebna. Svaka odluka je u istoriji statusa. Trebovanja koje čekaju odobrenje nisu na listi Poručivanja. Izmena pravila ne dira trebovanja koje već čekaju. Ugrađeno migracijom 0010 (`product_attributes`, `approval_rules`); ekrani *Odobravanja* (`/approvals`, sa značkom za odobravaoca) i *Podešavanja → Odobravanje trebovanja*; okvirna cena i oznaka „za dalju prodaju“ su na obrascu proizvoda. Ranija zamisao da se iznos proverava pri „Poruči“ je odbačena. |
| R-10 | Prijem: jedna isporuka po porudžbini, sa brojem otpremnice. Podrazumevana radnja je „Stiglo kako piše“ (primljeno = naručeno). Samo odstupanja se unose po stavci: manjak, višak, oštećeno, zamena, uz obaveznu napomenu. Delimičan prijem ostavlja ostatak otvorenim ili ga otkazuje uz razlog. **Fotografija otpremnice (implementirano, migracija 0009): pravilo se bira po organizaciji i lokaciji u *Podešavanjima* (isključeno / preporučeno / obavezno); podrazumevano je „preporučeno“ = opciona uz upozorenje** (odluka Nebe; bez nje se prijem snima i u listi *Poslednji prijemi* piše „bez fotografije“, a slika se može dodati kasnije). Do 3 slike po prijemu, ponovo kodirane kao JPEG (najviše 1600 px, uz ispravljenu orijentaciju), čuvaju se izvan javnog foldera (`storage/delivery-photos/`), vide ih samo prijavljeni sa `delivery.receive` ili `purchase_order.view`. Prima ko ima `delivery.receive` na toj lokaciji: **konobari, desk i menadžment** (odluka Nebe). **Roba za dalju prodaju** (oznaka `products.is_resale`, novo) traži dodatnu potvrdu pri prijemu: stavka se ne potvrđuje jednim zajedničkim dugmetom nego pojedinačno. |
| R-11 | Tri količine se nikad ne prepisuju jedna preko druge. Izmena tražene količine ide kroz `requisition_quantity_adjustments` (sa razlogom). |
| R-12 | Svaki prelaz piše red u `requisition_status_history` (ko, kad, od, do, razlog). Kod aplikacije ne radi UPDATE ni DELETE nad tim redovima. |
| R-13 | Stavka se zatvara automatski kad je primljeno najmanje naručeno ili kad je otkazana uz razlog. |
| R-14 | Otkazivanje: podnosilac svoje trebovanje dok je `requested`; posle porudžbine samo nabavka, uz razlog. |
| R-15 | Obaveštenja idu podnosiocu na **njegovom jeziku**, preko postojećeg reda: naručeno, primljeno (sa odstupanjem ako ga ima), na čekanju, otkazano. Nabavka ne dobija poruku po svakom trebovanju nego zbirni pregled; odobravaču ide odmah. |
| R-16 | Rokovi se računaju iz istorije: od trebovanja do porudžbine, od porudžbine do prijema; kašnjenje je kad prođe `expected_delivery_at` bez prijema. |
| R-20 | Trebovanje bez količine nosi **nivo**: *pri kraju* ili *nestalo* (obavezno u jednostavnom unosu). Nabavka u radnoj listi prvo vidi nivo, *nestalo* pre *pri kraju*. |
| R-21 | **Uobičajena količina** iz minimalne zalihe i standardne količine proizvoda: pri kraju = standardna; nestalo = minimum + standard; bez nivoa = veća od dve; ako je zadato samo jedno pravilo, ono; ako nijedno, nema pravila. Upisuje se u polje za količinu, a količina iznad nje daje tekstualno upozorenje (ništa se ne blokira), i pri unosu trebovanja i pri poručivanju. Obrazac za poručivanje je unapred popunjen njome kad trebovanje nema količinu. |
| R-22 | Nabavka (i više) vidi minimum i standard uz proizvod u radnoj listi; korpa za odobravanje sa cenom starijom od crvenog praga označena je kao okvirna. |
| R-23 | Lista za kupovinu (`/shopping`, dozvola `purchase_order.manage`): otvorene porudžbine dobavljača sa kanalom *lično preuzimanje*, sa onim što se još duguje, po dobavljaču; plus trebovanja dodeljena takvom dobavljaču a još neporučena. Štampa (čist izgled za štampu), *Podeli* (meni telefona, gde ga pregledač nudi) i *Kopiraj* (samo ono što nije čekirano). Kućice se pamte samo u pregledaču i ništa ne menjaju u sistemu; prijem se evidentira na ekranu Prijem robe. Direktan izvoz u Google Keep nije građen (njegov API je, koliko je poznato, samo za Workspace naloge). |
| R-17 | Razlozi čekanja (predlog, u živim podacima ih nema): `no_supplier`, `price_check`, `supplier_out_of_stock`, `awaiting_info`, `other`. |
| R-18 | Ovaj modul **samo čita katalog**. Nijedna radnja trebovanja ne menja `products` ni dobavljačke veze, osim izričitog „napravi vezu“ iz R-06. |
| R-19 | „Ide se po robu“ (`pickup`): stavka se zatvara oznakom „kupljeno“ **zajedno sa računom** (iznos i fotografija; fotografija opciona uz upozorenje kao u R-10). Račun je dokument prijema za tu stavku. |

## Predložene izmene šeme (jedna ili više aditivnih migracija; broj se dodeljuje pri implementaciji)
- `requisition_items.requested_quantity` postaje nullable (jednostavan režim).
- Novo: `product_location_defaults` (standardna količina), `product_roles`, `roles.restricts_catalog`, `products.is_resale`, `approval_rules`, prilozi za fotografije otpremnica (van javnog direktorijuma).
- Nove kolone: `suppliers.fulfilment_mode`; podešavanja režima po organizaciji i lokaciji.
- Nove vrednosti statusa: `awaiting_approval`, `partially_delivered`, `cancelled`.
- Nijedan postojeći red se ne menja. Živih 13 stavki ostaje važeće.

## Van obima ove specifikacije
Prenos među lokacijama; poređenje porudžbine, otpremnice i fakture (SEF ili OCR); priprema za Octopus. Šema ostaje otvorena za njih.

## Odluke Nebe (11. 12. 2026)
1. Režim unosa: po lokaciji i po ulozi; proizvod može pripadati više uloga (R-02, R-05).
3. Fotografija otpremnice: opciona uz upozorenje (R-10).
4. Dodatna potvrda pri prijemu: roba za dalju prodaju (R-10).
5. Prijem: konobari, desk, menadžment (R-10).
6. „Ide se po robu“: oznaka i račun (R-19).

## Otvoreno
1. Izvor cene za odobrenje po iznosu: odlučeno (okvirna cena po proizvodu) i građeno. Prag je opcion i unosi se pri uključivanju pravila. Odobravač je osoba ili uloga, po izboru (R-09); u ORBA instalaciji Nebe to je osoba, koju on bira pri uključivanju.
2. Uloge: administracija uloga je napravljena (`ROLES.md`) i migracija 0005 pravi `waiter`, `desk` i `hygienist`; `management` i ostale pravi Neba u administraciji, a svakom korisniku ih dodeljuje ručno.
3. Oznaka „roba za dalju prodaju“ i veze proizvod–uloga treba uneti za 265 proizvoda; do tada ograničene uloge ne vide ništa, a prijem nema dodatnu potvrdu.
4. Redosled prioriteta podešavanja režima (R-02) je predlog.
