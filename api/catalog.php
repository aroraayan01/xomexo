<?php
/* The storefront catalogue as a script: the pages load
       <script src="api/catalog.php"></script>
   and get window.XOMEXO_CATEGORIES and window.XOMEXO_PRODUCTS, in the shape
   main.js has always used. Only approved, active products appear. No prices. */
require __DIR__ . '/../app/bootstrap.php';

$cats = q('SELECT id, name, tint FROM categories ORDER BY sort, name')->fetchAll();
$rows = q("SELECT p.slug, p.cat, p.name, p.tag, p.img, p.img_pos, p.blurb, p.details, p.in_stock
           FROM products p
           LEFT JOIN users u ON u.id = p.seller_id
           WHERE p.status = 'approved' AND p.active = 1 AND (p.seller_id IS NULL OR u.status = 'active')
           ORDER BY p.sort, p.id")->fetchAll();

$products = array_map(fn($r) => [
    'id' => $r['slug'], 'cat' => $r['cat'], 'name' => $r['name'], 'tag' => $r['tag'],
    'img' => $r['img'], 'imgPos' => $r['img_pos'], 'blurb' => $r['blurb'],
    'details' => json_decode($r['details'], true) ?: [['Details', '']],
    'inStock' => (bool) $r['in_stock'],
], $rows);
// a category with nothing live in it would show an empty tile
$live = array_flip(array_column($products, 'cat'));
$cats = array_values(array_filter($cats, fn($c) => isset($live[$c['id']])));

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: public, max-age=60');
$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
echo 'window.XOMEXO_CATEGORIES=' . json_encode($cats, $flags) . ";\n";
echo 'window.XOMEXO_PRODUCTS=' . json_encode($products, $flags) . ";\n";
