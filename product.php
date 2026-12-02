<?php
/* A product page: /product/<slug> (from .htaccess). The built product.html
   for this country, with the product's title, description, canonical address,
   social card, structured data (Product, Offer, rating, returns, breadcrumbs)
   and its content filled in on the server. Old product.html?id=<slug> links
   are sent here permanently. */
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/seo.php';

$cc = current_country();
store_gate($cc);
$C = country();
$slug = get('slug');
if ($slug === '') redirect_permanent(get('id') !== '' ? '/product/' . rawurlencode(get('id')) : '/products.html');

[$cats, $products] = catalog($cc);
$p = null;
foreach ($products as $x) if ($x['id'] === $slug) { $p = $x; break; }
$base = store_base($cc);
$tpl = store_template('product.html', $cc);
header('Content-Type: text/html; charset=utf-8');

if (!$p) {
    http_response_code(404);
    echo render_page($tpl, ['title' => 'Product not found | Xomexo', 'description' => 'This product is not available. See everything Xomexo has in the shop.', 'noindex' => true]);
    exit;
}

$cat = ['id' => $p['cat'], 'name' => $p['cat']];
foreach ($cats as $c) if ($c['id'] === $p['cat']) $cat = $c;
$url = $base . '/product/' . rawurlencode($p['id']);
$img = fn($src) => $base . '/' . ltrim($src, '/');
$cur = $C['currency'];
$from = $p['prices'] ? 'From ' : '';
$priceText = $from . shop_money($p['price'], $cur);

// description: the product's own sentence, then the price and the promise, under about 160 characters
$desc = rtrim($p['blurb'], '. ') . '. ' . $priceText . ', checked by hand' . ($cc === 'au' ? ', delivered Australia-wide.' : '.');
if (mb_strlen($desc) > 165) $desc = rtrim($p['blurb'], '. ') . '. ' . $priceText . '.';

// structured data: the product with its price (one, or a range over sizes), stock, rating and return policy
$availability = $p['inStock'] ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';
$returnDays = (int) csetting('return_days', $cc);
$offerBase = ['priceCurrency' => $cur, 'availability' => $availability, 'url' => $url, 'itemCondition' => 'https://schema.org/NewCondition',
              'seller' => ['@type' => 'Organization', 'name' => setting('store_name')]];
if ($returnDays > 0) $offerBase['hasMerchantReturnPolicy'] = ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => strtoupper($cc),
    'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow', 'merchantReturnDays' => $returnDays, 'returnMethod' => 'https://schema.org/ReturnByMail'];
if ($p['prices']) {
    $all = array_map(fn($v) => $v[0], $p['prices']);
    $offers = ['@type' => 'AggregateOffer', 'lowPrice' => number_format(min($all) / 100, 2, '.', ''), 'highPrice' => number_format(max($all) / 100, 2, '.', ''), 'offerCount' => count($all)] + $offerBase;
} else {
    $offers = ['@type' => 'Offer', 'price' => number_format($p['price'] / 100, 2, '.', '')] + $offerBase;
}
$product = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'sku' => $p['id'],
            'description' => $p['description'] ?: $p['blurb'], 'image' => array_map($img, array_slice($p['images'], 0, 6)),
            'brand' => ['@type' => 'Brand', 'name' => setting('store_name')], 'category' => $cat['name'], 'offers' => $offers];
foreach ($p['details'] as $d) if (strcasecmp($d[0], 'Material') === 0) $product['material'] = $d[1];
if ($p['origin']) $product['countryOfOrigin'] = $p['origin'];
if ($p['reviews']) $product['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $p['rating'], 'reviewCount' => $p['reviews']];

// the content, before main.js draws the full page (same structure, so nothing jumps)
$ssr = '<div class="pdp-media"><div class="pdp-main"><img src="/' . h($p['images'][0]) . '" alt="' . h($p['name']) . '" style="object-position:' . h($p['imgPos']) . '" fetchpriority="high"></div></div>' .
    '<div class="pdp-info"><a class="kicker" href="/category/' . h($cat['id']) . '">' . h($cat['name']) . '</a><h1>' . h($p['name']) . '</h1>' .
    '<p class="pdp-price">' . ($from ? '<span class="from">From</span> ' : '') . '<span class="price"><b>' . h(shop_money($p['price'], $cur)) . '</b></span></p>' .
    '<p class="lede">' . h($p['blurb']) . '</p>' .
    ($p['description'] || $p['highlights'] ? '<div class="pdp-about">' . ($p['description'] ? '<p>' . h($p['description']) . '</p>' : '') .
        ($p['highlights'] ? '<ul class="pdp-highlights">' . implode('', array_map(fn($x) => '<li>' . h($x) . '</li>', $p['highlights'])) . '</ul>' : '') . '</div>' : '') .
    '<ul class="specs">' . implode('', array_map(fn($d) => '<li><span>' . h($d[0]) . '</span><span>' . h($d[1]) . '</span></li>', $p['details'])) . '</ul></div>';

echo render_page($tpl, [
    'title' => $p['name'] . ' | ' . $cat['name'] . ' | Xomexo ' . $C['name'],
    'description' => $desc,
    'canonical' => $url,
    'image' => $img($p['images'][0]),
    'type' => 'product',
    'jsonld' => [$product, breadcrumbs_ld([['Home', $base . '/'], [$cat['name'], $base . '/category/' . $cat['id']], [$p['name'], $url]])],
    'replace' => [
        ['#<div class="pdp" data-pdp>.*?</noscript></div>#s', '<div class="pdp" data-pdp>' . $ssr . '</div>'],
        ['#<a href="/products\.html" data-crumb-cat>Products</a>#', '<a href="/category/' . h($cat['id']) . '" data-crumb-cat>' . h($cat['name']) . '</a>'],
        ['#<span data-crumb-name>Product</span>#', '<span data-crumb-name>' . h($p['name']) . '</span>'],
    ],
]);
