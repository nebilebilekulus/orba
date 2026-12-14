# Plan migracije: PROCURA → ORBA

[English](../en/MIGRATION-PLAN.md) · Status: **probano, nije izvedeno**. PROCURA produkciona baza je živa: tretira se kao izvor samo za čitanje.

1. **Svež dump** od vlasnika neposredno pre prelaska (phpMyAdmin izvoz). Nikad u git.
2. **Provera rezervne kopije:** dump čuva vlasnik; njegov SHA-256 upisuje se u izveštaj uvoza.
3. **Probni uvoz** u praznu ORBA bazu (`tools/import-procura.php --dry-run`): brojevi redova po tabeli, siroče ključevi, duplikati. Ništa ne upisuje.
4. **Poređenje:** broj u izvoru = broj u cilju za svaku tabelu; alat staje pri bilo kakvom neslaganju.
5. **Pravi uvoz** u praznu ORBA bazu. Id-jevi i heševi lozinki ostaju isti; niko ne mora ponovo da se registruje.
6. **Provera** na ekranu od vlasnika: lista korisnika, pretraga proizvoda, jedan dobavljač, otvorena trebovanja, jedan prijem.
7. **Prelazak**: korisnici dobijaju novu adresu; PROCURA ostaje samo za čitanje dok vlasnik ne odluči.

Nikad: `DROP`, `TRUNCATE`, `DELETE` nad PROCURA bazom; čišćenje preostalih redova; menjanje redova kataloga pri uvozu.
Promene posle dump-a (ljudi i dalje naručuju) rešavaju se drugim dump-om i ponovljivim uvozom (idempotentno po id-ju) neposredno pre prelaska.

## Alat
`php tools/import-procura.php DUMP.sql` radi probno pokretanje (ništa ne upisuje). `--run` uvozi u **praznu** ORBA bazu u jednoj transakciji, poredi broj redova po tabeli sa dump-om, proverava svaki strani ključ i poništava sve pri bilo kom neslaganju. `schema_migrations` se nikad ne uzima iz dump-a. Status: **implementirano i testirano** na izmišljenim primerima i lokalno na produkcionom dump-u od 10.12.2026 01:25 (svih 31 tabela sa podacima se poklopilo, 0 siročadi). Još nije pokrenuto na pravom ORBA serveru.

## Pravila prelaska (potvrdio vlasnik, 12. 12. 2026)
Oslanjaju se na ekran poređenja (*Sistem → Poređenje sa PROCUROM*, ne upisuje ništa). Trebovanja, porudžbine, prijemi i istorija statusa dolaze iz PROCURE (spojeni dobavljač se preusmerava na zadržanog). Audit log i pokušaji prijave se objedinjuju po sadržaju, sa novim id-jevima (tri id-a pokušaja prijave se sudaraju sa različitim sadržajem). Dobavljači, uloge, dodele uloga, podešavanja i prevodi ostaju kako su u ORBA-i. Korisnici ostaju kao u ORBA-i; iz PROCURE se uzima samo kasniji `last_login_at`. PROCURA se te noći zamrzava (samo čitanje), uzima se svež dump i posle toga je ORBA glavna; PROCURA ostaje arhiva samo za čitanje. **Izvršni korak nije građen**: traži pravi dump i prvi prolaz u probnom režimu bez upisa, pa izričitu saglasnost vlasnika.

**Dopuna (vlasnik, 12. 12. 2026, popodne) — obim uvoza je sužen:** iz PROCURE se uvozi samo **ceo lanac aktivnih trebovanja** (trebovanja u statusima zatraženo / čeka odobrenje / naručeno / delimično isporučeno, zajedno sa svojim porudžbinama, stavkama porudžbina, raspodelama, prijemima i istorijom statusa). Ništa više: završena i otkazana trebovanja, audit log, pokušaji prijave i `last_login_at` se ne uvoze; sve ostalo ostaje onako kako je u ORBA-i, a PROCURA ostaje arhiva samo za čitanje. Ovo zamenjuje raniju stavku „trebovanja, porudžbine, prijemi i istorija statusa dolaze iz PROCURE“ i stavku o objedinjavanju audit loga i pokušaja prijave. Beleška za dump: pre uvoza proveriti da svaki proizvod, dobavljač, korisnik i objekat na koje aktivni lanac upućuje postoji u ORBA-i (spojeni dobavljač se preusmerava na zadržanog); šta ne postoji ide u izveštaj, ne u tihi uvoz. Status: **odluka; izvršni korak je implementiran** (vidi ispod).

**Izvršni korak (14. 12. 2026): implementirano i testirano, nije izvedeno na pravoj ORBI.** `ProcuraActiveChain` (*Sistem → Uvoz iz PROCURE*, `tools/import-procura-active.php`):
1. **Probni prolaz** učitava dump u privremene tabele (u ORBA tabele se ne upisuje ništa) i bira lanac: sve stavke u statusima zatraženo / čeka odobrenje / naručeno / delimično isporučeno, zatim sve vezano za njih dok se ništa novo ne doda (ostale stavke istog trebovanja, cela porudžbina i njeni prijemi, ostala trebovanja koja ta porudžbina opslužuje). Izveštaj posebno pokazuje koliko je dodato samo zbog veze.
2. Proizvodi, jedinice, objekti, osobe i dobavljači na koje lanac upućuje **moraju da postoje u ORBI**; ono što nedostaje navodi se sa nazivom iz dump-a i uvoz ne ide. Spojeni dobavljač se prebacuje na zadržanog. Veza proizvod–dobavljač na stavci porudžbine koje u ORBI nema ostaje prazna (stavka se zadržava).
3. Blokira i: broj trebovanja ili porudžbine koji ORBA već koristi za drugi red, i otvoreno trebovanje u ORBI za isti proizvod i objekat.
4. **Uvoz** ponavlja probni prolaz pa u jednoj transakciji upisuje samo nove redove (redovi čiji id već postoji ostaju netaknuti, pa ponovljen uvoz ne duplira), proverava brojeve, dopunjava brave duplih trebovanja i upisuje jedan audit red (`import.procura_active`) sa SHA-256 dump-a. Ništa se ne menja ni ne briše. Potvrda: rezervna kopija + reč UVOZ.
5. **Brisanje probnih trebovanja u ORBI** (odluka vlasnika 14. 12. 2026: sve što je u ORBI uneto su probni podaci, brisanje je zauvek): `NeedsReset` briše sva trebovanja i lanac (porudžbine, prijeme, fotografije otpremnica, brave), ne dira proizvode, dobavljače, veze, ljude i podešavanja, i upisuje audit red `needs.reset` sa brojevima. Potvrda: backup + reč OBRISI. Posle izvršenog uvoza odbija da radi.
Ekran *Poređenje sa PROCUROM* ostaje kao dijagnostika i nije deo prelaska. Isprobano na dump-u od 10. 12.: od 10 stavki 9 ulazi u lanac, bez problema. Preostalo za vlasnika: svež dump, probni prolaz na pravoj ORBI i izričito „idemo“.
