# ORBA arhitektura

**ORBA — Order · Receive · Balance · Audit** · [English](../en/ARCHITECTURE.md)

Status: **predloženo**. Ništa ovde još nije implementirano ni isporučeno.

## Okruženje (činjenice od vlasnika)
- cPanel deljeni hosting, PHP 8.5, MariaDB 10.11, bez SSH-a i terminala. Cilj: `orba.pantic.rs`.
- Jedan cPanel cron na 15 minuta je odobren (kao u NEBA-i).
- Migracije se primenjuju sa admin stranice, ne kroz phpMyAdmin (ADR-0003).

## Slojevi
```
public/        ulazna tačka, statički fajlovi
src/Core       router, konfiguracija, i18n, sesija, CSRF, baza
src/Domain     pravila bez baze i HTTP-a (trebovanje, poručivanje, prijem)
src/Infra      PDO repozitorijumi, migracije, mejl, Telegram, uvoz
src/Http       kontroleri, forme
templates/     samo prikaz, tekst preko t()
lang/          sr-Latn, en (nijedan tekst interfejsa van lang/)
database/migrations/   numerisan SQL, ne menja se posle objave
tools/         cron.php, check-i18n.php, check-docs.php, alati za uvoz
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

## Obaveštenja
Mejl preko sopstvenog SMTP klijenta i `mail_queue` (ADR-0004), Telegram preko **novog** ORBA bota (ne ličnog), kasnije opciono web push. SMS/Viber su isključeni dok vlasnik ne odobri trošak (ADR-0004).
