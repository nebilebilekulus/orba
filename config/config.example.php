<?php
// Copy to config/config.php on the server. Never commit config.php.
return [
    'db' => ['host' => 'localhost', 'name' => 'orba', 'user' => 'orba', 'pass' => 'CHANGE_ME'],
    'secret' => 'CHANGE_ME_long_random_string',
    // Optional: address used in e-mails to users (links to /login). Empty = taken from the request.
    'base_url' => '',
    'default_locale' => 'sr-Latn',
    'timezone' => 'Europe/Belgrade',
    // Bootstrap: these e-mails act as Super Admin until the super_admin role is assigned in the UI.
    // First install only: lets you open /system/migrations?token=... and /system/import while there are no users yet. Remove after import.
    'setup_token' => '',
    'super_admin_emails' => ['owner@example.com'],
    // Outgoing e-mail (cron sends the queue). secure: ssl (465) | tls (587) | none
    'smtp' => ['host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'pass' => '', 'from_email' => 'orba@example.com', 'from_name' => 'ORBA'],
];
