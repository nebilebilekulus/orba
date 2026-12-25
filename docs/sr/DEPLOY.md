# Prva instalacija na orba.pantic.rs

[English](../en/DEPLOY.md) · Status: **izveo vlasnik na `orba.pantic.rs`**; ažuriranja ispod je otpremao jedno po jedno (ona do 12 prijavljena kao ispravna). Pre šire upotrebe: HTTPS (AutoSSL u cPanel-u), `upload_max_filesize` najmanje 12M (fotografije otpremnica), `setup_token` postavljen na `''`, rotiran `secret`, `storage/` upisiv i nejavan.

1. cPanel: napraviti poddomen `orba.pantic.rs` (document root = folder `public`), praznu MariaDB bazu i korisnika sa svim privilegijama nad njom. U MultiPHP izabrati PHP 8.5 i kliknuti Apply.
2. Otpremiti paket (svi folderi pored `public/`). Kopirati `config/config.example.php` u `config/config.php` i popuniti bazu, `secret` (dug slučajan), `smtp`, `super_admin_emails` (tvoj e-mail) i `setup_token` (20+ slučajnih karaktera). Ove vrednosti nikad ne slati u chat.
3. Otvoriti `https://orba.pantic.rs/system/migrations?token=<setup_token>` → štiklirati rezervnu kopiju → *Primeni migracije*.
4. Podaci su na ovoj instalaciji preneti 14. 12. 2026. (vidi MIGRATION-PLAN). Uvoz više ne postoji; prva organizacija i administrator za novu, praznu instalaciju još nisu napravljeni (vidi ARCHITECTURE-REVIEW).
5. Prijaviti se postojećim nalogom. Ukloniti `setup_token` iz `config.php`.
6. Prijaviti se → *Sistem → Probni e-mail* → *Pošalji probni e-mail*. Šalje na tvoju adresu preko bloka `smtp` iz `config.php`, a ako ne uspe prikazuje tačnu grešku (npr. sertifikat koji ne odgovara imenu u `host`).
7. cPanel → Cron Jobs: na svakih 15 minuta `php <putanja>/tools/cron.php` (putanja onako kako je cPanel prikazuje; ne pogađati). cPanel može da pokrene CGI PHP: skripta radi i sa CLI i sa CGI i u svaki red loga upisuje `php=<verzija>/<sapi>`, pa `storage/cron.log` pokazuje i koji PHP radi.

Token radi samo dok je tabela `users` prazna ili ne postoji, pa prestaje da važi sam posle uvoza.

## Ažuriranje 2: korisnici i nalog (bez migracije)
Otpremiti izmenjene fajlove preko istih putanja (File Manager → Upload → Extract). Nova migracija i izmena `config.php` nisu potrebne; opciono `'base_url' => 'https://orba.pantic.rs'` određuje link u pozivnim e-mailovima (inače se uzima iz adrese koju administrator koristi). Nove stranice: *Korisnici* (lista, pravljenje, izmena, reset, deaktivacija) i *Moj nalog* (jezik, telefon, obaveštenja, lozinka). Vidi `docs/sr/USERS.md`.

## Ažuriranje 3: prevodi i nepalski (traži migraciju 0004)
1. Otpremiti izmenjene fajlove (File Manager → Upload → Extract).
2. Prijaviti se kao Super Admin → *Sistem* → štiklirati rezervnu kopiju → *Primeni migracije* (primenjuje `0004_translations.sql`, dodaje jednu novu tabelu, ništa postojeće ne menja).
3. Izbor jezika: SR · EN · नेपाली (i na stranici za prijavu). Nepalski tekst je **mašinski nacrt**; mora da ga pregleda neko ko govori nepalski. Administratorski ekrani ostaju na engleskom kad se izabere nepalski.

## Ažuriranje 4: brza pretraga proizvoda (bez migracije)
1. Otpremiti izmenjene fajlove (File Manager → Upload → Extract). Nova stavka menija: *Brza pretraga*.
2. **Sličice:** u bazi je samo ime fajla (`products.image_path`), same slike nisu uvezene. Da bi se sličice videle, sadržaj direktorijuma sa slikama proizvoda iz ranije aplikacije kopirati u `storage/product-images/` u ORBA (van javnog direktorijuma; isti nazivi fajlova). Bez toga pretraga radi, a umesto slike je prazan okvir. Smanjene kopije (96 px) ORBA sama pravi u `storage/cache/` (traži PHP ekstenziju GD; bez nje se prikazuje original).
3. Provera: *Brza pretraga* → ukucati dva slova poznatog proizvoda.

## Ažuriranje 5: uloge (traži migraciju 0005)
Otpremiti izmenjene fajlove (File Manager → Upload → Extract), pa kao Super Admin → *Sistem* → rezervna kopija → *Primeni migracije* (0005 dodaje uloge Konobar, Desk i Higijeničar sa dozvolama uloge `employee`; ne dodeljuje ih nikome i ništa postojeće ne menja). Nova stavka menija *Uloge* (vidi se samo ko ima `roles.manage`). Prva radnja: *Uloge → Nova uloga* → naziv „Management“ → izabrati dozvole (ili *Kopiraj* kod `location_manager` pa dopuniti) → *Napravi ulogu*; zatim je dodeliti korisnicima na stranici *Korisnici*. Vidi `docs/sr/ROLES.md`.

## Ažuriranje 6: trebovanja, poručivanje, prijem (traži migraciju 0006)
Otpremiti izmenjene fajlove, pa kao Super Admin → *Sistem* → rezervna kopija → *Primeni migracije* (0006 čini traženu količinu opcionom, dodaje `suppliers.fulfilment_mode` i tabelu `requisition_modes`; postojeći podaci se ne diraju). Nove stavke menija *Trebovanja*, *Poručivanje* (sa brojem onoga što čeka), *Prijem robe* i *Podešavanja*; svaka se vidi samo ko ima odgovarajuću dozvolu (`requisition.create`/`requisition.view_own`, `purchase_order.manage`, `delivery.receive`, `organization.manage`). U postojećim podacima se ništa ne menja osim: izbor dobavljača na trebovanju može dodati jednu vezu u `product_suppliers` (samo ako je polje označeno). Dobavljači kod kojih se ide po robu: podešavaju se na ekranu *Dobavljači* (Ažuriranje 7).

## Ažuriranje 7: dobavljači i spajanje duplikata (traži migraciju 0007)
Otpremiti izmenjene fajlove, pa kao Super Admin → rezervna kopija → *Primeni migracije* (0007 dodaje tabelu `supplier_merges`). Nova stavka menija *Dobavljači* (ko ima `supplier.manage`): izmena naziva, PIB-a i načina nabavke (dostava / preuzimanje), spajanje dva dobavljača i dugme *Primeni potvrđena spajanja* (7 parova potvrđenih 11. 12. 2026; bezbedno je pritisnuti dvaput). Spojeni dobavljač se deaktivira, ne briše; njegove veze sa proizvodima, narudžbine i trebovanja prelaze na zadržanog; istorija uvoza se ne dira.

## Ažuriranje 8: proba prelaska (bez migracije)
Probni prolaz prelaska (ekran za poređenje). Uklonjeno u ažuriranju 23.

## Ažuriranje 9: katalog po ulozi (traži migraciju 0008)
Otpremi izmenjene fajlove, zatim kao Super Admin → backup → *Primeni migracije* (0008 dodaje `roles.restricts_catalog` i tabelu `product_roles`; sve uloge ostaju neograničene). Novo: *Uloge → Katalog uloge* po ulozi: štikliraj „Ograniči ovu ulogu“ i proizvode koje sme da vidi (za higijeničara, higijenske proizvode). Ništa se ne menja ni za koga dok uloga nije označena kao ograničena *i* dodeljena. Probaj sa korisnikom koji ima samo tu ulogu.

## Ažuriranje 10: fotografija otpremnice (traži migraciju 0009)
Otpremi izmenjene fajlove, zatim kao Super Admin → backup → *Primeni migracije* (0009: tabele `delivery_photos`, `receiving_settings`). Fotografije idu u `storage/delivery-photos/` (pravi se samo; mora biti upisiv i nejavan). Podrazumevano pravilo je „preporučeno“; menja se u *Podešavanja → Fotografija otpremnice pri prijemu*. Ograničenje veličine određuje hosting (`upload_max_filesize`, `post_max_size`); prevelika slika daje jasnu poruku i ništa se ne čuva.

## Ažuriranje 11: administracija proizvoda (bez migracije)
Otpremi izmenjene fajlove (bez migracije). Nova stavka menija *Proizvodi* (ko ima `catalog.manage`): lista sa pretragom, novi/izmena proizvoda, alias-i, veze sa dobavljačima sa glavnim dobavljačem, slika i *Grupe proizvoda*. Ništa se ne briše, samo deaktivira; svaka izmena je u audit logu. Pre prvih većih izmena kataloga napravi backup baze.

## Ažuriranje 12: povezivanje dobavljača, preglednija lista proizvoda (bez migracije)
Otpremi izmenjene fajlove. *Proizvodi*: slika uz svaki red, filter po dobavljaču i „bez dobavljača“, i nova stranica *Poveži dobavljače* (označi proizvode, izaberi jednog dobavljača, sačuvaj).

## Ažuriranje 13: odobravanje trebovanja (migracija 0010)
Otpremi izmenjene fajlove, zatim kao Super Admin → backup → *Primeni migracije* (0010: `product_attributes`, `approval_rules`). Ništa se ne menja dok se pravilo ne uključi: *Podešavanja → Odobravanje trebovanja* (prekidač, opcioni prag, ko odobrava). Okvirne cene se unose na obrascu proizvoda (*Okvirna cena i prodaja*); proizvod bez cene u vrednosti korpe računa se kao 0.

## Ažuriranje 14: potvrda za robu za prodaju, e-mailovi o odobravanju (bez migracije)
Otpremi izmenjene fajlove. Roba označena „za dalju prodaju“ (obrazac proizvoda) dobija oznaku na *Prijemu robe* i traži štiklu potvrde. Kad je odobravanje uključeno, odobravalac dobija e-mail za svaku korpu koja čeka, a podnosilac za odluku; svako može da ih isključi u *Moj nalog*. E-mail ide kroz red, pa `tools/cron.php` mora da radi.

## Ažuriranje 15: otkazivanje posle poručivanja, rokovi isporuke (bez migracije)
Otpremi izmenjene fajlove. *Trebovanja*: nabavka vidi poručeno trebovanje i može da ga otkaže uz razlog (samo dok ništa nije primljeno; porudžbina ostaje kakva je poslata). Nova stavka menija *Rokovi isporuke* (nabavka): medijane po dobavljaču za poslednjih 30 / 90 / 365 dana. „Kasni“ traži očekivani datum isporuke na porudžbini, a on se još ne unosi.

## Ažuriranje 16: dodavanje dobavljača (bez migracije)
Otpremi izmenjene fajlove. *Dobavljači* imaju dugme *Novi dobavljač* (naziv, PIB, način isporuke, opciono telefon i e-mail). Isti naziv ili PIB ne može dvaput; proizvode novom dobavljaču pridružuješ u *Proizvodi → Poveži dobavljače*.

## Ažuriranje 17: povezivanje grupa (bez migracije)
Otpremi izmenjene fajlove. *Proizvodi → Poveži grupe* radi kao *Poveži dobavljače*: čekiraj proizvode (podrazumevani filter su oni bez grupe), izaberi grupu, sačuvaj. Proizvodi koji su već u grupi se preskaču, svaka izmena ide u audit, a prazan izbor skida grupu. Higijeničari vide samo proizvode svoje grupe, pa grupa određuje šta vide.

## Ažuriranje 18: pravila lozinke (bez migracije)
Otpremi izmenjene fajlove. *Podešavanja → Pravila lozinke* podešava najmanju dužinu (sada podrazumevano 4, ranije fiksno 8) i obavezne vrste znakova. Tabela već postoji u bazi, migracija nije potrebna.

## Ažuriranje 19: podaci za nabavku, nivoi, Trebovanja (migracija 0011)
Otpremi izmenjene fajlove, zatim kao Super Admin → backup → *Primeni migracije* (0011: istorija cena i podešavanje starosti, minimalna zaliha i standardna količina, nivo trebovanja, dozvola `pricing.manage`). Stranica proizvoda: *Cena i zalihe* (samo za uloge sa `pricing.manage`, koje moraju imati i `catalog.manage` da bi otvorile stranicu proizvoda). *Podešavanja → Starost cene* podešava narandžasti i crveni prag. Trebovanje bez količine traži *pri kraju* ili *nestalo*. Srpski interfejs sada kaže *Trebovanja* umesto *Potrebe*.

## Ažuriranje 20: lista za kupovinu (bez migracije)
Otpremi izmenjene fajlove. Nova stavka menija *Lista za kupovinu* (za uloge sa `purchase_order.manage`): štampa, deljenje sa telefona ili kopiranje. Čekiranje stavke ne evidentira prijem; to ostaje na *Prijem robe*.

## Ažuriranje 21: uvoz lanca aktivnih trebovanja i brisanje probnih trebovanja (bez migracije)
Uvoz lanca aktivnih trebovanja i brisanje probnih trebovanja; izvedeno 14. 12. 2026. Uklonjeno u ažuriranju 23.

## Ažuriranje 22: prijem robe na telefonu, podaci o dobavljaču, link proizvoda (migracija 0012)
Otpremi izmenjene fajlove, zatim kao Super Admin → backup → *Primeni migracije* (0012: neobavezna polja dobavljača). *Prijem robe*: na telefonu je svaka stavka poseban blok, pa je polje *Napomena* uvek na ekranu; posle odbijenog unosa vraćaš se na istu pošiljku sa sačuvanim brojem otpremnice, količinama i napomenama (fotografiju treba izabrati ponovo). *Dobavljači*: forma ima kontakt osobu, adresu, matični broj, dane i sat naručivanja, rok isporuke, minimalnu vrednost, način slanja, rok plaćanja i napomenu; sve je neobavezno i za sada samo podsetnik (ORBA ih ne proverava pri poručivanju). *Proizvodi*: naziv je običan tekst-link, pored kategorije stoji *Spoljni link ↗* ako je URL unet, a na kartici proizvoda je URL prikazan kao sajt sa dugmetom *Izmeni*.

## Ažuriranje 23: rok trajanja (migracija 0013) i uklanjanje ranijeg uvoza
Otpremi izmenjene fajlove (paket sadrži i ažuriranje 22, pa ako ga još nisi primenio, ovo ga pokriva), zatim kao Super Admin → backup → *Primeni migracije* (0012 i 0013; 0013 dodaje oznaku roka na proizvodu i tabele serija, ništa postojeće ne menja). **Zip samo dodaje i prepisuje, pa ručno obriši u File Manager-u** ove fajlove (više se ne koriste): `src/Infra/ProcuraImporter.php`, `src/Infra/ProcuraActiveChain.php`, `src/Infra/ProcuraCompare.php`, `src/Infra/NeedsReset.php`, `tools/import-procura.php`, `tools/import-procura-active.php`, `templates/system/import.php`, `templates/system/compare.php`, `templates/system/reset_needs.php`, `lang/sr-Latn/chain.php`, `lang/sr-Latn/compare.php`, `lang/sr-Latn/import.php`, `lang/en/chain.php`, `lang/en/compare.php`, `lang/en/import.php`. Ako ostanu, ne smetaju radu, ali su mrtav kod. Obriši i `storage/import/` sa dump-om (sadrži lične podatke). Nestale su stavke menija *Uvoz iz PROCURE* i *Poređenje sa PROCUROM*. Novo: na stranici proizvoda kartica *Rok trajanja* (oznaka i dani upozorenja), pri prijemu robe redovi za datum isteka kod označenih proizvoda, i stavka menija *Rokovi* (vide je svi zaposleni) sa značkom. Probaj: označi jedan proizvod, primi ga sa datumom, otvori *Rokovi*.

## Ažuriranje 24: napomene nabavke, ispravka količine, jasna poruka umesto 500 (migracija 0014)
Otpremi izmenjene fajlove, zatim kao Super Admin → backup → *Primeni migracije* (0014: tabela napomena; ako 0012 i 0013 još nisu primenjene, primeniće se prve). Ništa se ne briše ručno. Na *Poručivanju* ispod svake grupe stoji blok *Napomene i ispravke (samo nabavka)*: napomena uz stavku (opciono *za razgovor*), dugme *Ispravi* za količinu i jedinicu. Zaposleni napomene ne vide. Ispravljeno je i upozorenje „Količina prevazilazi uobičajenu“, koje je stajalo uz svaku stavku (CSS je poništavao skrivanje). Ako su fajlovi novi a baza stara, umesto praznog HTTP 500 vidiš poruku da treba primeniti migracije. Napomena: *Potrebno* je i na *Trebovanjima* (šta je tražio radnik) i na *Poručivanju* (šta čeka porudžbinu); to je ista stavka viđena sa dve strane, dok se ne poruči.

## Ažuriranje 25: UX paket (migracija 0015)
Otpremi izmenjene fajlove (zip sadrži sve izmene od ažuriranja 24), zatim kao Super Admin → backup → *Primeni migracije* (0015: lokacija, mesto isporuke i način na porudžbenici; ništa postojeće ne menja). Ništa se ne briše ručno. Šta se menja: *Poručivanje* sada ima po dobavljaču blokove po lokacijama, svaki sa svojim dugmetom *Poruči*, zbir za poziv, meni „⋯“ po stavci (napomena, ispravka, premeštanje, zadržavanje) i filter lokacije; posle *Poruči* otvara se porudžbenica (čitanje, štampa, kopiranje, slanje mejlom dobavljaču). *Trebovanja* su po lokaciji i fazi, a završeno je sklopljeno. *Rokovi* se zovu *Rokovi trajanja*. Svaka stranica ima kratak opis. *Proizvodi* posle izmene vraćaju na filtriranu listu. CSS i JS imaju verziju u adresi, pa Ctrl+F5 više ne treba. Slanje mejlom radi preko postojećeg reda i crona; ako cron ne radi, porudžbenica stoji u redu.

## Ažuriranje 26: Prijem robe (bez migracije)
Otpremi izmenjene fajlove (zip sadrži sve od ažuriranja 25), migracija nije potrebna. *Prijem robe*: porudžbine po lokaciji, zatvorene kartice sa starošću i oznakom „kasni“, jedna stavka u jednom redu (napomena i rok trajanja u „⋯“), potvrda pre zatvaranja ostatka. Za nabavku (`purchase_order.manage`): *Nije stiglo, zatvori* na porudžbini i *Zatvori stare porudžbine* grupno; otkazuju stavke koje nisu stigle, uz razlog, i ne mogu se poništiti. Stare stavke „Naručeno“ u produkciji zatvaraš ti: prvo proveri na licu mesta šta je stvarno stiglo, pa tek onda grupno zatvaranje.

## Ažuriranje 27: Prijem robe, ko je tražio i zatvaranje stavke (bez migracije)
Otpremi izmenjene fajlove (zip sadrži sve od ažuriranja 25), migracija nije potrebna. Na *Prijemu robe* uz svaku stavku piše ko je tražio. Svako sa pravom prijema na lokaciji može da zatvori pojedinačnu stavku sa „Nije stiglo“ (razlog obavezan); ne može se poništiti, a istorija čuva ko je zatvorio.

## Ažuriranje 28: Grupe proizvoda, čuvanje više ne staje na starom duplikatu (bez migracije)
Otpremi izmenjene fajlove (zip sadrži sve od ažuriranja 25), migracija nije potrebna. Naziv grupe mora da bude jedinstven samo među aktivnim grupama, a neizmenjeni redovi se ne proveravaju. Isključena grupa više ne zauzima naziv.
