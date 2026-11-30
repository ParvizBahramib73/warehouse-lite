<?php
declare(strict_types=1);

// Copy to a private directory OUTSIDE every public document root. Never fill this
// tracked example with secrets. ANBAR_CONFIG_FILE points to the private copy.
// ANBAR_PUBLIC_ROOTS must be a JSON array of ALL account document roots.
return [
    'environment' => 'test',
    // Enable web identity only with a separately granted identity account.
    'origin' => null,
    'identity_database' => null,
    // Generate a 32-byte random key in the private environment and encode as hex.
    'mail_key_hex' => null,
    // Private SMTP keys: host, port (int), tls (starttls or implicit), username, password, from.
    'smtp' => null,
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'anbar_synthetic_test',
        'user' => 'anbar_test',
        'password' => '',
    ],
];
