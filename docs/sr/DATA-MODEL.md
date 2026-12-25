# ORBA model podataka

[English](../en/DATA-MODEL.md) · Status: **implementirano** (migracije 0001–0011 u repozitorijumu; 0001–0007 su primenjene u vlasnikovoj produkcijskoj bazi, ostale on primenjuje uz svako ažuriranje)

## Osnovna šema (migracija 0001, `0001_baseline_procura.sql` — istorijsko ime fajla)
34 tabele (+ `schema_migrations`, u vlasništvu Migratora), CHAR(36) UUID ključevi, multi-tenant (`organization_id`). Grupe:
- Pristup: `users`, `organizations`, `memberships`, `roles`, `permissions`, `role_permissions`, `membership_roles`, `membership_permissions`, `membership_location_access`, `locations`, `login_attempts`, `organization_password_policies`.
- Katalog: `products`, `product_categories`, `product_search_aliases`, `units_of_measure`, `catalog_import_batches`, `catalog_import_rows`.
- Dobavljači: `suppliers`, `product_suppliers`, `supplier_import_batches`, `supplier_import_rows`.
- Potražnja: `requisitions` (zaglavlje: lokacija, podnosilac), `requisition_items` (stavke, svaka sa statusom), `requisition_status_history`, `requisition_quantity_adjustments`, `requisition_demand_locks`.
- Poručivanje i prijem: `purchase_orders`, `purchase_order_items`, `purchase_order_allocations`, `deliveries`, `delivery_items`, `delivery_allocations`.
- Sistem: `audit_logs`, `schema_migrations`.

## Dodaci (prve ORBA migracije, sve samo dodaju)
ORBA numeracija počinje od 0001 (osnova). `schema_migrations` vodi Migrator, pa popravka nije potrebna; redovi ranijeg sistema nisu deo nje.

| Migracija | Promena |
|---|---|
| 0002 | `users.phone`, `users.must_change_password` — **implementirano**
| 0003 | `notification_prefs`, `user_channels`, `mail_queue` — **implementirano**
| 0004 | `translations` (prevedeni nazivi proizvoda, kategorija, jedinica; docs/sr/I18N.md) — **implementirano**
| 0005 | Početne uloge `waiter` (Konobar), `desk` (Desk), `hygienist` (Higijeničar) po organizaciji, sa dozvolama uloge `employee`; ne dodeljuju se nikome — **implementirano**
| 0006 | Jezgro trebovanja: `requisition_items.requested_quantity` može biti prazna (jednostavan unos); `suppliers.fulfilment_mode` (`delivery` podrazumevano / `pickup`); tabela `requisition_modes` (režim unosa po organizaciji / lokaciji / ulozi); indeks na `requisition_items (organization_id, status)` — **implementirano, testirano na probnoj bazi, nije primenjeno u produkciji**
| 0007 | `supplier_merges` (naziv spojenog, zadržani id, šta je preneto, ko, kada) — **implementirano, testirano na probnoj bazi, nije primenjeno u produkciji**. Jedinstven PIB po organizaciji proverava aplikacija (bez indeksa: postojeći podaci u produkciji nisu proveravani).
| 0008 | `roles.restricts_catalog` (0/1, podrazumevano 0) i tabela `product_roles` (uloga–proizvod) za katalog po ulozi (R-05) — **implementirano, testirano na probnoj bazi, nije primenjeno u produkciji**. Postojeće uloge ostaju neograničene.
| 0009 | `delivery_photos` (fotografije otpremnice) i `receiving_settings` (pravilo fotografije po organizaciji/lokaciji) — **implementirano, testirano na probnoj bazi, nije primenjeno u produkciji**. Fajlovi su u `storage/delivery-photos/`, ne u bazi.
| 0010 | `product_attributes` (okvirna cena, oznaka „za dalju prodaju“ po proizvodu; `products` ostaje netaknuta) i `approval_rules` (jedno pravilo po organizaciji: prekidač, opcioni prag, odobravalac osoba ili uloga) — **implementirano, testirano na probnoj bazi, nije primenjeno u produkciji**.
| 0011 | `product_attributes` dobija `minimum_stock`, `standard_quantity`, `price_entered_at`; nove `product_price_history` (samo dodavanje), `price_age_settings`; `requisition_items.stock_level` (`low` / `out`); dozvola `pricing.manage` data ulogama koje već upravljaju porudžbinama ili organizacijom. |
| 0012 | `suppliers` dobija neobavezna polja za naručivanje: `order_days` (dani, ISO 1–7), `order_cutoff` (najkasniji sat), `lead_days_min` / `lead_days_max`, `min_order_value`, `order_channel`; samo dodavanje kolona — **implementirano, testirano na probnoj bazi, nije primenjeno u produkciji**
| 0013 | `product_attributes` dobija `has_expiry` i `expiry_warn_days`; nove tabele `stock_batches` (serije po proizvodu i lokaciji, sa rokom) i `stock_batch_events` (dnevnik koji se samo dopunjava); samo dodavanje — **implementirano, testirano na probnoj bazi, nije primenjeno u produkciji** |
| 0014 | nova tabela `requisition_item_notes` (napomene nabavke uz stavke trebovanja, samo dopunjavanje); samo dodavanje — **implementirano, testirano na probnoj bazi, nije primenjeno u produkciji** |
| 0015 | `purchase_orders` dobija `location_id`, `delivery_location_id`, `channel`, `emailed_at`, `emailed_to` i indeks; stare porudžbine ostaju sa NULL; samo dodavanje kolona — **implementirano, testirano na probnoj bazi, nije primenjeno u produkciji** |

Nijedna kolona se ne briše ni preimenuje. Spajanje nikad ne briše stari red dobavljača: deaktivira se i preusmerava uz istoriju.

## Poznati problemi podataka iz produkcije (brojevi, ne sadržaj)
- 20 dobavljača bez PIB-a; 26 od 265 proizvoda povezano sa dobavljačem; 150 proizvoda bez kategorije; 9 korisnika se nikad nije prijavilo; 0 potvrđenih mejlova; 13 zaposlenih sa pristupom svim lokacijama.
- Ovo **rešava vlasnik/nabavka kroz interfejs uz izveštaj**, ne tihim skriptama.
