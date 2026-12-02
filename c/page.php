<?php
/* The pages of the country stores in c/ (in.xomexo.com, us.xomexo.com).
   .htaccess sends their page requests here: an open store gets its page, a
   store that is not open yet gets its "Coming soon" page. Admins signed in on
   that address can still look around a closed store. Which stores are open is
   Admin > Countries (setting countries_active). */
require __DIR__ . '/../app/bootstrap.php';

$cc = current_country();
if ($cc === DEFAULT_COUNTRY || !is_dir(__DIR__ . '/' . $cc)) redirect(country_url(DEFAULT_COUNTRY));
$page = (string) ($_GET['xo_page'] ?? 'index.html');
if (!preg_match('/^[a-z0-9-]+\.html$/', $page)) $page = 'index.html';

$open = in_array($cc, active_countries(), true) || current_user();
$file = __DIR__ . '/' . $cc . '/' . ($open ? $page : 'coming-soon.html');
if (!is_file($file)) { http_response_code(404); $file = __DIR__ . '/' . $cc . '/404.html'; }

header('Content-Type: text/html; charset=utf-8');
if (!$open) { header('X-Robots-Tag: noindex'); header('Cache-Control: no-store'); }
readfile($file);
