<?php
/* The storefront catalogue as a script: every page loads
       <script src="api/catalog.php"></script>
   and gets window.XOMEXO_CATEGORIES, window.XOMEXO_PRODUCTS and
   window.XOMEXO_STORE (public store details from Settings) and
   window.XOMEXO_SEASON (today's festival or season, or null).
   Only approved, active products from active sellers appear. No prices. */
require __DIR__ . '/../app/bootstrap.php';

$cats = q('SELECT id, name, tint FROM categories ORDER BY sort, name')->fetchAll();
$rows = q("SELECT p.id, p.slug, p.cat, p.name, p.tag, p.img, p.img_pos, p.blurb, p.details, p.options, p.origin, p.in_stock, p.stock_qty, p.created_at,
                  s.business_name, s.city seller_city, s.state seller_state,
                  (SELECT ROUND(AVG(rating), 1) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') rating,
                  (SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') reviews
           FROM products p
           LEFT JOIN users u ON u.id = p.seller_id
           LEFT JOIN sellers s ON s.user_id = p.seller_id
           WHERE p.status = 'approved' AND p.active = 1 AND (p.seller_id IS NULL OR u.status = 'active')
           ORDER BY p.sort, p.id")->fetchAll();
$gallery = [];
foreach (q('SELECT product_id, img FROM product_images ORDER BY sort, id') as $g) $gallery[$g['product_id']][] = $g['img'];

$products = array_map(function ($r) use ($gallery) {
    $qty = $r['stock_qty'] === null ? null : (int) $r['stock_qty'];
    $inStock = (bool) $r['in_stock'] && ($qty === null || $qty > 0);
    return [
        'id' => $r['slug'], 'cat' => $r['cat'], 'name' => $r['name'], 'tag' => $r['tag'],
        'img' => $r['img'], 'imgPos' => $r['img_pos'], 'images' => array_merge([$r['img']], $gallery[$r['id']] ?? []),
        'blurb' => $r['blurb'],
        'details' => json_decode($r['details'], true) ?: [['Details', '']],
        'options' => json_decode($r['options'], true) ?: [],
        'origin' => $r['origin'],
        'inStock' => $inStock,
        'fewLeft' => $inStock && $qty !== null && $qty <= 5 ? $qty : null,   // real count, only when it is low
        'soldBy' => $r['business_name'] ? ['name' => $r['business_name'], 'place' => trim($r['seller_city'] . ', ' . $r['seller_state'], ', ')] : null,
        'rating' => $r['reviews'] ? (float) $r['rating'] : null,
        'reviews' => (int) $r['reviews'],
        'added' => substr($r['created_at'], 0, 10),
    ];
}, $rows);
// a category with nothing live in it would show an empty tile
$live = array_flip(array_column($products, 'cat'));
$cats = array_values(array_filter($cats, fn($c) => isset($live[$c['id']])));

$store = [];
foreach (['store_name', 'support_email', 'support_phone', 'support_hours', 'business_name', 'business_address', 'gstin',
          'grievance_name', 'grievance_email', 'grievance_phone', 'delivery_days', 'return_days', 'spin_enabled'] as $k) $store[$k] = setting($k);
$store['wheel'] = array_map(fn($w) => $w[0], WHEEL);

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: public, max-age=60');
$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
echo 'window.XOMEXO_CATEGORIES=' . json_encode($cats, $flags) . ";\n";
echo 'window.XOMEXO_PRODUCTS=' . json_encode($products, $flags) . ";\n";
echo 'window.XOMEXO_STORE=' . json_encode($store, $flags) . ";\n";
// the festival or season to dress the homepage for today (null on ordinary days)
echo 'window.XOMEXO_SEASON=' . json_encode(season_out(season_for()), $flags) . ";\n";
