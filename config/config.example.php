<?php
// Example settings. This file holds no real passwords and is safe on GitHub. Do not fill it in here: copy it first.
//
// On Hostinger: copy it to isoko-private/config.php, in a folder NEXT TO public_html (not inside it).
// On your computer (XAMPP): copy it to config/config.local.php.
//
// In your copy, replace only the values in CAPITALS. Keep the quotation marks and commas.
return [
    'db_host' => 'localhost',
    'db_name' => 'PUT_DATABASE_NAME_HERE',      // Hostinger: full name, for example u123456789_isoko
    'db_user' => 'PUT_DATABASE_USERNAME_HERE',  // Hostinger: full username. XAMPP: usually root
    'db_pass' => 'PUT_DATABASE_PASSWORD_HERE',  // XAMPP: set a password too, the first administrator cannot be created without one

    // The address of the website, without a slash at the end. XAMPP: for example http://localhost/isoko
    'base_url' => 'https://isokoagriconnect.com',

    // Mailbox that sends customer replies, alerts and the "Forgot your password?" emails.
    // Use a mailbox on the website's own domain, such as info@isokoagriconnect.com. Its SPF, DKIM and DMARC records must be set, or emails land in spam.
    // Server: smtp.hostinger.com for Hostinger Email, which the domain's records are set for. mail.privateemail.com for Namecheap Private Email,
    // smtp.gmail.com for Gmail (with a Google App Password, 16 letters, no spaces).
    // While the two values in CAPITALS are still placeholders, the website tries the server's own mail instead, which often lands in spam.
    'smtp_host' => 'smtp.hostinger.com',
    'smtp_port' => 465,
    'smtp_user' => 'PUT_EMAIL_ADDRESS_HERE',
    'smtp_pass' => 'PUT_EMAIL_APP_PASSWORD_HERE',
];
