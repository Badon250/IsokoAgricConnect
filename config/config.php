<?php
// IsokoAgriconnect live settings. Keep this file private: it holds your database password.
// Replace only the values in CAPITALS: three for the database, one for email. Keep the quotation marks and commas.
return [
    'db_host' => 'localhost',
    'db_name' => 'PUT_DATABASE_NAME_HERE',      // full name, for example u123456789_isoko
    'db_user' => 'PUT_DATABASE_USERNAME_HERE',  // full username, for example u123456789_admin
    'db_pass' => 'PUT_DATABASE_PASSWORD_HERE',

    // Already set for your website. Do not change.
    'base_url' => 'https://isokoagriconnect.com',
    'upload_dir' => dirname(__DIR__) . '/uploads',
    'upload_url' => 'uploads',
    'session_name' => 'IAC_ADMIN',

    // Mailbox that sends the "Forgot your password?" emails.
    // Use a Google App Password (16 letters, no spaces), not your normal Gmail password.
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 465,
    'smtp_user' => 'isokoagriconnectltd@gmail.com',
    'smtp_pass' => 'PUT_GOOGLE_APP_PASSWORD_HERE',
];
