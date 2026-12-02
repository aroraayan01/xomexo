<?php
/* The storefront catalogue as a script: every page loads
       <script src="api/catalog.php"></script>
   and gets window.XOMEXO_CATEGORIES, window.XOMEXO_PRODUCTS,
   window.XOMEXO_STORE (public store details from Settings),
   window.XOMEXO_COUNTRY (this store's country: currency, address format,
   payment methods) and window.XOMEXO_SEASON (today's festival or season in
   this country, or null).
   Only approved, active products from active sellers that have a price in
   this country's currency appear. Prices are in minor units (cents, paise). */
require __DIR__ . '/../app/bootstrap.php';

$cc = current_country();
$C = country();
$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
header('Content-Type: application/javascript; charset=utf-8');

// A country that is not switched on yet sends shoppers to one that is; admins
// (signed in on that subdomain) can still look around.
if (!in_array($cc, active_countries(), true) && !current_user()) {
    header('Cache-Control: no-store');
    echo 'location.replace(' . json_encode(country_url(active_countries()[0], '/'), $flags) . ");\n";
    exit;
}

$prices = [];
foreach (q('SELECT product_id, variant, price, compare_at FROM product_prices WHERE currency = ?', [$C['currency']]) as $r) {
    $prices[$r['product_id']][$r['variant']] = [(int) $r['price'], $r['compare_at'] !== null ? (int) $r['compare_at'] : null];
}

$cats = q('SELECT id, name, tint FROM categories ORDER BY sort, name')->fetchAll();
$rows = q("SELECT p.id, p.slug, p.cat, p.name, p.tag, p.img, p.img_colour, p.img_pos, p.bulk_moq, p.bulk_pct, p.blurb, p.description, p.highlights, p.details, p.options, p.origin,
                  p.in_stock, p.stock_qty, p.created_at, s.business_name, s.city seller_city, s.state seller_state,
                  (SELECT ROUND(AVG(rating), 1) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') rating,
                  (SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') reviews
           FROM products p
           LEFT JOIN users u ON u.id = p.seller_id
           LEFT JOIN sellers s ON s.user_id = p.seller_id
           WHERE p.status = 'approved' AND p.active = 1 AND (p.seller_id IS NULL OR u.status = 'active')
           ORDER BY p.sort, p.id")->fetchAll();
$gallery = [];
foreach (q('SELECT product_id, img, colour FROM product_images ORDER BY sort, id') as $g) $gallery[$g['product_id']][] = $g;

$products = [];
foreach ($rows as $r) {
    $pr = $prices[$r['id']] ?? null;
    if (!$pr) continue;                       // not sold in this country (yet)
    $options = json_decode($r['options'], true) ?: [];
    // sizes priced one by one: every size needs a price, or the product waits
    $size = array_values(array_filter($options, fn($o) => $o['name'] === 'Size'))[0] ?? null;
    if (!isset($pr[''])) {
        if (!$size || array_diff($size['values'], array_keys($pr))) continue;
    }
    $from = null;
    foreach ($pr as $v => $p) if ($from === null || $p[0] < $from[0]) $from = $p;
    $qty = $r['stock_qty'] === null ? null : (int) $r['stock_qty'];
    $inStock = (bool) $r['in_stock'] && ($qty === null || $qty > 0);
    $g = $gallery[$r['id']] ?? [];
    $products[] = [
        'id' => $r['slug'], 'cat' => $r['cat'], 'name' => $r['name'], 'tag' => $r['tag'],
        'img' => $r['img'], 'imgPos' => $r['img_pos'],
        'images' => array_merge([$r['img']], array_column($g, 'img')),
        'imageColours' => array_merge([$r['img_colour']], array_column($g, 'colour')),   // which Colour each photo shows ('' = any)
        'blurb' => $r['blurb'], 'description' => $r['description'],
        'highlights' => json_decode($r['highlights'], true) ?: [],
        'details' => json_decode($r['details'], true) ?: [['Details', '']],
        'options' => $options,
        'price' => $from[0], 'compareAt' => $from[1],
        'prices' => isset($pr['']) ? null : $pr,  // {Queen: [price, compareAt], ...} when the size changes the price
        'bulk' => bulk_terms($r),               // {moq, pct}: the bulk price from moq pieces, or null
        'origin' => $r['origin'],
        'inStock' => $inStock,
        'fewLeft' => $inStock && $qty !== null && $qty <= 5 ? $qty : null,   // real count, only when it is low
        'soldBy' => $r['business_name'] ? ['name' => $r['business_name'], 'place' => trim($r['seller_city'] . ', ' . $r['seller_state'], ', ')] : null,
        'rating' => $r['reviews'] ? (float) $r['rating'] : null,
        'reviews' => (int) $r['reviews'],
        'added' => substr($r['created_at'], 0, 10),
    ];
}
// a category with nothing live in it would show an empty tile
$live = array_flip(array_column($products, 'cat'));
$cats = array_values(array_filter($cats, fn($c) => isset($live[$c['id']])));

$store = [];
foreach (['store_name', 'support_email', 'spin_enabled'] as $k) $store[$k] = setting($k);
foreach (COUNTRY_SETTINGS as $k) if (!in_array($k, ['warehouse_address', 'blocked_pincodes'], true)) $store[$k] = csetting($k);
$store['support_phone_display'] = $store['support_phone'] !== '' ? phone_display($store['support_phone'], $cc) : '';
$store['wheel'] = array_map(fn($w) => $w[0], WHEEL);

$country = country_public($cc);
$country['stores'] = array_map(fn($x) => ['code' => $x, 'name' => COUNTRIES[$x]['name'], 'currency' => COUNTRIES[$x]['currency'], 'url' => country_url($x)], active_countries());
// every store, open or not, for the store chooser (closed ones show as opening soon)
$country['all'] = array_map(fn($x) => ['code' => $x, 'name' => COUNTRIES[$x]['name'], 'currency' => COUNTRIES[$x]['currency'], 'symbol' => COUNTRIES[$x]['symbol'],
                                         'open' => in_array($x, active_countries(), true), 'url' => country_url($x)], array_keys(COUNTRIES));

// public for a minute; not on a dev machine, where the country comes from a cookie rather than the address
header(cfg('production') ? 'Cache-Control: public, max-age=60' : 'Cache-Control: no-store');
echo 'window.XOMEXO_COUNTRY=' . json_encode($country, $flags) . ";\n";
echo 'window.XOMEXO_CATEGORIES=' . json_encode($cats, $flags) . ";\n";
echo 'window.XOMEXO_PRODUCTS=' . json_encode($products, $flags) . ";\n";
echo 'window.XOMEXO_STORE=' . json_encode($store, $flags) . ";\n";
// the festival or season to dress the homepage for today (null on ordinary days)
echo 'window.XOMEXO_SEASON=' . json_encode(season_out(season_for()), $flags) . ";\n";
