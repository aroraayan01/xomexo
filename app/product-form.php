<?php
/* The product form, shared by the seller portal and the admin portal.
   Sellers: anything they save goes to "Waiting for review" (or stays a draft),
   and only an admin can make it live. Admins: can set status, tag, visibility. */

const IMG_POSITIONS = ['50% 50%' => 'Centre', '50% 25%' => 'Top', '50% 75%' => 'Bottom', '25% 50%' => 'Left', '75% 50%' => 'Right'];

function product_details(array $p): array
{
    $d = json_decode($p['details'] ?? '[]', true);
    return is_array($d) ? $d : [];
}

function product_form(?array $p, string $area): void
{
    $p = $p ?? ['name' => '', 'cat' => '', 'blurb' => '', 'details' => '[]', 'img' => '', 'img_pos' => '50% 50%', 'tag' => null,
                'status' => 'draft', 'active' => 1, 'in_stock' => 1, 'seller_price' => null, 'review_note' => '', 'sort' => 0, 'id' => null];
    $isAdmin = $area === 'admin';
    $cats = q('SELECT id, name FROM categories ORDER BY sort, name')->fetchAll();
    $details = product_details($p);
    while (count($details) < 5) $details[] = ['', ''];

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
    echo '</div></div>';

    echo '<div class="p-card"><h2>Details</h2><p class="p-hint">Material, size, care and so on. The first line shows on the product card.</p><div class="p-details">';
    foreach ($details as $i => $d) {
        echo '<input name="dl[]" placeholder="' . ($i === 0 ? 'e.g. Material' : 'Label') . '" value="' . h($d[0] ?? '') . '" maxlength="40"' . ($i === 0 ? ' required' : '') . '>';
        echo '<input name="dv[]" placeholder="' . ($i === 0 ? 'e.g. Copper' : 'Value') . '" value="' . h($d[1] ?? '') . '" maxlength="120"' . ($i === 0 ? ' required' : '') . '>';
    }
    echo '</div></div>';

    echo '<div class="p-card"><h2>Photo</h2><div class="p-photo">';
    if ($p['img']) echo '<img src="/' . h($p['img']) . '" alt="" style="object-position:' . h($p['img_pos']) . '">';
    echo '<div><label>' . ($p['img'] ? 'Replace photo' : 'Product photo') . '<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"' . ($p['img'] ? '' : ' required') . '></label>';
    echo '<p class="p-hint">A clear, real photo of the product, at least 400 x 400 pixels. It is shown square, so keep the product near the middle.</p>';
    echo '<label>Keep in view when cropped<select name="img_pos">';
    foreach (IMG_POSITIONS as $k => $v) echo '<option value="' . h($k) . '"' . ($k === $p['img_pos'] ? ' selected' : '') . '>' . $v . '</option>';
    echo '</select></label></div></div></div>';

    echo '<div class="p-card"><h2>Availability</h2><label class="p-check"><input type="checkbox" name="in_stock" value="1"' . ($p['in_stock'] ? ' checked' : '') . '> In stock</label>';
    if ($isAdmin) {
        echo '<div class="p-grid">';
        echo '<label>Status<select name="status">';
        foreach (PRODUCT_STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($k === $p['status'] ? ' selected' : '') . '>' . $v . '</option>';
        echo '</select></label>';
        echo '<label>Label on the store<select name="tag"><option value="">None</option>';
        foreach (TAGS as $t) echo '<option' . ($t === $p['tag'] ? ' selected' : '') . '>' . $t . '</option>';
        echo '</select></label>';
        echo '<label>Sort order<input name="sort" type="number" value="' . h($p['sort']) . '"><small>Lower numbers show first.</small></label>';
        echo '<label class="p-check"><input type="checkbox" name="active" value="1"' . ($p['active'] ? ' checked' : '') . '> Show on the store when live</label>';
        echo '<label class="full">Note to the seller<textarea name="review_note" rows="2" maxlength="400">' . h($p['review_note']) . '</textarea><small>Shown to the seller when the status is "Changes needed".</small></label>';
        echo '</div>';
    }
    echo '</div>';

    echo '<div class="p-actions">';
    if ($isAdmin) echo '<button class="p-btn" type="submit" name="go" value="save">Save product</button>';
    else echo '<button class="p-btn" type="submit" name="go" value="submit">Submit for review</button><button class="p-btn p-btn--line" type="submit" name="go" value="draft" formnovalidate>Save as draft</button>';
    echo '</div></form>';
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
    $details = [];
    foreach ((array) ($_POST['dl'] ?? []) as $i => $label) {
        $label = mb_substr(trim((string) $label), 0, 40);
        $value = mb_substr(trim((string) ($_POST['dv'][$i] ?? '')), 0, 120);
        if ($label !== '' && $value !== '') $details[] = [$label, $value];
    }
    $price = post('seller_price') === '' ? null : max(0, (int) post('seller_price'));
    $errors = [];
    if ($name === '') $errors[] = 'Add a product name.';
    if (!qv('SELECT 1 FROM categories WHERE id = ?', [$cat])) { if (!$draft) $errors[] = 'Choose a category.'; $cat = (string) qv('SELECT id FROM categories ORDER BY sort LIMIT 1'); }
    if (!$draft) {
        if ($blurb === '') $errors[] = 'Add a short description.';
        if (!$details) $errors[] = 'Add at least one detail, such as the material.';
        if (!$isAdmin && $price === null) $errors[] = 'Add your price to Xomexo.';
    }

    $img = $p['img'] ?? '';
    if (!empty($_FILES['photo']['name'])) {
        try { $img = save_upload($_FILES['photo']); } catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
    } elseif ($img === '' && !$draft) {
        $errors[] = 'Add a photo.';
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

    $args = [$cat, $name, $blurb, json_encode($details, JSON_UNESCAPED_UNICODE), $img, $imgPos, $tag, $status, $active, $inStock, $price, $note, $sort];
    if ($p) {
        q("UPDATE products SET cat=?, name=?, blurb=?, details=?, img=?, img_pos=?, tag=?, status=?, active=?, in_stock=?, seller_price=?, review_note=?, sort=?, updated_at=datetime('now') WHERE id = ?",
          array_merge($args, [$p['id']]));
        return (int) $p['id'];
    }
    $slug = slugify($name); $base = $slug; $n = 2;
    while (qv('SELECT 1 FROM products WHERE slug = ?', [$slug])) $slug = $base . '-' . $n++;
    $seller = $isAdmin ? null : (int) $user['id'];
    q('INSERT INTO products (cat, name, blurb, details, img, img_pos, tag, status, active, in_stock, seller_price, review_note, sort, slug, seller_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      array_merge($args, [$slug, $seller]));
    $id = (int) db()->lastInsertId();
    if (!$isAdmin && !$draft) notify_mail('New product to review: ' . $name, "A seller submitted a product for review.\n\n" . cfg('site_url') . '/admin/product.php?id=' . $id . "\n");
    return $id;
}
