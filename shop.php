<?php
/* The shop: all products (/products.html) and each category
   (/category/<id>), from .htaccess. The built products.html for this country
   with the category's title, description, introduction, canonical address,
   structured data (breadcrumbs, item list) and its products filled in on the
   server; main.js then adds the filters and sorting. Search results
   (?q=) are not indexed. Old products.html?c=<id> links move permanently to
   /category/<id>. */
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/seo.php';

$cc = current_country();
store_gate($cc);
$C = country();
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$c = get('c');
if ($c !== '' && !str_starts_with($path, '/category/')) {        // products.html?c=towels -> /category/towels
    $q = $_GET; unset($q['c'], $q['country']);
    redirect_permanent('/category/' . rawurlencode($c) . ($q ? '?' . http_build_query($q) : ''));
}

[$cats, $products] = catalog($cc);
$base = store_base($cc);
$tpl = store_template('products.html', $cc);
header('Content-Type: text/html; charset=utf-8');

$cat = null;
if ($c !== '') {
    foreach ($cats as $x) if ($x['id'] === $c) $cat = $x;
    if (!$cat) {
        http_response_code(404);
        echo render_page($tpl, ['title' => 'Category not found | Xomexo', 'description' => 'This category is not available. See everything in the shop.', 'noindex' => true]);
        exit;
    }
    $products = array_values(array_filter($products, fn($p) => $p['cat'] === $c));
}
$search = trim(get('q')) !== '';
$url = $base . ($cat ? '/category/' . $cat['id'] : '/products.html');
$name = $cat ? $cat['name'] : 'All Products';
$intro = $cat ? category_intro($cat['id'], $cc) : 'Leather goods, duvet covers and towels at fair prices. Every piece is checked by hand before it ships.';
$desc = $cat ? $intro : 'Shop leather bags and accessories, linen and cotton duvet covers, and towels at Xomexo ' . $C['name'] . '. ' . $C['tax_note'];

$trail = [['Home', $base . '/']];
if ($cat) $trail[] = [$cat['name'], $url]; else $trail[] = ['All Products', $url];
$list = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $name, 'itemListElement' => array_map(fn($p, $i) =>
    ['@type' => 'ListItem', 'position' => $i + 1, 'url' => $base . '/product/' . rawurlencode($p['id']), 'name' => $p['name']], $products, array_keys($products))];

echo render_page($tpl, [
    'title' => $name . ' | Xomexo ' . $C['name'],
    'description' => $desc,
    'canonical' => $url,
    'noindex' => $search,
    'image' => $products ? $base . '/' . $products[0]['img'] : null,
    'jsonld' => $search ? [] : [breadcrumbs_ld($trail), $list],
    'replace' => [
        ['#<p class="crumbs"><a href="/index\.html">Home</a> &rsaquo; Products</p>#', '<p class="crumbs"><a href="/index.html">Home</a> &rsaquo; ' . ($cat ? '<a href="/products.html">Products</a> &rsaquo; ' . h($cat['name']) : 'Products') . '</p>'],
        ['#<h1 data-listing-title>All Products</h1>#', '<h1 data-listing-title>' . h($name) . '</h1>'],
        ['#(<h1 data-listing-title>[^<]*</h1>\s*<p class="lede">)[^<]*(</p>)#', fn($m) => $m[1] . h($intro) . $m[2]],
        ['#<div class="grid" data-listing></div>#', '<div class="grid" data-listing>' . implode('', array_map(fn($p) => card_html($p, $C['currency']), $products)) . '</div>'],
    ],
]);
