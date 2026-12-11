# Roles and permissions

[Srpski](../sr/ROLES.md) · Status: **implemented and tested (scratch MariaDB + HTTP check); not yet verified in production**

An administrator creates roles and chooses their permissions; roles are then assigned to users on the *Users* page. No new table is needed: `roles`, `role_permissions`, `permissions` from the PROCURA schema are used.

## Facts from the live PROCURA database (aggregates only)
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

## Starter roles (migration 0005)
The migration creates three roles per organisation: `waiter` ("Konobar"), `desk` ("Desk") and `hygienist` ("Higijeničar"). They start with the permissions of `employee`, are not system roles and are **assigned to nobody**; users keep their current role until an administrator changes it. The migration does not touch existing data: a role with the same code stays as it is, and a role that already has permissions keeps them. Further roles (e.g. `management`) are created by the administrator on the *Roles* page.

## Open
- Deactivating roles (without deleting) and a reason why a role was retired.
- The "restricted role" mark and the product–role link (catalogue visibility) come with requisitions (R-05).
- Nepali translation of permission names: admin screens stay in English when Nepali is chosen.
