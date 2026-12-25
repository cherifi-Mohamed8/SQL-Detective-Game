<?php
// Copy this file to config.php and adjust it. config.php is ignored by git.
// Online, every setting comes from an environment variable instead:
// db_host is SQLDG_DB_HOST, site_url is SQLDG_SITE_URL, and so on.
return [
    'db_host'     => '127.0.0.1',
    'db_port'     => 3306,
    'db_name'     => 'sql_detective_game',
    'db_user'     => 'root',
    'db_password' => '',
    // Certificate file for an encrypted connection; empty for a local database.
    'db_ca'       => '',

    // Address of the project folder, without a slash at the end.
    'site_url'    => 'http://localhost/SQL-Detective-Game2',

    // Google sign-in. Leave empty to hide the button.
    'google_client_id'     => '',
    'google_client_secret' => '',

    // The Apps Script that sends emails (docs/mailer.gs). When empty on
    // localhost, the links are written to the PHP error log instead.
    'mail_url'    => '',
    'mail_secret' => '',

    // Only behind a proxy: the header in which it puts the visitor's address.
    'client_ip_header' => '',
];
