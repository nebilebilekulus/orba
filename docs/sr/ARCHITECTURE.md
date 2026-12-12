# ORBA arhitektura

**ORBA — Order · Receive · Balance · Audit** · [English](../en/ARCHITECTURE.md)

Status: **implementirano**; aplikacija radi na `orba.pantic.rs` (otpremio vlasnik, ažuriranja je potvrdio zaključno sa stranicom za povezivanje dobavljača). Telegram, web push i prelazak iz PROCURE **nisu građeni**.

## Okruženje (činjenice od vlasnika)
- cPanel deljeni hosting, PHP 8.5, MariaDB 10.11, bez SSH-a i terminala. Cilj: `orba.pantic.rs`.
- Jedan cPanel cron na 15 minuta je odobren (kao u NEBA-i).
- Migracije se primenjuju sa admin stranice, ne kroz phpMyAdmin (ADR-0003).

## Slojevi
```
public/        ulazna tačka, statički fajlovi
src/Core       podrška za router, konfiguracija, i18n, sesija, CSRF, prijava, baza
src/Infra      servisi nad PDO-om: trebovanja, poručivanje, prijem, odobravanja, metrike, administracija proizvoda i dobavljača, uloge, korisnici, red za mejlove, migrator, uvoz i poređenje sa PROCUROM
src/Http       kontroleri, forme
templates/     samo prikaz, tekst preko t()
lang/          sr-Latn (podrazumevano), en, ne (nepalski, mašinski nacrt); nijedan tekst interfejsa van lang/
database/migrations/   numerisan SQL, ne menja se posle objave
tools/         cron.php (red za mejlove), check-i18n.php, check-docs.php, import-procura.php
```

## Principi
1. **Baza je vrednost.** ORBA kreće od PROCURA šeme (ADR-0002), pa svaki korisnik, proizvod, dobavljač, veza i audit zapis prelaze sa istim id-jevima.
2. **Prenose se poslovna pravila, ne kod** (vidi `docs/DECISIONS.md`, `docs/CREDITS.md`).
3. Tenant opseg u svakom upitu; dozvole i opseg lokacija odvojeni od naziva radnog mesta.
4. Deaktivacija umesto brisanja (korisnici, lokacije, dobavljači, proizvodi).
5. Svaka promena statusa upisuje istoriju i audit u istoj transakciji.

## Interfejsi po ulozi
| Uloga | Interfejs | Uređaj |
|---|---|---|
| Super Admin (novo) | sve, korisnici, uloge, migracije, sistem | desktop |
| Admin | korisnici, lokacije, katalog, dobavljači | desktop |
| Nabavka | radna lista, poručivanje, prijem, dobavljači | prvo desktop |
| Menadžer lokacije | trebovanja svoje lokacije, prijem | mobilni + desktop |
| Zaposleni | pravi trebovanja, prati svoja | **prvo mobilni** |

## Ekrani i raspored
Jedan raspored za sve ekrane: na telefonu gornja traka sa fiokom menija (otvara se dugmetom, zatvara dodirom van fioke ili tasterom Escape), na desktopu stalni bočni meni. Meni je grupisan (Rad, Katalog, Administracija, Sistem) i prikazuje samo ono što dozvoljavaju dozvole korisnika; značke broje trebovanja koje čekaju poručivanje i korpe koje čekaju odobrenje. Tabele označene klasom `stack` na uskim ekranima postaju blok po redu (svaka vrednost nosi svoj naslov). Bez JavaScripta meni ostaje obična lista.

## Obaveštenja
Mejl preko sopstvenog SMTP klijenta i `mail_queue` (ADR-0004), implementirani događaji: odobrenje traženo / odlučeno (šalje `tools/cron.php`). Telegram preko **novog** ORBA bota (ne ličnog) je planiran i traži HTTPS i token; kasnije opciono web push. SMS/Viber su isključeni dok vlasnik ne odobri trošak (ADR-0004).
