<?php
/* /sitemap.xml (from .htaccess): every page of this country's store, from the
   live catalogue, so new products and categories appear by themselves. A store
   that is not open has an empty sitemap. */
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/seo.php';

$cc = current_country();
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
if (in_array($cc, active_countries(), true)) {
    $base = store_base($cc);
    [$cats, $products] = catalog($cc);
    $url = fn($loc, $freq, $pri, $mod = null) => '  <url><loc>' . h($base . $loc) . '</loc>' . ($mod ? '<lastmod>' . h($mod) . '</lastmod>' : '') .
        '<changefreq>' . $freq . '</changefreq><priority>' . $pri . "</priority></url>\n";
    echo $url('/', 'daily', '1.0'), $url('/products.html', 'daily', '0.9');
    foreach ($cats as $c) echo $url('/category/' . rawurlencode($c['id']), 'weekly', '0.8');
    foreach ($products as $p) echo $url('/product/' . rawurlencode($p['id']), 'weekly', '0.7', $p['updated'] ?: null);
    foreach (['about-us.html' => '0.5', 'contact-us.html' => '0.5', 'shipping.html' => '0.3', 'returns.html' => '0.3', 'privacy.html' => '0.2', 'terms.html' => '0.2'] as $page => $pri) echo $url('/' . $page, 'yearly', $pri);
}
echo "</urlset>\n";
