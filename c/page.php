<?php
/* Every storefront page of every store (from .htaccess): the built page for
   this country (Australia's at the site root, the others in c/<code>/),
   dressed on the server for today's festival or season so it arrives as it
   should look. A store that is not open yet gets its "Coming soon" page;
   admins signed in on that address can still look around. Which stores are
   open is Admin > Countries (setting countries_active). */
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/seo.php';

$cc = current_country();
store_gate($cc);
$page = (string) ($_GET['xo_page'] ?? 'index.html');
if (!preg_match('/^[a-z0-9-]+\.html$/', $page)) $page = 'index.html';
$dir = $cc === DEFAULT_COUNTRY ? XO_ROOT : __DIR__ . '/' . $cc;
$file = $dir . '/' . $page;
if (!is_file($file) || $page === 'coming-soon.html') { $page = '404.html'; $file = $dir . '/404.html'; }
if ($page === '404.html') http_response_code(404);

header('Content-Type: text/html; charset=utf-8');
echo dress_for_season((string) file_get_contents($file), $cc);