<?php
/* Bulk upload: many products at once from a CSV (Excel can save one).
   Each row becomes a draft; the seller then adds a photo and submits it. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('seller');
$cols = ['name', 'category', 'description', 'price_to_xomexo', 'stock', 'origin', 'detail_1', 'detail_2', 'detail_3', 'option_1', 'option_2'];
$cats = q('SELECT id, name FROM categories ORDER BY sort, name')->fetchAll();

if (get('template') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="xomexo-products-template.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    csv_put($out, $cols);
    csv_put($out, ['Hand Block Printed Cushion Cover', $cats[1]['name'] ?? 'Home Decor', 'Cotton cushion cover, hand block printed in Jaipur.', '180', '40', 'India', 'Material: 100% cotton', 'Size: 40 x 40 cm', 'Care: Hand wash cold', 'Colour: Indigo, Rust', '']);
    fclose($out);
    exit;
}

$report = null;
if (is_post()) {
    csrf_check();
    $f = $_FILES['csv'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) { flash('Choose a CSV file under 2 MB.', 'err'); redirect('/seller/upload.php'); }
    $fh = fopen($f['tmp_name'], 'r');
    $head = fgetcsv($fh, null, ',', '"', '') ?: [];
    $head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $head);
    $idx = array_flip($head);
    if (!isset($idx['name'], $idx['category'])) { flash('The first row must be the column names from the template (name, category, ...).', 'err'); redirect('/seller/upload.php'); }
    $catBy = [];
    foreach ($cats as $c) { $catBy[strtolower($c['name'])] = $c['id']; $catBy[strtolower($c['id'])] = $c['id']; }
    $made = 0; $skipped = []; $line = 1;
    $pairs = function ($s) { $p = array_map('trim', explode(':', (string) $s, 2)); return count($p) === 2 && $p[0] !== '' && $p[1] !== '' ? $p : null; };
    while (($row = fgetcsv($fh, null, ',', '"', '')) !== false && $made < 300) {
        $line++;
        $v = fn($k) => isset($idx[$k]) ? trim((string) ($row[$idx[$k]] ?? '')) : '';
        if (count(array_filter($row, fn($x) => trim((string) $x) !== '')) === 0) continue;
        $name = mb_substr($v('name'), 0, 80);
        $cat = $catBy[strtolower($v('category'))] ?? null;
        if ($name === '') { $skipped[] = "Row $line: no name"; continue; }
        if (!$cat) { $skipped[] = "Row $line ($name): unknown category \"" . $v('category') . '"'; continue; }
        $details = array_values(array_filter([$pairs($v('detail_1')), $pairs($v('detail_2')), $pairs($v('detail_3'))]));
        $options = [];
        foreach (['option_1', 'option_2'] as $k) {
            if (($p = $pairs($v($k))) && count($vals = array_values(array_filter(array_map('trim', explode(',', $p[1]))))) >= 2) $options[] = ['name' => mb_substr($p[0], 0, 20), 'values' => array_slice($vals, 0, 20)];
        }
        $slug = slugify($name); $base = $slug; $n = 2;
        while (qv('SELECT 1 FROM products WHERE slug = ?', [$slug])) $slug = $base . '-' . $n++;
        q("INSERT INTO products (slug, seller_id, cat, name, blurb, details, options, origin, status, stock_qty, seller_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, ?)",
          [$slug, $u['id'], $cat, $name, mb_substr($v('description'), 0, 300), json_encode($details, JSON_UNESCAPED_UNICODE), json_encode($options, JSON_UNESCAPED_UNICODE),
           mb_substr($v('origin'), 0, 40) ?: 'India', $v('stock') === '' ? null : max(0, (int) $v('stock')), $v('price_to_xomexo') === '' ? null : max(0, (int) preg_replace('/[^\d]/', '', $v('price_to_xomexo')))]);
        $made++;
    }
    fclose($fh);
    $report = [$made, $skipped];
}

portal_head('seller', 'Bulk upload', 'upload', $u);
?>
<h1>Bulk upload</h1>
<?php if ($report): ?>
  <div class="flash"><?= (int) $report[0] ?> product<?= $report[0] === 1 ? '' : 's' ?> added as drafts. Open each one in <a class="p-link" href="/seller/products.php?s=draft">My Products</a>, add a photo and submit it for review.</div>
  <?php if ($report[1]) echo '<div class="flash flash--warn"><b>Skipped:</b><br>' . implode('<br>', array_map('h', $report[1])) . '</div>'; ?>
<?php endif; ?>
<div class="p-card">
  <h2>1. Download the template</h2>
  <p>Fill one row per product in Excel or Google Sheets, then save it as CSV.</p>
  <p><a class="p-btn p-btn--line" href="/seller/upload.php?template=1">Download CSV template</a></p>
  <table class="p-table p-table--plain">
    <thead><tr><th>Column</th><th>What to put</th></tr></thead>
    <tbody>
      <tr><td>name</td><td>Product name (required)</td></tr>
      <tr><td>category</td><td>One of: <?= h(implode(', ', array_column($cats, 'name'))) ?> (required)</td></tr>
      <tr><td>description</td><td>One or two plain sentences</td></tr>
      <tr><td>price_to_xomexo</td><td>Your price to Xomexo in rupees, numbers only</td></tr>
      <tr><td>stock</td><td>Units you have; leave empty if you do not count</td></tr>
      <tr><td>origin</td><td>Country of origin (India if empty)</td></tr>
      <tr><td>detail_1 to detail_3</td><td>Label and value with a colon, e.g. <code>Material: 100% cotton</code></td></tr>
      <tr><td>option_1, option_2</td><td>Choices for the customer, e.g. <code>Size: S, M, L</code></td></tr>
    </tbody>
  </table>
</div>
<div class="p-card">
  <h2>2. Upload it</h2>
  <form method="post" enctype="multipart/form-data" class="p-form p-form--narrow"><?= csrf_field() ?>
    <label>CSV file<input type="file" name="csv" accept=".csv,text/csv" required></label>
    <button class="p-btn" type="submit">Upload products</button>
  </form>
  <p class="p-hint">Every row becomes a draft. Photos cannot go in a CSV, so add one to each product before you submit it for review. Up to 300 rows at a time.</p>
</div>
<?php portal_foot($u);
