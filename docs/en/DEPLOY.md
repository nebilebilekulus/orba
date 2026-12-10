# First install on orba.pantic.rs

[Srpski](../sr/DEPLOY.md) · Status: **proposed, not yet performed on the server**

1. cPanel: create the subdomain `orba.pantic.rs` (document root = the `public` folder), an empty MariaDB database and a user with all privileges on it. Select PHP 8.5 in MultiPHP and click Apply.
2. Upload the package (all folders next to `public/`). Copy `config/config.example.php` to `config/config.php` and fill in database, `secret` (long random), `smtp`, `super_admin_emails` (your e-mail) and `setup_token` (20+ random characters). Never send these values in chat.
3. Open `https://orba.pantic.rs/system/migrations?token=<setup_token>` → tick the backup box → *Apply migrations*.
4. Upload the PROCURA dump to `storage/import/` (File Manager). Open `/system/import?token=<setup_token>` → preview → compare counts → type `UVOZ`.
5. Sign in with your existing PROCURA account. Remove `setup_token` from `config.php`.
6. Sign in → *System → Test e-mail* → *Send test e-mail*. It sends to your own address using the `smtp` block of `config.php` and shows the exact error if it fails (e.g. a certificate that does not match the `host` name).
7. cPanel → Cron Jobs: every 15 minutes `php <path>/tools/cron.php` (use the path cPanel shows; do not guess it). cPanel may run the CGI PHP binary: the script accepts both CLI and CGI and writes `php=<version>/<sapi>` into each log line, so `storage/cron.log` also shows which PHP runs.

The token only works while the `users` table is empty or missing, so it stops working by itself after the import.

## Update 2: users and account (no migration)
Upload the changed files over the same paths (File Manager → Upload → Extract). No new migration and no change to `config.php` is required; optional `'base_url' => 'https://orba.pantic.rs'` sets the link in invitation e-mails (otherwise it is taken from the address used by the administrator). New pages: *Users* (list, create, edit, reset, deactivate) and *My account* (language, phone, notifications, password). See `docs/en/USERS.md`.
