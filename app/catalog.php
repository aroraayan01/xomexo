<?php
/* The live catalogue of one country's store: the categories with something in
   them, and every approved, active product (from an active seller) that has a
   full price in that store's currency. Used by api/catalog.php (the storefront
   script), the product and category pages and the sitemap, so they always
   agree. Prices are minor units (cents, paise). */

function catalog(string $cc): array
{
    static $cache = [];
    if (isset($cache[$cc])) return $cache[$cc];
    $currency = currency_for($cc);
    $prices = [];
    foreach (q('SELECT product_id, variant, price, compare_at FROM product_prices WHERE currency = ?', [$currency]) as $r) {
        $prices[$r['product_id']][$r['variant']] = [(int) $r['price'], $r['compare_at'] !== null ? (int) $r['compare_at'] : null];
    }

    $cats = q('SELECT id, name, tint FROM categories ORDER BY sort, name')->fetchAll();
    $rows = q("SELECT p.id, p.slug, p.cat, p.name, p.tag, p.img, p.img_colour, p.img_pos, p.bulk_moq, p.bulk_pct, p.blurb, p.description, p.highlights, p.details, p.options, p.origin,
                      p.in_stock, p.stock_qty, p.created_at, p.updated_at, s.business_name, s.city seller_city, s.state seller_state,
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
            'updated' => substr((string) $r['updated_at'], 0, 10),
        ];
    }
    // a category with nothing live in it would show an empty tile
    $live = array_flip(array_column($products, 'cat'));
    $cats = array_values(array_filter($cats, fn($c) => isset($live[$c['id']])));
    return $cache[$cc] = [$cats, $products];
}
