# Administracija proizvoda

[English](../en/PRODUCTS.md) · Status: **implementirano i testirano (testovi servisa, HTTP prolaz na probnoj bazi); nije provereno u produkciji.** Bez migracije: koriste se tabele iz PROCURE `products`, `product_categories`, `product_search_aliases`, `product_suppliers` kakve jesu.

Meni *Proizvodi* (dozvola `catalog.manage`). Stranice: `/products` (lista), `/products/new`, `/products/{id}` (izmena), `/categories` (grupe proizvoda).

## Pravila
| ID | Pravilo |
|---|---|
| PR-01 | Ništa se ne briše. Proizvod, grupa i veza sa dobavljačem se **deaktiviraju** (isključi se *Aktivan*); istorija, potrebe i narudžbine i dalje pokazuju na njih. Neaktivan proizvod nestaje iz brze pretrage i novih potreba. |
| PR-02 | Lista sa malom slikom uz proizvod (48 px, iste sličice kao u brzoj pretrazi): pretraga po nazivu, šifri, barkodu ili alias-u (bez obzira na dijakritike), filter po grupi (i „bez grupe“) i statusu (podrazumevano aktivni), 50 po strani. Prikazuje grupu, jedinicu i glavnog dobavljača (+ broj ostalih). |
| PR-03 | Proizvod: naziv (obavezan, najviše 190, jedinstven u organizaciji, bez obzira na velika/mala slova), grupa (opciono), osnovna jedinica (obavezna), šifra, barkod, veza, opis, aktivan. Čuvanje bez izmene ne upisuje ništa. |
| PR-04 | Alias-i: do 20 po proizvodu, jedan po redu, duplikati se spajaju posle normalizacije; brza pretraga (R-04) po njima nalazi proizvod. |
| PR-05 | Veze sa dobavljačima: dobavljač, jedinica poručivanja, broj osnovnih jedinica u jedinici poručivanja (> 0), šifra kod dobavljača. **Jedan glavni dobavljač po proizvodu** (onaj koji se predlaže pri poručivanju); izbor drugog skida staru oznaku; neaktivna veza ne može biti glavna. Veze se dodaju ili menjaju, nikad ne brišu; dobavljač druge organizacije se odbija. |
| PR-06 | Slika: JPEG, PNG ili WebP, ponovo kodirana kao JPEG (duža strana 800 px, uz ispravljenu orijentaciju), čuva se u `storage/product-images/`. Prethodni fajl ostaje na disku (može biti original iz PROCURE). Slika veća od limita hostinga daje jasnu poruku. |
| PR-07 | Grupe: naziv (jedinstven, najviše 120), opciona nadgrupa (bez ciklusa), aktivna. Nikad se ne brišu. |
| PR-08 | Svaka izmena ide u jednoj transakciji sa svojim redom u `audit_logs` (`product.create/update/aliases/links/image`, `category.create/update`; kod izmene samo promenjena polja, pre i posle). |
| PR-10 | **Poveži dobavljače** (`/products/link`, dugme na listi sa brojem nepovezanih proizvoda): filter (pretraga, grupa, „bez dobavljača“ ili „povezani sa X“), označi proizvode (označi sve), izaberi jednog dobavljača, sačuvaj. Nova veza koristi osnovnu jedinicu proizvoda i 1 komad u jedinici poručivanja; neaktivna veza se ponovo uključuje; dobavljač postaje glavni samo tamo gde proizvod nema aktivnog glavnog, osim ako je označeno *neka bude glavni*. Do 500 odjednom, jedna transakcija, jedan audit red. Ponavljanje ne šteti. |
| PR-09 | Sve je vezano za organizaciju: proizvod, grupa ili dobavljač druge organizacije je „nije pronađen“ / odbija se. |
| PR-11 | Okvirna cena (opciona, pozitivna, dve decimale) i oznaka „za dalju prodaju“ čuvaju se u `product_attributes`, uz audit red samo kad se vrednost promeni. |

## Još nije građeno
- Korišćenje oznake „za dalju prodaju“: dodatna potvrda pri prijemu (R-10) još nije građena.
- Masovni uvoz i spajanje duplikata proizvoda.
- Prevedeni nazivi se menjaju na postojećem ekranu prevoda.
