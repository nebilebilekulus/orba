# Plan migracije: PROCURA → ORBA

[English](../en/MIGRATION-PLAN.md) · Status: **predloženo**. PROCURA produkciona baza je živa: tretira se kao izvor samo za čitanje.

1. **Svež dump** od vlasnika neposredno pre prelaska (phpMyAdmin izvoz). Nikad u git.
2. **Provera rezervne kopije:** dump čuva vlasnik; njegov SHA-256 upisuje se u izveštaj uvoza.
3. **Probni uvoz** u praznu ORBA bazu (`tools/import-procura.php --dry-run`): brojevi redova po tabeli, siroče ključevi, duplikati. Ništa ne upisuje.
4. **Poređenje:** broj u izvoru = broj u cilju za svaku tabelu; alat staje pri bilo kakvom neslaganju.
5. **Pravi uvoz** u praznu ORBA bazu. Id-jevi i heševi lozinki ostaju isti; niko ne mora ponovo da se registruje.
6. **Provera** na ekranu od vlasnika: lista korisnika, pretraga proizvoda, jedan dobavljač, otvorena trebovanja, jedan prijem.
7. **Prelazak**: korisnici dobijaju novu adresu; PROCURA ostaje samo za čitanje dok vlasnik ne odluči.

Nikad: `DROP`, `TRUNCATE`, `DELETE` nad PROCURA bazom; čišćenje preostalih redova; menjanje redova kataloga pri uvozu.
Promene posle dump-a (ljudi i dalje naručuju) rešavaju se drugim dump-om i ponovljivim uvozom (idempotentno po id-ju) neposredno pre prelaska.
