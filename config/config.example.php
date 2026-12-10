<?php
// Copy to config/config.php on the server. Never commit config.php.
return [
    'db' => ['host' => 'localhost', 'name' => 'orba', 'user' => 'orba', 'pass' => 'CHANGE_ME'],
    'secret' => 'CHANGE_ME_long_random_string',
    'default_locale' => 'sr-Latn',
    'timezone' => 'Europe/Belgrade',
    // Bootstrap: these e-mails act as Super Admin until the super_admin role is assigned in the UI.
    'super_admin_emails' => ['owner@example.com'],
    // Outgoing e-mail (cron sends the queue). secure: ssl (465) | tls (587) | none
    'smtp' => ['host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'pass' => '', 'from_email' => 'orba@example.com', 'from_name' => 'ORBA'],
];
