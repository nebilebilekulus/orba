# Porudžbenice

[English](../en/PURCHASE-ORDERS.md) · Status: **implementirano i testirano (testovi servisa, HTTP prolaz na probnoj bazi, snimci ekrana u širini telefona i računara); nije primenjeno u produkciji** (traži migraciju 0015).

Cilj: svaka porudžbenica je jedan dokument za jednog dobavljača i jednu lokaciju (svaka lokacija ima svoj račun i svoje mesto isporuke), koji nabavka može da pročita preko telefona, odštampa, kopira ili pošalje mejlom.

| Pravilo | Tekst |
|---|---|
| PO-01 | *Poruči* pravi porudžbenicu za **jednu lokaciju** dobavljača. Na stranici *Poručivanje* svaka lokacija ima svoje dugme; nema dugmeta „Poruči sve“. Ako se jednim pozivom pošalju stavke više lokacija (stari obrazac), nastaje po jedna porudžbenica po lokaciji. Sve u jednoj transakciji. |
| PO-02 | Izuzetak: *Isporuka svega na jednu lokaciju* (retko, kad dobavljač tog dana vozi sve na jedno mesto). Nastaje jedna porudžbenica na izabranu lokaciju sa stavkama svih lokacija; u dokumentu je ispisana raspodela po lokacijama. Raspodelu na lokacije rade interne otpremnice van ORBE (funkcija u planu, vidi ROADMAP). Dok se ne zatvori ručno, stavke ostalih lokacija ostaju „naručeno“. |
| PO-03 | Način poručivanja (telefon, e-mail, lično) bira se na kartici dobavljača, podrazumevano po podatku o dobavljaču, i upisuje se na porudžbenicu. Viber i WhatsApp su u modelu, ali ih interfejs još ne nudi. |
| PO-04 | Pritisak na *Poruči* je **evidencija da je poručeno**. Nabavka koja poručuje telefonom ili lično to ipak pritiska u ORBI; to je dogovoreno pravilo, jer se samo tako meri vreme od trebovanja do porudžbine. |
| PO-05 | Porudžbenica je dokument: broj, datum, ko poručuje i lokacija, mesto isporuke, stavke sa količinom i jedinicom, kontakt. Isti tekst se prikazuje, kopira, štampa, deli sa telefona i šalje mejlom. Vide je samo oni sa `purchase_order.manage`, i to samo za svoje lokacije. |
| PO-06 | Slanje mejlom: dugme je ponuđeno samo ako dobavljač ima ispravnu adresu e-pošte. Poruka ide u postojeći red za slanje i šalje je cron (`tools/cron.php`), ne web zahtev, pa ne stiže odmah. ORBA upisuje kada je i na koju adresu stavljena u red. To je dokaz da je stavljena u red, ne da je stigla. Odgovor dobavljača ide na adresu pošiljaoca podešenu u SMTP postavkama, a ne na adresu osobe iz nabavke. |
| PO-07 | Porudžbenice pre ažuriranja 25 nemaju lokaciju i način; ostaju kakve jesu i mogu da sadrže više lokacija. |
| PO-08 | *Prijem robe* je podeljen po lokaciji prijema. Porudžbina je zatvorena kartica (dobavljač, broj, datum, broj stavki, starost); kasni ako je starija od najdužeg roka isporuke dobavljača (7 dana ako rok nije upisan). Za porudžbine od ažuriranja 25 lokacija prijema je poznata i ne bira se (kod „isporuka svega na jednu lokaciju“ to je lokacija isporuke); izbor ostaje samo za starije porudžbine. |
| PO-09 | Jedna stavka je jedan red: naziv, naručeno, polje *stiglo*. Napomena i rok trajanja su u meniju „⋯“; unos količine koja odstupa od preostale sam otvara napomenu (obavezna je kod odstupanja). Ostatak se zatvara tek posle potvrde. |
| PO-10 | *Nije stiglo, zatvori* (samo `purchase_order.manage`): zatvara porudžbinu sa obaveznim razlogom. Stavke koje ništa nisu primile postaju otkazane (razlog `short_delivery` u istoriji), ono što je stiglo ostaje primljeno; nastaje prijem sa nultim količinama, ništa se ne briše. Isto grupno za sve porudžbine starije od izabranog broja dana (7/14/30/60), samo u lokacijama onoga ko zatvara. Ne može se poništiti. |
| PO-11 | Uz svaku stavku na *Prijemu robe* piše **ko je tražio i kada** (svi koji su tražili tu stavku), da se zna koga zvati. |
| PO-12 | **Svako ko može da prima robu na lokaciji** zatvara pojedinačnu stavku dugmetom *Zatvori stavku* (obavezan razlog), jer jedna smena naručuje a druga prima. Potrebe te stavke koje ništa nisu primile postaju otkazane, ono što je stiglo ostaje primljeno. Istorija beleži ko je zatvorio, kada i zašto. Kad nijedna stavka više ništa ne duguje, porudžbina se sama zatvara. Zatvaranje cele porudžbine i grupno zatvaranje starih ostaju samo za `purchase_order.manage`. Ne može se poništiti. |

Ograničenje: ORBA ne proverava minimalnu vrednost porudžbine dobavljača; ona je samo podsetnik u zaglavlju kartice.
