<?php
// Copy to app/config.php on each machine. config.php is not in git.
return [
    // SQLite file. MUST be outside the website folder, or anyone could download it.
    // Server: /home/grapme/xomexo-data/xomexo.sqlite
    'db_path' => '/home/grapme/xomexo-data/xomexo.sqlite',

    // where new order and seller-application emails go
    'notify_email' => 'hello@xomexo.com',
    'from_email'   => 'hello@xomexo.com',

    // public address of the site, no trailing slash (used in emails)
    'site_url' => 'https://xomexo.com',

    // where sellers send stock for checking (shown in the Seller Hub)
    'warehouse_address' => "Xomexo Warehouse
Address to be added
New Delhi",

    // product photos uploaded by sellers and admins
    'upload_dir' => __DIR__ . '/../uploads/p',
    'upload_url' => 'uploads/p',

    // false on a dev machine: shows PHP errors instead of a plain message
    'production' => true,
];
