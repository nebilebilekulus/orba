# Roles and permissions

[Srpski](../sr/ROLES.md) · Status: **implemented and tested (scratch MariaDB + HTTP check); not yet verified in production**

An administrator creates roles and chooses their permissions; roles are then assigned to users on the *Users* page. No new table is needed: `roles`, `role_permissions`, `permissions` from the baseline schema are used.

## Facts from the live database at cut-over (aggregates only)
- 24 permissions (`permissions` is a shared table with no organisation), grouped by prefix: `audit`, `catalog`, `dashboard`, `delivery`, `financial`, `organization`, `purchase_order`, `reports`, `requisition`, `roles`, `supplier`, `users`.
- System roles: `employee` (6 permissions), `location_manager` (11), `procurement` (14), `org_admin` (20). Only `org_admin` holds `roles.manage`.
- Permissions are checked on every request (no caching), so a change takes effect at once.

## Rules
| ID | Rule |
|---|---|
| RL-01 | `/roles*` requires the `roles.manage` permission (Super Admin always passes). The *Roles* menu item is visible only to them. |
| RL-02 | New role: the name is required (at most 100 characters) and unique in the organisation, case-insensitively. The code is derived from the name (lower case, no diacritics, `_` for spaces; "Menadžment" becomes `menadzment`) and gets a `_2`, `_3` suffix if taken. The code does not change later. |
| RL-03 | No privilege escalation: anyone who is not a Super Admin can **grant and remove only permissions they hold themselves** (through a role or directly). The others are shown locked and stay as they are. |
| RL-04 | "Copy" opens the new-role form with the permissions already ticked as in the chosen role; nothing is saved until the administrator confirms. |
| RL-05 | Lock-out guard: the `org_admin` role always keeps `roles.manage` and `users.manage`, whatever is ticked. |
| RL-06 | Roles are **never deleted** (neither system nor custom). Name and permissions can change. Deactivating roles is not built (needs a column; open). |
| RL-07 | A change applies from the next request of every user holding the role. |
| RL-08 | Creating and editing write `audit_logs` (`role.create`, `role.update`: who, name and permission list before and after, IP, agent). |
| RL-09 | The role list shows the type (system/custom), the number of active users and the number of permissions. |
| RL-10 | Roles belong to an organisation; another organisation's role is neither visible nor editable (404). A permission is shown in the user's language (`perm.*`), and the database description is shown when there is no translation. |

| RL-11 | Catalogue by role (R-05, migration 0008): on *Roles → Role catalogue* a role can be marked **restricted** and linked to chosen products (grouped by product group, with a "whole group" tick). A user is restricted only if they hold at least one role and **all** their roles are restricted; then they see the union of the products linked to those roles. Any unrestricted role (or no role, or Super Admin) means the whole catalogue. A restricted role with no products sees nothing (the screen warns). |
| RL-12 | The restriction applies to quick search, to the server-side check when a need is sent (a hand-made request for another product is refused) and to the list *Needs*. It does not change the catalogue and does not apply to *Ordering* and *Receiving*, which are done by buyers and receivers. |
| RL-13 | Changing the mark or the links writes `audit_logs` (`role.catalog`: restricted yes/no and number of products before and after). |
| RL-14 | `pricing.manage` (prices, minimum stock, standard quantity, price-age settings use `organization.manage`) is created by migration 0011 and granted to roles that already have `purchase_order.manage` or `organization.manage`. A new role such as *management* gets it from the role screen. |

## Starter roles (migration 0005)
The migration creates three roles per organisation: `waiter` ("Konobar"), `desk` ("Desk") and `hygienist` ("Higijeničar"). They start with the permissions of `employee`, are not system roles and are **assigned to nobody**; users keep their current role until an administrator changes it. The migration does not touch existing data: a role with the same code stays as it is, and a role that already has permissions keeps them. Further roles (e.g. `management`) are created by the administrator on the *Roles* page.

## Open
- Deactivating roles (without deleting) and a reason why a role was retired.
- Nepali translation of permission names: admin screens stay in English when Nepali is chosen.
