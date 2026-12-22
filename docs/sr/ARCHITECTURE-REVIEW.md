# Pregled arhitekture za dalju prodaju i laku administraciju

[English](../en/ARCHITECTURE-REVIEW.md) · Status: **pregled izveden (samo čitanje koda), 22. 12. 2026; ništa u kodu nije menjano.** ORBA je pročitana na stanju posle ažuriranja 23. NEBA: pročitana je samo lokalna kopija od 10. 12. 2026. (commit `f2e995b`); pregled se ponavlja kad vlasnik otpremi poslednju verziju. Procene posla su **grube procene**, ne merenja.

## Polazne odluke vlasnika (22. 12. 2026)
Vlasnik sam hostuje aplikacije za klijente, očekuje manje od 10 klijenata u prvoj godini, zadržava punu kontrolu i skalira hosting prema potrebi. Be Well je klijent broj 1 obe aplikacije. Izgled se osvežava postupno, ne u prvoj sledećoj verziji.

## Predloženi model (predlog, nije odluka)
**Jedan kod, jedna baza po klijentu.** Aplikacija po domenu bira konfiguraciju i bazu klijenta. Jedno ažuriranje koda važi za sve, migracije se vrte po bazama, izolacija je jaka (greška u upitu ne može da pokaže podatke drugog klijenta), a backup, izvoz i brisanje po klijentu su jednostavni. `organization_id` ostaje za više objekata unutar jednog klijenta. Odluka se donosi posle ovog pregleda i posle izbora hostinga.

## Šta sam našao (činjenice iz koda)
- **Nova prazna instalacija ne može da se pokrene iz aplikacije.** Posle migracija nema organizacije ni korisnika, a jedini put do prvog korisnika bio je uvoz, koji je sada uklonjen. NEBA ima instalacioni ekran (`InstallController`: provera okruženja, migracije, organizacija, vlasnik, podrazumevani podaci) koji se može preneti.
- **Jedan korisnik, jedna organizacija.** Prijava uzima prvo aktivno članstvo (`ORDER BY created_at LIMIT 1`), a e-mail je jedinstven u celoj bazi; osoba ne može da radi u dve organizacije. U modelu „baza po klijentu“ to nije problem.
- **Super Admin je globalan:** e-mail iz `config.php` ili uloga `super_admin`; ekrani `/system/*` (migracije, probni e-mail) rade nad celom bazom. U zajedničkoj bazi to bi bio prodor izolacije; u modelu „baza po klijentu“ ostaje u okviru klijenta.
- **Izgled je ukucan:** „ORBA“ u `templates/layout/app.php` i `plain.php` (naslov, traka, bočni meni, boja `theme-color`), u `lang/*/app.php` (naziv, podnožje) i u temama e-poruka. Boje su delimično u CSS promenljivama (15 vrednosti u `:root`), ali još 61 heksadecimalna boja stoji direktno u pravilima.
- **Jedna konfiguracija:** `config/config.php` (baza, `secret`, SMTP). Nema pregleda domen → klijent. `tools/cron.php` obrađuje jednu konfiguraciju, a zaključavanje koristi jedan fajl u sistemskom privremenom direktorijumu (`orba-cron.lock`): dva klijenta na istom nalogu bi se međusobno blokirala.
- **Moduli:** nema uključivanja i isključivanja funkcija po klijentu; meni zavisi samo od dozvola.
- **Administracija klijenata:** Super Admin ima samo migracije i probni e-mail. Nema pregleda verzije, poslednjeg rada cron-a, reda e-pošte, niti izvoza i deaktivacije klijenta. Verzija aplikacije se nigde ne prikazuje.
- **Ažuriranje:** zip + ručno brisanje uklonjenih fajlova + migracije kroz ekran. Za 10 instalacija to je 10 ručnih postupaka i 10 mesta za grešku.
- **Bezbednost (postoji):** bcrypt, ograničenje pokušaja po e-mailu i IP adresi (HMAC otisci), CSRF, kolačić `httponly` + `samesite=Lax` + `secure` pod HTTPS, obnova sesije pri prijavi, odmah odjavljivanje deaktiviranog naloga. **Nedostaje:** potvrda e-pošte (svih 22 adresa na prelasku bilo je nepotvrđeno), dvostepena prijava, zaglavlja bezbednosti (CSP, `X-Content-Type-Options`, `Referrer-Policy`, HSTS), samostalno resetovanje lozinke e-poštom.
- **Testovi izolacije:** 14 od 20 testova ima drugu organizaciju, ali nema sistematskog skupa koji za svaku tabelu i ekran dokazuje da klijent A ne vidi klijenta B. U modelu „baza po klijentu“ taj rizik gotovo nestaje.
- **Pravno:** u ORBI nema `LICENSE` fajla; NEBA je u `composer.json` označena kao `proprietary`. `docs/CREDITS.md` navodi poreklo šeme baze (raniji sistem, razvijen uz ChatGPT). Vlasništvo nad kodom prema Be Well-u nije pisano potvrđeno (otvoren uslov pre prve prodaje; pitanje za vlasnika i pravnika, ne za mene).
- **Zajedničko jezgro NEBE i ORBE ne postoji:** iste imenovane klase (`Router`, `Session`, `Csrf`, `Config`, `I18n`, `Auth`, `View`) razlikuju se u 19–171 redova; različiti prostori imena (`Orba\` / `Neba\`), različit automatski učitavač (ORBA svoj, NEBA preko Composer-a, uz PHPUnit), različiti `Migrator`. NEBA ima tabelu `organizations` i kolonu `org_id` (lokacije, zaposleni, korisnici, podešavanja), dakle drugačije imenovanu od ORBINE `organization_id`; da li je izolacija po organizaciji svuda sprovedena, nisam proveravao.

## Lista nedostataka, procena i redosled
Procena: S = do 1 dan, M = 2–4 dana, L = 1–2 nedelje rada, uključujući testove i dokumentaciju, bez čekanja na vlasnika.

| # | Nedostatak | Procena | Zašto ovim redom |
|---|---|---|---|
| 1 | Pisani dogovor o vlasništvu koda sa Be Well-om; `LICENSE` | vlasnik / pravnik | Uslov pre prve prodaje; ne zavisi od koda |
| 2 | Prvo pokretanje prazne instalacije (organizacija, administrator, lokacije, uloge) | M | Bez njega nema drugog klijenta; NEBA već ima uzor |
| 3 | Izbor konfiguracije i baze po domenu; cron i migracije po svim klijentima | M | Temelj modela „baza po klijentu“; menja jezgro, pa ide rano |
| 4 | Promenljive za izgled (boje, razmaci) bez vidljive promene; zatim naziv, logo i boja akcenta po klijentu | M | Isti posao kao osvežavanje izgleda; mali rizik |
| 5 | Pregled klijenata za Super Admina: verzija, poslednji cron, red e-pošte, deaktivacija, izvoz | M | „Laka administracija“ |
| 6 | Zaglavlja bezbednosti, potvrda e-pošte, resetovanje lozinke e-poštom | M | Pre nego što klijent van Be Well-a dobije pristup |
| 7 | Moduli po klijentu (uključivanje funkcija) | S–M | Tek kad postoji drugi klijent sa drugačijim potrebama |
| 8 | Skripta za ažuriranje svih instalacija i prikaz verzije | M | Raste vrednost sa brojem klijenata |
| 9 | Dvostepena prijava | M–L | Po potrebi klijenta |
| 10 | Zajedničko jezgro NEBE i ORBE | L | Najskuplje i najmanje hitno; prvo uskladiti autoload i `Migrator`, jezgro spojiti pri isporuci |

Preduslov za tačke 3, 7 i 10 u NEBI: poslednja verzija koda koju vlasnik otprema.

## Otvorena pitanja
1. Hosting: ostaje li cPanel sa više poddomena, ili se prelazi na VPS pre drugog klijenta? Utiče na tačke 3 i 8.
2. Ugovor o obradi podataka i odgovornost za prekid rada (ZZPL): pitanje za pravnika.
3. Do kada Be Well ostaje jedini klijent: određuje koliko se tačka 2 i 3 odlažu.
