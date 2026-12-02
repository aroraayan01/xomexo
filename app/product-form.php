<?php
/* The product form, shared by the seller portal and the admin portal.
   Sellers: anything they save goes to "Waiting for review" (or stays a draft),
   and only an admin can make it live. Admins: can set status, tag, visibility. */

const IMG_POSITIONS = ['50% 50%' => 'Centre', '50% 25%' => 'Top', '50% 75%' => 'Bottom', '25% 50%' => 'Left', '75% 50%' => 'Right'];
const MAX_EXTRA_PHOTOS = 5;

function product_details(array $p): array
{
    $d = json_decode($p['details'] ?? '[]', true);
    return is_array($d) ? $d : [];
}
function product_options(array $p): array
{
    $d = json_decode($p['options'] ?? '[]', true);
    return is_array($d) ? $d : [];
}

// Prices are set by Xomexo per currency, and per size when the size changes the price.
// Shown as major units (45.00); stored as minor units (4500).
function price_in(string $v): ?int { $v = trim(str_replace([',', ' '], '', $v)); return $v === '' || !is_numeric($v) ? null : (int) round((float) $v * 100); }
function price_out(?int $minor): string { return $minor === null ? '' : number_format($minor / 100, 2, '.', ''); }
function currencies(): array { $out = []; foreach (COUNTRIES as $cc => $c) $out[$c['currency']][] = $c['name']; return $out; }

function product_form(?array $p, string $area): void
{
    $p = $p ?? ['name' => '', 'cat' => '', 'blurb' => '', 'description' => '', 'details' => '[]', 'options' => '[]', 'img' => '', 'img_colour' => '', 'img_pos' => '50% 50%', 'tag' => null, 'origin' => $area === 'admin' ? '' : 'India',
                'status' => 'draft', 'active' => 1, 'in_stock' => 1, 'stock_qty' => null, 'seller_price' => null, 'review_note' => '', 'sort' => 0, 'id' => null];
    $isAdmin = $area === 'admin';
    $cats = q('SELECT id, name FROM categories ORDER BY sort, name')->fetchAll();
    $details = product_details($p);
    while (count($details) < 5) $details[] = ['', ''];
    $options = product_options($p);
    while (count($options) < 2) $options[] = ['name' => '', 'values' => []];
    $extras = $p['id'] ? q('SELECT id, img, colour FROM product_images WHERE product_id = ? ORDER BY sort, id', [$p['id']])->fetchAll() : [];
    $colours = array_values(array_filter(product_options($p), fn($o) => $o['name'] === 'Colour'))[0]['values'] ?? [];
    $colourSelect = function (string $name, string $value) use ($colours) {
        if (!$colours) return '';
        $o = '<select name="' . $name . '" aria-label="Colour shown"><option value="">Any colour</option>';
        foreach ($colours as $c) $o .= '<option' . ($c === $value ? ' selected' : '') . '>' . h($c) . '</option>';
        return $o . '</select>';
    };

    if (!$isAdmin && $p['status'] === 'rejected' && $p['review_note'] !== '') {
        echo '<div class="flash flash--warn"><b>Changes needed:</b> ' . h($p['review_note']) . '</div>';
    }
    echo '<form class="p-form" method="post" enctype="multipart/form-data">' . csrf_field();
    echo '<div class="p-card"><h2>Product</h2><div class="p-grid">';
    echo '<label class="full">Product name<input name="name" value="' . h($p['name']) . '" maxlength="80" required></label>';
    echo '<label>Category<select name="cat" required><option value="">Select</option>';
    foreach ($cats as $c) echo '<option value="' . h($c['id']) . '"' . ($c['id'] === $p['cat'] ? ' selected' : '') . '>' . h($c['name']) . '</option>';
    echo '</select></label>';
    echo '<label>' . ($isAdmin ? 'Seller price to Xomexo (&#8377;, private)' : 'Your price to Xomexo (&#8377;)') .
         '<input name="seller_price" type="number" min="0" step="1" value="' . h($p['seller_price']) . '"' . ($isAdmin ? '' : ' required') . '>' .
         '<small>Never shown on the store. Xomexo sets the customer price.</small></label>';
    echo '<label class="full">Short description<textarea name="blurb" rows="3" maxlength="300" required>' . h($p['blurb']) . '</textarea><small>One or two plain sentences: what it is and what it is for.</small></label>';
    echo '<label class="full">Description (optional)<textarea name="description" rows="4" maxlength="1500">' . h($p['description'] ?? '') . '</textarea><small>A paragraph for the product page: how it is made, how it feels, what it is good for.</small></label>';
    echo '<label>Country of origin (optional)<input name="origin" value="' . h($p['origin'] ?? '') . '" maxlength="40"></label>';
    echo '</div></div>';

    if ($isAdmin) {
        $sizes = array_values(array_filter(product_options($p), fn($o) => $o['name'] === 'Size'))[0]['values'] ?? [];
        $have = [];
        if ($p['id']) foreach (q('SELECT currency, variant, price, compare_at FROM product_prices WHERE product_id = ?', [$p['id']]) as $r) $have[$r['currency']][$r['variant']] = $r;
        $on = array_map(fn($cc) => COUNTRIES[$cc]['currency'], active_countries());
        echo '<div class="p-card"><h2>Prices</h2><p class="p-hint">What customers pay, including tax, in each store\'s currency. A product appears in a country only once it has a price there' .
             ($sizes ? ', for every size' : '') . '. "Was" is optional: the earlier price, shown struck through. Change the sizes under Options, save, and the size rows follow.</p>';
        echo '<table class="p-prices"><tr><th>Store</th>' . ($sizes ? '<th>Size</th>' : '') . '<th>Price</th><th>Was</th></tr>';
        foreach (currencies() as $cur => $names) {
            $rows = $sizes ?: [''];
            foreach ($rows as $i => $v) {
                $r = $have[$cur][$v] ?? ($have[$cur][''] ?? null);
                echo '<tr>' . ($i === 0 ? '<td rowspan="' . count($rows) . '"><b>' . h(implode(', ', $names)) . '</b><br><small>' . $cur . (in_array($cur, $on, true) ? ' &middot; open' : ' &middot; not open yet') . '</small></td>' : '') .
                     ($sizes ? '<td>' . h($v) . '</td>' : '') .
                     '<td><input name="pr[' . $cur . '][' . h($v) . ']" inputmode="decimal" value="' . h(price_out($r ? (int) $r['price'] : null)) . '" placeholder="0.00" size="8"></td>' .
                     '<td><input name="pc[' . $cur . '][' . h($v) . ']" inputmode="decimal" value="' . h(price_out($r && $r['compare_at'] !== null ? (int) $r['compare_at'] : null)) . '" placeholder="optional" size="8"></td></tr>';
            }
        }
        echo '</table>';
        echo '<h3 class="p-sub">Bulk price</h3><p class="p-hint">From this many pieces (colours and sizes together), every piece is charged the retail price less the discount. Leave empty for the store\'s terms (' . h(setting('bulk_moq')) . ' pieces, ' . h(setting('bulk_pct')) . '% off, under Store settings); a discount of 0 means no bulk price for this product.</p><div class="p-grid">';
        echo '<label>Bulk price from (pieces)<input name="bulk_moq" type="number" min="2" max="10000" value="' . h($p['bulk_moq'] ?? '') . '" placeholder="' . h(setting('bulk_moq')) . '"></label>';
        echo '<label>Bulk discount (%)<input name="bulk_pct" type="number" min="0" max="90" value="' . h($p['bulk_pct'] ?? '') . '" placeholder="' . h(setting('bulk_pct')) . '"></label>';
        echo '</div></div>';
    }

    echo '<div class="p-card"><h2>Details</h2><p class="p-hint">Material, size, care and so on. The first line shows on the product card.</p><div class="p-details">';
    foreach ($details as $i => $d) {
        echo '<input name="dl[]" placeholder="' . ($i === 0 ? 'e.g. Material' : 'Label') . '" value="' . h($d[0] ?? '') . '" maxlength="40"' . ($i === 0 ? ' required' : '') . '>';
        echo '<input name="dv[]" placeholder="' . ($i === 0 ? 'e.g. Copper' : 'Value') . '" value="' . h($d[1] ?? '') . '" maxlength="120"' . ($i === 0 ? ' required' : '') . '>';
    }
    echo '</div></div>';

    echo '<div class="p-card"><h2>Options</h2><p class="p-hint">Only if the customer has to choose, such as a size or a colour. Separate the choices with commas, for example: S, M, L, XL</p><div class="p-details">';
    foreach ($options as $i => $o) {
        echo '<input name="on[]" placeholder="' . ($i === 0 ? 'e.g. Size' : 'e.g. Colour') . '" value="' . h($o['name']) . '" maxlength="20">';
        echo '<input name="ov[]" placeholder="' . ($i === 0 ? 'e.g. S, M, L' : 'e.g. Blue, Grey') . '" value="' . h(implode(', ', $o['values'])) . '" maxlength="200">';
    }
    echo '</div></div>';

    echo '<div class="p-card"><h2>Photos</h2><div class="p-photo">';
    if ($p['img']) echo '<img src="/' . h($p['img']) . '" alt="" style="object-position:' . h($p['img_pos']) . '">';
    echo '<div><label>' . ($p['img'] ? 'Replace main photo' : 'Main photo') . '<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"' . ($p['img'] ? '' : ' required') . '></label>';
    echo '<p class="p-hint">Clear, real photos of the product, at least 400 x 400 pixels. They are shown square, so keep the product near the middle.</p>';
    echo '<label>Keep in view when cropped<select name="img_pos">';
    foreach (IMG_POSITIONS as $k => $v) echo '<option value="' . h($k) . '"' . ($k === $p['img_pos'] ? ' selected' : '') . '>' . $v . '</option>';
    echo '</select></label>' . ($colours ? '<label>Colour in the main photo' . $colourSelect('img_colour', (string) ($p['img_colour'] ?? '')) . '<small>Choosing a colour on the product page shows its photos.</small></label>' : '') . '</div></div>';
    if ($extras) {
        echo '<div class="p-extras">';
        foreach ($extras as $x) echo '<div class="p-extra"><img src="/' . h($x['img']) . '" alt=""><label><input type="checkbox" name="drop_img[]" value="' . (int) $x['id'] . '"> Remove</label>' . $colourSelect('img_col[' . (int) $x['id'] . ']', (string) $x['colour']) . '</div>';
        echo '</div>';
    }
    if (count($extras) < MAX_EXTRA_PHOTOS) {
        echo '<label class="p-more">More photos (up to ' . (MAX_EXTRA_PHOTOS - count($extras)) . ' more)<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple><small>Other angles, the product in use, close-ups of the material.</small></label>';
    }
    echo '</div>';

    echo '<div class="p-card"><h2>Stock</h2><div class="p-grid">';
    echo '<label class="p-check"><input type="checkbox" name="in_stock" value="1"' . ($p['in_stock'] ? ' checked' : '') . '> Available to order</label>';
    echo '<label>Units in stock (optional)<input name="stock_qty" type="number" min="0" value="' . h($p['stock_qty']) . '"><small>Leave empty if you do not count. When it reaches 0 the product shows as out of stock; under 6 the store shows how many are left.</small></label>';
    echo '</div></div>';

    if ($isAdmin) {
        echo '<div class="p-card"><h2>Review and display</h2><div class="p-grid">';
        echo '<label>Status<select name="status">';
        foreach (PRODUCT_STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($k === $p['status'] ? ' selected' : '') . '>' . $v . '</option>';
        echo '</select></label>';
        echo '<label>Label on the store<select name="tag"><option value="">None</option>';
        foreach (TAGS as $t) echo '<option' . ($t === $p['tag'] ? ' selected' : '') . '>' . $t . '</option>';
        echo '</select></label>';
        echo '<label>Sort order<input name="sort" type="number" value="' . h($p['sort']) . '"><small>Lower numbers show first.</small></label>';
        echo '<label class="p-check"><input type="checkbox" name="active" value="1"' . ($p['active'] ? ' checked' : '') . '> Show on the store when live</label>';
        echo '<label class="full">Note to the seller<textarea name="review_note" rows="2" maxlength="400">' . h($p['review_note']) . '</textarea><small>Shown to the seller when the status is "Changes needed".</small></label>';
        echo '</div></div>';
    }

    echo '<div class="p-actions">';
    if ($isAdmin) echo '<button class="p-btn" type="submit" name="go" value="save">Save product</button>';
    else echo '<button class="p-btn" type="submit" name="go" value="submit">Submit for review</button><button class="p-btn p-btn--line" type="submit" name="go" value="draft" formnovalidate>Save as draft</button>';
    echo '</div></form>';
}

// $_FILES['photos'] arrives as parallel arrays; turn it into a list of files
function uploaded_list(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_array($f['name'])) return [];
    $out = [];
    foreach ($f['name'] as $i => $name) {
        if ($name === '' || $f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

// Returns the product id on success; on failure sets a flash and returns null.
function product_save(?array $p, string $area, array $user): ?int
{
    csrf_check();
    $isAdmin = $area === 'admin';
    $draft = !$isAdmin && post('go') === 'draft';
    $name = mb_substr(post('name'), 0, 80);
    $cat = post('cat');
    $blurb = mb_substr(post('blurb'), 0, 300);
    $origin = mb_substr(post('origin'), 0, 40);
    $description = mb_substr(post('description'), 0, 1500);
    $details = [];
    foreach ((array) ($_POST['dl'] ?? []) as $i => $label) {
        $label = mb_substr(trim((string) $label), 0, 40);
        $value = mb_substr(trim((string) ($_POST['dv'][$i] ?? '')), 0, 120);
        if ($label !== '' && $value !== '') $details[] = [$label, $value];
    }
    $options = [];
    foreach ((array) ($_POST['on'] ?? []) as $i => $oname) {
        $oname = mb_substr(trim((string) $oname), 0, 20);
        $values = array_values(array_unique(array_filter(array_map(fn($v) => mb_substr(trim($v), 0, 30), explode(',', (string) ($_POST['ov'][$i] ?? ''))), 'strlen')));
        if ($oname !== '' && count($values) >= 2) $options[] = ['name' => $oname, 'values' => array_slice($values, 0, 20)];
    }
    // keep the swatch colours an option already had (the form edits names and values only)
    foreach ($options as &$o) {
        foreach ($p ? product_options($p) : [] as $old) {
            if ($old['name'] === $o['name'] && !empty($old['swatches'])) {
                $sw = array_intersect_key($old['swatches'], array_flip($o['values']));
                if ($sw) $o['swatches'] = $sw;
            }
        }
    }
    unset($o);
    $price = post('seller_price') === '' ? null : max(0, (int) post('seller_price'));
    $stockQty = post('stock_qty') === '' ? null : max(0, (int) post('stock_qty'));
    $errors = [];
    if ($name === '') $errors[] = 'Add a product name.';
    if (!qv('SELECT 1 FROM categories WHERE id = ?', [$cat])) { if (!$draft) $errors[] = 'Choose a category.'; $cat = (string) qv('SELECT id FROM categories ORDER BY sort LIMIT 1'); }
    if (!$draft) {
        if ($blurb === '') $errors[] = 'Add a short description.';
        if (!$details) $errors[] = 'Add at least one detail, such as the material.';
        if (!$isAdmin && $price === null) $errors[] = 'Add your price to Xomexo.';
    }
    foreach ((array) ($_POST['on'] ?? []) as $i => $oname) {
        if (trim((string) $oname) !== '' && count(array_filter(explode(',', (string) ($_POST['ov'][$i] ?? '')), fn($v) => trim($v) !== '')) < 2) $errors[] = 'Give the option "' . trim((string) $oname) . '" at least two choices, separated by commas.';
    }

    $img = $p['img'] ?? '';
    if (!empty($_FILES['photo']['name'])) {
        try { $img = save_upload($_FILES['photo']); } catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
    } elseif ($img === '' && !$draft) {
        $errors[] = 'Add a main photo.';
    }
    $newExtras = [];
    $room = MAX_EXTRA_PHOTOS - ($p ? (int) qv('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$p['id']]) : 0) + count((array) ($_POST['drop_img'] ?? []));
    foreach (array_slice(uploaded_list('photos'), 0, max(0, $room)) as $f) {
        try { $newExtras[] = save_upload($f); } catch (RuntimeException $e) { $errors[] = $f['name'] . ': ' . $e->getMessage(); }
    }
    if ($errors) { foreach ($errors as $e) flash($e, 'err'); return null; }

    $imgPos = array_key_exists(post('img_pos'), IMG_POSITIONS) ? post('img_pos') : '50% 50%';
    $inStock = post('in_stock') === '1' ? 1 : 0;
    if ($isAdmin) {
        $status = array_key_exists(post('status'), PRODUCT_STATUSES) ? post('status') : 'pending';
        $tag = in_array(post('tag'), TAGS, true) ? post('tag') : null;
        $active = post('active') === '1' ? 1 : 0;
        $sort = (int) post('sort');
        $note = mb_substr(post('review_note'), 0, 400);
    } else {
        $status = $draft ? 'draft' : 'pending';     // every seller change is reviewed again
        $tag = $p['tag'] ?? null; $active = $p['active'] ?? 1; $sort = $p['sort'] ?? 0;
        $note = $p['review_note'] ?? '';
    }

    $colourVals = array_values(array_filter($options, fn($o) => $o['name'] === 'Colour'))[0]['values'] ?? [];
    $imgColour = in_array(post('img_colour'), $colourVals, true) ? post('img_colour') : '';
    $args = [$cat, $name, $blurb, $description, $imgColour, json_encode($details, JSON_UNESCAPED_UNICODE), json_encode($options, JSON_UNESCAPED_UNICODE), $img, $imgPos, $origin,
             $tag, $status, $active, $inStock, $stockQty, $price, $note, $sort];
    if ($p) {
        q("UPDATE products SET cat=?, name=?, blurb=?, description=?, img_colour=?, details=?, options=?, img=?, img_pos=?, origin=?, tag=?, status=?, active=?, in_stock=?, stock_qty=?, seller_price=?, review_note=?, sort=?, updated_at=datetime('now') WHERE id = ?",
          array_merge($args, [$p['id']]));
        $id = (int) $p['id'];
    } else {
        $slug = slugify($name); $base = $slug; $n = 2;
        while (qv('SELECT 1 FROM products WHERE slug = ?', [$slug])) $slug = $base . '-' . $n++;
        q('INSERT INTO products (cat, name, blurb, description, img_colour, details, options, img, img_pos, origin, tag, status, active, in_stock, stock_qty, seller_price, review_note, sort, slug, seller_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          array_merge($args, [$slug, $isAdmin ? null : (int) $user['id']]));
        $id = (int) db()->lastInsertId();
    }
    foreach ((array) ($_POST['drop_img'] ?? []) as $drop) q('DELETE FROM product_images WHERE id = ? AND product_id = ?', [(int) $drop, $id]);
    $sortAt = (int) qv('SELECT COALESCE(MAX(sort), 0) FROM product_images WHERE product_id = ?', [$id]);
    foreach ($newExtras as $x) q('INSERT INTO product_images (product_id, img, sort) VALUES (?, ?, ?)', [$id, $x, ++$sortAt]);
    foreach ((array) ($_POST['img_col'] ?? []) as $imgId => $col) {
        q('UPDATE product_images SET colour = ? WHERE id = ? AND product_id = ?', [in_array((string) $col, $colourVals, true) ? (string) $col : '', (int) $imgId, $id]);
    }

    if ($isAdmin) {
        $moq = post('bulk_moq') === '' ? null : max(2, min(10000, (int) post('bulk_moq')));
        $pct = post('bulk_pct') === '' ? null : max(0, min(90, (int) post('bulk_pct')));
        q('UPDATE products SET bulk_moq = ?, bulk_pct = ? WHERE id = ?', [$moq, $pct, $id]);
    }

    // prices (admin only): rebuilt from the form, per currency and size
    if ($isAdmin && isset($_POST['pr']) && is_array($_POST['pr'])) {
        $sizes = array_values(array_filter($options, fn($o) => $o['name'] === 'Size'))[0]['values'] ?? [];
        q('DELETE FROM product_prices WHERE product_id = ?', [$id]);
        foreach (currencies() as $cur => $names) {
            $given = is_array($_POST['pr'][$cur] ?? null) ? $_POST['pr'][$cur] : [];
            $was = is_array($_POST['pc'][$cur] ?? null) ? $_POST['pc'][$cur] : [];
            if ($sizes) {
                // a size added since the last save takes the price of the old single price, if there was one
                foreach ($sizes as $v) {
                    $pv = price_in((string) ($given[$v] ?? $given[''] ?? ''));
                    if ($pv !== null && $pv > 0) q('INSERT INTO product_prices (product_id, currency, variant, price, compare_at) VALUES (?,?,?,?,?)', [$id, $cur, $v, $pv, price_in((string) ($was[$v] ?? $was[''] ?? ''))]);
                }
            } else {
                $pv = price_in((string) ($given[''] ?? (reset($given) ?: '')));
                if ($pv !== null && $pv > 0) q('INSERT INTO product_prices (product_id, currency, variant, price, compare_at) VALUES (?,?,?,?,?)', [$id, $cur, '', $pv, price_in((string) ($was[''] ?? (reset($was) ?: '')))]);
            }
        }
    }

    if (!$isAdmin && !$draft) notify_mail('Product to review: ' . $name, "A seller submitted a product for review.\n\n" . cfg('site_url') . '/admin/product.php?id=' . $id . "\n");
    return $id;
}
