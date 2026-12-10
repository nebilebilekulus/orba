# ORBA model podataka

[English](../en/DATA-MODEL.md) · Status: **predloženo**

## Osnova = PROCURA šema (migracije 0001–0019)
34 tabele (+ `schema_migrations`, u vlasništvu Migratora), CHAR(36) UUID ključevi, multi-tenant (`organization_id`). Grupe:
- Pristup: `users`, `organizations`, `memberships`, `roles`, `permissions`, `role_permissions`, `membership_roles`, `membership_permissions`, `membership_location_access`, `locations`, `login_attempts`, `organization_password_policies`.
- Katalog: `products`, `product_categories`, `product_search_aliases`, `units_of_measure`, `catalog_import_batches`, `catalog_import_rows`.
- Dobavljači: `suppliers`, `product_suppliers`, `supplier_import_batches`, `supplier_import_rows`.
- Potražnja: `requisitions` (zaglavlje: lokacija, podnosilac), `requisition_items` (stavke, svaka sa statusom), `requisition_status_history`, `requisition_quantity_adjustments`, `requisition_demand_locks`.
- Poručivanje i prijem: `purchase_orders`, `purchase_order_items`, `purchase_order_allocations`, `deliveries`, `delivery_items`, `delivery_allocations`.
- Sistem: `audit_logs`, `schema_migrations`.

## Dodaci (prve ORBA migracije, sve samo dodaju)
ORBA numeracija počinje od 0001 (osnova). `schema_migrations` vodi Migrator, pa popravka nije potrebna; PROCURA redovi te tabele se **ne** uvoze.

| Migracija | Promena |
|---|---|
| 0002 | `users.phone`, `users.email_change_*`, `users.must_change_password`, uloga `super_admin` + dozvole |
| 0003 | `notification_prefs` (korisnik, vrsta događaja, kanal, uključeno), `user_channels` (Telegram chat id, verified_at) |
| 0004 | `mail_queue` (jedinstven dedupe_key, pokušaji, last_error, status) |
| 0005 | Identitet dobavljača: jedinstven PIB po organizaciji gde je PIB upisan; `supplier_merges` (stari id → zadržani id, ko, kada) |

Nijedna kolona se ne briše ni preimenuje. Spajanje nikad ne briše stari red dobavljača: deaktivira se i preusmerava uz istoriju.

## Poznati problemi podataka iz produkcije (brojevi, ne sadržaj)
- 20 dobavljača bez PIB-a; 26 od 265 proizvoda povezano sa dobavljačem; 150 proizvoda bez kategorije; 9 korisnika se nikad nije prijavilo; 0 potvrđenih mejlova; 13 zaposlenih sa pristupom svim lokacijama.
- Ovo **rešava vlasnik/nabavka kroz interfejs uz izveštaj**, ne tihim skriptama.
