<?php
/* /robots.txt (from .htaccess). An open store: everything but the portals,
   the API and the account page, and where the sitemap is. A store that is not
   open: nothing. */
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/seo.php';

$cc = current_country();
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: public, max-age=3600');
if (!in_array($cc, active_countries(), true)) { echo "User-agent: *\nDisallow: /\n"; exit; }
echo "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /seller/\nDisallow: /api/\nDisallow: /account.html\nDisallow: /*?q=\n\nSitemap: " . store_base($cc) . "/sitemap.xml\n";
