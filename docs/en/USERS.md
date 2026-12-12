# Users and access

[Srpski](../sr/USERS.md) · Status: **implemented in code and tested (scratch MariaDB + HTTP smoke); not yet confirmed in production**

Model taken from NEBA (employee access): an administrator creates the account with a **temporary password**, the person must change it on first sign-in, the administrator can reset it, and accounts are deactivated, never deleted. No new table is needed (`users.must_change_password` and `users.phone` exist since migration 0002).

## Facts from the live PROCURA data (aggregates only)
- 4 roles: `employee` (17 people), `location_manager` (3), `procurement` (1), `org_admin` (1). Only `org_admin` holds `users.manage`.
- 18 of 22 memberships have location scope `all`, 4 have `assigned`.
- `organization_password_policies` has no row, so the PROCURA minimum length was never configured here.
- All 22 e-mail addresses are unverified; 9 accounts never signed in.

## Rules
| Id | Rule |
|---|---|
| U-01 | `/users*` needs `users.manage` (Super Admin always passes). |
| U-02 | E-mail is unique among users, case-insensitive. Changing it clears `email_verified_at`. |
| U-03 | Create needs: name, e-mail, language, at least one role, and a scope: `all` locations or `assigned` with at least one active location. Phone is optional. |
| U-04 | The temporary password has 12 characters without look-alike ones (no 0/O, 1/l/I). It is shown once to the administrator and stored only as a bcrypt hash. `must_change_password = 1`. |
| U-05 | Optionally the administrator sends an invitation e-mail in the person's language. **It contains the temporary password** (same as NEBA); it is queued and sent by the cron job. Risk: a password in a mailbox; mitigated by the forced change and by U-06. |
| U-06 | While `must_change_password = 1` every page except *Change password* and *Sign out* redirects to *Change password*. |
| U-07 | New password: follows the organisation policy, set by the admin under *Settings → Password rules* (minimum length 4–64, default 4; optionally upper, lower, digit, symbol); must differ from the current one. A change applies to the next password change only. Existing hashes are untouched. |
| U-08 | Deactivate sets `users.is_active = 0` and the membership status to `inactive`; it takes effect on the next request, because the session is re-checked on every request. Activate reverses it. Nothing is deleted. |
| U-09 | You cannot deactivate yourself or change your own roles or scope (no lock-out). |
| U-10 | Reset creates a new temporary password with `must_change_password = 1` and may send the e-mail (U-05). |
| U-11 | Every create, update, activate, deactivate and reset writes `audit_logs` (actor, entity, before/after). Hashes and passwords are never stored there. |
| U-12 | Own page *My account*: language, phone, and notifications per event and channel. E-mail is delivered; Telegram and web push are shown as *soon* and cannot be switched on yet. |

## Open
- E-mail verification flow (all 22 are unverified): not built; the invitation does not mark the address as verified.
- Several organizations per user: the schema allows it, the UI assumes one.
- Nepali (`ne`) language choice: added with the Nepali localization.
