<?php
/* Festivals & seasons: the homepage dresses itself for the festival (or the
   shaadi season) by date: banner photo, headline, the notice at the top, and a
   festive edit of products. Festival dates move every year, so check the
   coming year's dates here and use "Copy to next year" to plan ahead. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$today = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$fields = ['name', 'type', 'kind', 'priority', 'show_from', 'starts', 'day', 'show_until', 'sale_from', 'sale_until', 'headline', 'announce', 'sale_headline', 'sale_announce', 'edit_title', 'link1_label', 'link1_url', 'link2_label', 'link2_url', 'image', 'products'];
const SALE_DAYS = 15;
$isDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);

if (is_post()) {
    csrf_check();
    $go = post('go');
    $id = (int) post('id');
    if ($go === 'toggle') { q('UPDATE festivals SET active = 1 - active WHERE id = ?', [$id]); flash('Updated.'); redirect('/admin/festivals.php'); }
    if ($go === 'delete') { q('DELETE FROM festivals WHERE id = ?', [$id]); flash('Deleted.'); redirect('/admin/festivals.php'); }
    if ($go === 'copy') {
        $f = q1('SELECT * FROM festivals WHERE id = ?', [$id]);
        if ($f) {
            $plus = fn($d) => $d ? date('Y-m-d', strtotime($d . ' +1 year')) : null;
            $slug = preg_replace('/-\d{4}(-\d{2})?$/', '', $f['slug']) . '-' . substr($plus($f['day'] ?: $f['show_from']), 0, $f['kind'] === 'season' ? 7 : 4);
            $base = $slug; $n = 2;
            while (qv('SELECT 1 FROM festivals WHERE slug = ?', [$slug])) $slug = $base . '-' . $n++;
            q('INSERT INTO festivals (slug, type, name, kind, priority, show_from, starts, day, show_until, sale_from, sale_until, headline, announce, sale_headline, sale_announce, edit_title, link1_label, link1_url, link2_label, link2_url, image, products, active)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)',
              [$slug, $f['type'], $f['name'], $f['kind'], $f['priority'], $plus($f['show_from']), $plus($f['starts']), $plus($f['day']), $plus($f['show_until']), $plus($f['sale_from']), $plus($f['sale_until']),
               $f['headline'], $f['announce'], $f['sale_headline'], $f['sale_announce'], $f['edit_title'], $f['link1_label'], $f['link1_url'], $f['link2_label'], $f['link2_url'], $f['image'], $f['products']]);
            flash('Copied to next year, switched off. Festival dates move every year: set the right dates, then switch it on.', 'warn');
            redirect('/admin/festivals.php?edit=' . (int) db()->lastInsertId());
        }
    }
    if ($go === 'save') {
        $v = [];
        foreach ($fields as $k) $v[$k] = mb_substr(post($k), 0, $k === 'products' ? 2000 : 200);
        $v['products'] = implode(',', array_map('strval', (array) ($_POST['product'] ?? [])));
        $v['kind'] = $v['kind'] === 'season' ? 'season' : 'festival';
        $v['priority'] = (string) max(0, min(100, (int) $v['priority']));
        $v['day'] = $isDate($v['day']) ? $v['day'] : null;
        $v['starts'] = $isDate($v['starts']) ? $v['starts'] : $v['day'];
        if ($v['kind'] === 'season') { $v['starts'] = null; $v['sale_from'] = null; $v['sale_until'] = null; }
        elseif (post('no_sale') === '1') { $v['sale_from'] = null; $v['sale_until'] = null; }
        elseif (!$isDate((string) $v['sale_from']) || !$isDate((string) $v['sale_until'])) {
            // the sale: the 15 days before the festival starts
            if ($v['starts']) { $v['sale_from'] = date('Y-m-d', strtotime($v['starts'] . ' -' . SALE_DAYS . ' days')); $v['sale_until'] = date('Y-m-d', strtotime($v['starts'] . ' -1 day')); }
            else { $v['sale_from'] = null; $v['sale_until'] = null; }
        }
        // the campaign starts with its sale
        if ($v['sale_from'] && $isDate($v['show_from']) && $v['sale_from'] < $v['show_from']) $v['show_from'] = $v['sale_from'];
        foreach (['link1_url', 'link2_url'] as $k) if ($v[$k] !== '' && !preg_match('#^(\#|/|https?://|[a-z0-9-]+\.html)#i', $v[$k])) $v[$k] = '';
        $err = [];
        if ($v['name'] === '' || $v['headline'] === '') $err[] = 'Add a name and a headline.';
        if (!$isDate($v['show_from']) || !$isDate($v['show_until']) || $v['show_from'] > $v['show_until']) $err[] = 'Set "show from" and "show until" dates, in that order.';
        if (!empty($_FILES['photo']['name'])) {
            try { $v['image'] = save_upload($_FILES['photo'], 2000); } catch (RuntimeException $e) { $err[] = $e->getMessage(); }
        }
        if ($err) { foreach ($err as $e) flash($e, 'err'); redirect('/admin/festivals.php?edit=' . ($id ?: 'new')); }
        if ($id) {
            q('UPDATE festivals SET ' . implode(', ', array_map(fn($k) => "$k = ?", $fields)) . ' WHERE id = ?', array_merge(array_values($v), [$id]));
        } else {
            $slug = slugify($v['name']) . '-' . substr($v['day'] ?: $v['show_from'], 0, 4); $base = $slug; $n = 2;
            while (qv('SELECT 1 FROM festivals WHERE slug = ?', [$slug])) $slug = $base . '-' . $n++;
            q('INSERT INTO festivals (slug, ' . implode(', ', $fields) . ') VALUES (?' . str_repeat(', ?', count($fields)) . ')', array_merge([$slug], array_values($v)));
        }
        flash('Saved.');
        redirect('/admin/festivals.php');
    }
}

$now = season_for($today);
$next = q("SELECT * FROM festivals WHERE active = 1 AND kind = 'festival' AND show_from > ? ORDER BY show_from LIMIT 1", [$today])->fetch() ?: null;
$view = in_array(get('view'), ['past', 'all'], true) ? get('view') : 'upcoming';
$rows = q('SELECT * FROM festivals' . ($view === 'upcoming' ? ' WHERE show_until >= ?' : ($view === 'past' ? ' WHERE show_until < ?' : '')) . ' ORDER BY show_from' . ($view === 'past' ? ' DESC' : ''),
          $view === 'all' ? [] : [$today])->fetchAll();
$editing = get('edit') === 'new' ? [] : (get('edit') !== '' ? q1('SELECT * FROM festivals WHERE id = ?', [(int) get('edit')]) : null);
$images = array_map(fn($p) => 'assets/img/fest/' . basename($p), glob(XO_ROOT . '/assets/img/fest/*.jpg') ?: []);
$live = q("SELECT slug, name FROM products WHERE status = 'approved' AND active = 1 ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);

portal_head('admin', 'Festivals & seasons', 'festivals', $u);
?>
<div class="p-head"><h1>Festivals &amp; seasons</h1><a class="p-btn" href="?edit=new">Add a festival</a></div>
<p class="p-hint">The homepage dresses itself by date: banner photo and headline, the notice at the top, and a festive edit of products. Every festival has a <b>sale for the <?= SALE_DAYS ?> days before it starts</b>; orders placed then are marked with the sale so you quote sale prices. <b>When two collide:</b> a festival on its own days always shows; otherwise the bigger festival (higher size) gets the spot, then the nearer one. The shaadi season shows only when nothing else does. Dates are India time. Hindu festivals follow the lunar calendar and Eid depends on the moon, so check each year's dates.</p>
<div class="p-stats">
  <div class="p-stat p-stat--hot"><b><?= $now ? h($now['name']) . ($now['mode'] === 'sale' ? ' sale' : '') : 'Nothing' ?></b><span>Showing today<?= $now ? ', until ' . h(date('j M', strtotime($now['mode'] === 'sale' ? $now['sale_until'] : $now['show_until']))) : '' ?></span></div>
  <div class="p-stat"><b><?= $next ? h($next['name']) : 'None planned' ?></b><span><?= $next ? 'Next, from ' . h(date('j M Y', strtotime($next['show_from']))) : 'Add next year\'s festivals' ?></span></div>
  <div class="p-stat"><b><?= h((string) qv('SELECT MAX(show_until) FROM festivals WHERE active = 1') ? date('M Y', strtotime((string) qv('SELECT MAX(show_until) FROM festivals WHERE active = 1'))) : '-') ?></b><span>Calendar planned until</span></div>
</div>

<?php if ($editing !== null): $f = $editing + array_fill_keys($fields, '') + ['id' => 0, 'kind' => 'festival', 'priority' => 50]; $chosen = array_filter(explode(',', (string) $f['products'])); ?>
<div class="p-card" id="form"><h2><?= $f['id'] ? 'Edit ' . h($f['name']) : 'Add a festival' ?></h2>
  <form method="post" enctype="multipart/form-data" class="p-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
    <div class="p-grid">
      <label>Name<input name="name" value="<?= h($f['name']) ?>" required maxlength="80" placeholder="e.g. Diwali"></label>
      <label>Kind<select name="kind"><option value="festival"<?= $f['kind'] === 'festival' ? ' selected' : '' ?>>Festival</option><option value="season"<?= $f['kind'] === 'season' ? ' selected' : '' ?>>Season (shows only when no festival does)</option></select></label>
      <label>Show from<input name="show_from" type="date" value="<?= h($f['show_from']) ?>" required><small>When the homepage switches to it, usually 1 to 3 weeks before.</small></label>
      <label>Show until<input name="show_until" type="date" value="<?= h($f['show_until']) ?>" required></label>
      <label>First day of the festival<input name="starts" type="date" value="<?= h($f['starts']) ?>"><small>e.g. Dhanteras for Diwali, day one for Navratri. The sale ends the day before.</small></label>
      <label>Main festival day<input name="day" type="date" value="<?= h($f['day']) ?>"><small>Leave empty for a season.</small></label>
      <label>Sale from<input name="sale_from" type="date" value="<?= h($f['sale_from']) ?>"><small>Leave both sale dates empty and they are set to the <?= SALE_DAYS ?> days before the first day.</small></label>
      <label>Sale until<input name="sale_until" type="date" value="<?= h($f['sale_until']) ?>"></label>
      <label class="p-check full"><input type="checkbox" name="no_sale" value="1"<?= $f['id'] && !$f['sale_from'] && $f['kind'] !== 'season' ? ' checked' : '' ?>> No sale for this festival</label>
      <label>Size<input name="priority" type="number" min="0" max="100" value="<?= (int) $f['priority'] ?>"><small>The bigger festival gets the spot in a collision. Diwali 100, Navratri 90, Holi 85, Eid and Rakhi 80, Christmas 75.</small></label>
      <label class="full">Banner headline<input name="headline" value="<?= h($f['headline']) ?>" required maxlength="80" placeholder="e.g. Diwali gifts and decor"></label>
      <label class="full">Notice at the top of every page<input name="announce" value="<?= h($f['announce']) ?>" maxlength="120" placeholder="e.g. Happy Diwali: gifts and decor, checked by hand"><small>Shown on the festival days themselves.</small></label>
      <label>Sale headline<input name="sale_headline" value="<?= h($f['sale_headline']) ?>" maxlength="80" placeholder="e.g. The Diwali sale"></label>
      <label>Sale notice<input name="sale_announce" value="<?= h($f['sale_announce']) ?>" maxlength="120" placeholder="e.g. Diwali sale: special prices on every order till {until}"><small><code>{until}</code> becomes the last sale day.</small></label>
      <label>First link text<input name="link1_label" value="<?= h($f['link1_label']) ?>" maxlength="40"></label>
      <label>First link goes to<input name="link1_url" value="<?= h($f['link1_url']) ?>" maxlength="200"><small><code>#festive</code> scrolls to the festive edit.</small></label>
      <label>Second link text<input name="link2_label" value="<?= h($f['link2_label']) ?>" maxlength="40"></label>
      <label>Second link goes to<input name="link2_url" value="<?= h($f['link2_url']) ?>" maxlength="200"></label>
      <label>Banner photo<select name="image"><?php foreach ($images as $img) echo '<option' . ($img === $f['image'] ? ' selected' : '') . '>' . h($img) . '</option>'; if ($f['image'] && !in_array($f['image'], $images, true)) echo '<option selected>' . h($f['image']) . '</option>'; ?></select></label>
      <label>Or upload a new one<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"><small>Wide, at least 1600px across, with room for text at the bottom.</small></label>
      <label class="full">Festive edit title<input name="edit_title" value="<?= h($f['edit_title']) ?>" maxlength="60" placeholder="e.g. The Diwali edit"></label>
      <fieldset class="full"><legend>Products in the festive edit (up to 8 show)</legend><div class="p-chips"><?php foreach ($live as $slug => $name) echo '<label><input type="checkbox" name="product[]" value="' . h($slug) . '"' . (in_array($slug, $chosen, true) ? ' checked' : '') . '> ' . h($name) . '</label>'; ?></div></fieldset>
      <input type="hidden" name="type" value="<?= h($f['type']) ?>"><input type="hidden" name="products" value="">
    </div>
    <div class="p-actions"><button class="p-btn" name="go" value="save">Save</button><a class="p-btn p-btn--line" href="/admin/festivals.php">Cancel</a></div>
  </form>
</div>
<?php endif; ?>

<div class="p-tabs">
  <?php foreach (['upcoming' => 'Now and upcoming', 'past' => 'Past', 'all' => 'All'] as $k => $v) echo '<a href="?view=' . $k . '"' . ($view === $k ? ' aria-current="page"' : '') . '>' . $v . '</a>'; ?>
</div>
<table class="p-table">
  <thead><tr><th></th><th>Festival</th><th>Size</th><th>Sale</th><th>Festival days</th><th>Edit</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
      $state = !$r['active'] ? 'Off' : ($r['show_until'] < $today ? 'Past' : ($r['show_from'] > $today ? 'Upcoming' : ($now && $now['id'] === $r['id'] ? ($now['mode'] === 'sale' ? 'Sale on now' : 'Showing now') : 'Overlapped')));
      $n = count(array_filter(explode(',', $r['products']))); ?>
    <tr<?= in_array($state, ['Showing now', 'Sale on now'], true) ? ' class="p-row-hot"' : '' ?>>
      <td><?php if ($r['image']) echo '<img class="p-thumb" src="/' . h($r['image']) . '" alt="">'; ?></td>
      <td><b><?= h($r['name']) ?></b><br><small><?= h($r['headline']) ?><?= $r['kind'] === 'season' ? ' &middot; season' : '' ?></small></td>
      <td><?= (int) $r['priority'] ?></td>
      <td><?= $r['sale_from'] ? h(date('j M', strtotime($r['sale_from']))) . ' to ' . h(date('j M', strtotime($r['sale_until']))) : '-' ?></td>
      <td><?php $first = $r['kind'] === 'season' ? $r['show_from'] : ($r['starts'] ?: $r['day']);
        echo h(date('j M', strtotime((string) $first))) . ($r['show_until'] !== $first ? ' to ' . h(date('j M', strtotime($r['show_until']))) : '') . ' ' . h(date('Y', strtotime($r['show_until']))); ?></td>
      <td><?= $n ?> product<?= $n === 1 ? '' : 's' ?></td>
      <td><span class="badge badge--<?= ['Sale on now' => 'confirmed', 'Showing now' => 'confirmed', 'Upcoming' => 'new', 'Off' => 'cancelled', 'Overlapped' => 'quoted'][$state] ?? 'delivered' ?>"><?= $state ?></span></td>
      <td class="p-row-actions">
        <a class="p-btn p-btn--sm p-btn--line" href="/?season=<?= h($r['slug']) ?>" target="_blank" rel="noopener">Preview</a>
        <a class="p-btn p-btn--sm p-btn--line" href="?edit=<?= (int) $r['id'] ?>#form">Edit</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button class="p-btn p-btn--sm p-btn--line" name="go" value="copy" title="Copy to next year">Copy to next year</button>
          <button class="p-btn p-btn--sm p-btn--line" name="go" value="toggle"><?= $r['active'] ? 'Switch off' : 'Switch on' ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php portal_foot($u);
