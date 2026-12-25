# Administracija proizvoda

[English](../en/PRODUCTS.md) · Status: **implementirano i testirano (testovi servisa, HTTP prolaz na probnoj bazi); nije provereno u produkciji.** Bez migracije: koriste se tabele osnovne šeme `products`, `product_categories`, `product_search_aliases`, `product_suppliers` kakve jesu.

Meni *Proizvodi* (dozvola `catalog.manage`). Stranice: `/products` (lista), `/products/new`, `/products/{id}` (izmena), `/categories` (grupe proizvoda).

## Pravila
| ID | Pravilo |
|---|---|
| PR-01 | Ništa se ne briše. Proizvod, grupa i veza sa dobavljačem se **deaktiviraju** (isključi se *Aktivan*); istorija, trebovanja i narudžbine i dalje pokazuju na njih. Neaktivan proizvod nestaje iz brze pretrage i novih trebovanja. |
| PR-02 | Lista sa malom slikom uz proizvod (48 px, iste sličice kao u brzoj pretrazi): pretraga po nazivu, šifri, barkodu ili alias-u (bez obzira na dijakritike), filter po grupi (i „bez grupe“) i statusu (podrazumevano aktivni), 50 po strani. Prikazuje grupu, jedinicu i glavnog dobavljača (+ broj ostalih). |
| PR-03 | Proizvod: naziv (obavezan, najviše 190, jedinstven u organizaciji, bez obzira na velika/mala slova), grupa (opciono), osnovna jedinica (obavezna), šifra, barkod, veza, opis, aktivan. Čuvanje bez izmene ne upisuje ništa. |
| PR-04 | Alias-i: do 20 po proizvodu, jedan po redu, duplikati se spajaju posle normalizacije; brza pretraga (R-04) po njima nalazi proizvod. |
| PR-05 | Veze sa dobavljačima: dobavljač, jedinica poručivanja, broj osnovnih jedinica u jedinici poručivanja (> 0), šifra kod dobavljača. **Jedan glavni dobavljač po proizvodu** (onaj koji se predlaže pri poručivanju); izbor drugog skida staru oznaku; neaktivna veza ne može biti glavna. Veze se dodaju ili menjaju, nikad ne brišu; dobavljač druge organizacije se odbija. |
| PR-06 | Slika: JPEG, PNG ili WebP, ponovo kodirana kao JPEG (duža strana 800 px, uz ispravljenu orijentaciju), čuva se u `storage/product-images/`. Prethodni fajl ostaje na disku (može biti original). Slika veća od limita hostinga daje jasnu poruku. |
| PR-07 | Grupe: naziv (najviše 120; jedinstven među **aktivnim** grupama, bez obzira na velika/mala slova — isključena grupa ne zauzima naziv), opciona nadgrupa (bez ciklusa), aktivna. Nikad se ne brišu. Naziv se proverava samo pri izradi, promeni naziva i ponovnom uključivanju; red koji nije menjan se ne proverava, pa stari duplikat ne blokira čuvanje ostalih redova. |
| PR-08 | Svaka izmena ide u jednoj transakciji sa svojim redom u `audit_logs` (`product.create/update/aliases/links/image`, `category.create/update`; kod izmene samo promenjena polja, pre i posle). |
| PR-10 | **Poveži dobavljače** (`/products/link`, dugme na listi sa brojem nepovezanih proizvoda): filter (pretraga, grupa, „bez dobavljača“ ili „povezani sa X“), označi proizvode (označi sve), izaberi jednog dobavljača, sačuvaj. Nova veza koristi osnovnu jedinicu proizvoda i 1 komad u jedinici poručivanja; neaktivna veza se ponovo uključuje; dobavljač postaje glavni samo tamo gde proizvod nema aktivnog glavnog, osim ako je označeno *neka bude glavni*. Do 500 odjednom, jedna transakcija, jedan audit red. Ponavljanje ne šteti. |
| PR-09 | Sve je vezano za organizaciju: proizvod, grupa ili dobavljač druge organizacije je „nije pronađen“ / odbija se. |
| PR-11 | Okvirna cena (opciona, pozitivna, dve decimale) i oznaka „za dalju prodaju“ čuvaju se u `product_attributes`, uz audit red samo kad se vrednost promeni. |
| PR-12 | Podaci za nabavku (dozvola `pricing.manage`, migracija 0011 je daje svakoj ulozi koja upravlja porudžbinama ili organizacijom; ostali ih ne vide i ne menjaju): **cena** sa datumom poslednjeg unosa i istorijom koja se samo dopunjuje (`product_price_history`; ponovni unos iste cene je potvrda i osvežava datum); **minimalna zaliha** i **standardna količina za poručivanje** (obe opcione, orijentir za nabavku, ne stanje magacina). Cena ima sopstveni obrazac, odvojen od ostatka proizvoda. Da bi otvorio stranicu proizvoda, korisnik mora imati i `catalog.manage`. |
| PR-13 | Starost cene: narandžasto posle 2 meseca, crveno posle 3 (podrazumevano), po organizaciji u *Podešavanja → Starost cene*: svaki prag se može isključiti ili zadati u danima ili mesecima. Vidi se na proizvodu i u listi proizvoda; proizvod bez cene piše „nema cene“. Starost se računa po satu baze. |

## Još nije građeno
- Masovni uvoz i spajanje duplikata proizvoda.
- Prevedeni nazivi se menjaju na postojećem ekranu prevoda.
