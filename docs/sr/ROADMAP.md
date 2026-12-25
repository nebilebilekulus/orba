# Plan razvoja (ROADMAP)

[English](../en/ROADMAP.md) · Ovo su **predlozi i planovi**, ne obećanja ni urađen posao. Redosled određuje vlasnik.

## Verzija 26: „Oko boga“, pregled nabavke (predloženo)
Jedan pregled sa kritičnim tačkama nabavke, podrazumevano vidljiv samo vlasniku; prava po ulozi se podešavaju. Pragovi se podešavaju; predlog: 24 h od trebovanja bez porudžbine, i rok isporuke dobavljača + 1 dan. Prikazuje: stavke koje predugo čekaju, stavke bez dobavljača, zadržane stavke sa razlogom i starošću, naručeno a nije primljeno posle očekivanog datuma, vreme od trebovanja do porudžbine po osobi i dobavljaču, primljeno manje od naručenog, otkazano, ispravljeno. Zavisi od toga da nabavka zaista evidentira porudžbine u ORBI (PO-04); bez toga meri se samo prijem.

## Interna otpremnica (predloženo, tek treba razraditi)
Posebna funkcija za slučaj PO-02: kad dobavljač isporuči sve na jednu lokaciju, interna otpremnica raspodeljuje robu ostalim lokacijama i zatvara njihove stavke. Rizik dok ne postoji: lokacije koje su tražile robu nemaju svoj prijem u ORBI, a njihove stavke ostaju „naručeno“ dok se ne zatvore ručno. Sadržaj i tok nisu razrađeni.

## Kasnije (predloženo)
- Obaveštenje podnosiocu trebovanja kad nabavka ispravi stavku.
- Viber i WhatsApp kao način slanja porudžbenice.
- Obaveštenja o rokovima trajanja (cron + mejl).
- Postepeno vizuelno osveženje (CSS promenljive, grupisan meni sa ikonama, brendiranje po klijentu).
- Pregled klijenata, instalater pri prvom pokretanju, 2FA, bezbednosna zaglavlja, zajedničko jezgro sa NEBOM.
