# Korisnici i pristup

[English](../en/USERS.md) · Status: **implementirano u kodu i testirano (probna MariaDB + HTTP provera); još nije potvrđeno u produkciji**

Model je preuzet iz NEBA (pristup zaposlenih): administrator pravi nalog sa **privremenom lozinkom**, osoba je mora promeniti pri prvoj prijavi, administrator je može resetovati, a nalozi se deaktiviraju, nikad ne brišu. Nova tabela nije potrebna (`users.must_change_password` i `users.phone` postoje od migracije 0002).

## Činjenice iz žive baze u trenutku prelaska (samo zbirni podaci)
- 4 uloge: `employee` (17 ljudi), `location_manager` (3), `procurement` (1), `org_admin` (1). Samo `org_admin` ima `users.manage`.
- 18 od 22 članstva ima opseg lokacija `all`, 4 imaju `assigned`.
- `organization_password_policies` nema nijedan red, pa minimalna dužina ovde nikad nije podešena.
- Svih 22 e-mail adresa je nepotvrđeno; 9 naloga se nikad nije prijavilo.

## Pravila
| Oznaka | Pravilo |
|---|---|
| U-01 | `/users*` traži `users.manage` (Super Admin uvek prolazi). |
| U-02 | E-mail je jedinstven među korisnicima, bez razlike u veličini slova. Izmena briše `email_verified_at`. |
| U-03 | Za pravljenje treba: ime, e-mail, jezik, bar jedna uloga i opseg: `all` lokacije ili `assigned` sa bar jednom aktivnom lokacijom. Telefon je opcion. |
| U-04 | Privremena lozinka ima 12 znakova bez sličnih (bez 0/O, 1/l/I). Administratoru se prikazuje jednom, a čuva se samo kao bcrypt heš. `must_change_password = 1`. |
| U-05 | Administrator opciono šalje pozivni e-mail na jeziku osobe. **Sadrži privremenu lozinku** (kao u NEBA); stavlja se u red i šalje ga cron. Rizik: lozinka u sandučetu; ublažava ga obavezna promena i U-06. |
| U-06 | Dok je `must_change_password = 1`, sve stranice osim *Promena lozinke* i *Odjava* preusmeravaju na *Promenu lozinke*. |
| U-07 | Nova lozinka: prati politiku organizacije koju admin podešava u *Podešavanja → Pravila lozinke* (najmanja dužina 4–64, podrazumevano 4; opciono veliko, malo slovo, cifra, simbol); mora se razlikovati od trenutne. Izmena važi tek za sledeću promenu lozinke. Postojeći heševi se ne diraju. |
| U-08 | Deaktivacija postavlja `users.is_active = 0` i status članstva na `inactive`; važi od sledećeg zahteva, jer se sesija proverava pri svakom zahtevu. Aktivacija to vraća. Ništa se ne briše. |
| U-09 | Ne možeš deaktivirati sebe ni menjati svoje uloge ili opseg (bez zaključavanja). |
| U-10 | Reset pravi novu privremenu lozinku sa `must_change_password = 1` i može poslati e-mail (U-05). |
| U-11 | Svako pravljenje, izmena, aktivacija, deaktivacija i reset upisuje `audit_logs` (ko, šta, pre/posle). Heševi i lozinke se tu nikad ne čuvaju. |
| U-12 | Sopstvena stranica *Moj nalog*: jezik, telefon i obaveštenja po događaju i kanalu. E-mail se isporučuje; Telegram i web push su prikazani kao *uskoro* i još se ne mogu uključiti. |

## Otvoreno
- Tok potvrde e-maila (svih 22 su nepotvrđeni): nije napravljen; pozivnica ne označava adresu kao potvrđenu.
- Više organizacija po korisniku: šema to dozvoljava, interfejs pretpostavlja jednu.
- Izbor nepalskog jezika (`ne`): dodaje se uz nepalsku lokalizaciju.
