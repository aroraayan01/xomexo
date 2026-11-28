<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');

if (is_post()) {
    csrf_check();
    $name = mb_substr(post('name'), 0, 40);
    $tint = preg_match('/^#[0-9a-fA-F]{6}$/', post('tint')) ? post('tint') : '#eef1ff';
    if (post('go') === 'add') {
        $id = substr(slugify($name), 0, 20);
        if ($name === '' || qv('SELECT 1 FROM categories WHERE id = ?', [$id])) flash('Give the category a new, unique name.', 'err');
        else { q('INSERT INTO categories (id, name, tint, sort) VALUES (?, ?, ?, ?)', [$id, $name, $tint, (int) post('sort')]); flash('Category added. It appears on the store once it has a live product.'); }
    } elseif (post('go') === 'save') {
        if ($name !== '') { q('UPDATE categories SET name = ?, tint = ?, sort = ? WHERE id = ?', [$name, $tint, (int) post('sort'), post('id')]); flash('Category saved.'); }
    } elseif (post('go') === 'delete') {
        if (qv('SELECT 1 FROM products WHERE cat = ?', [post('id')])) flash('Move or delete its products first.', 'err');
        else { q('DELETE FROM categories WHERE id = ?', [post('id')]); flash('Category deleted.'); }
    }
    redirect('/admin/categories.php');
}

$cats = q('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.cat = c.id) n, (SELECT COUNT(*) FROM products p WHERE p.cat = c.id AND p.status = \'approved\' AND p.active = 1) live FROM categories c ORDER BY sort, name')->fetchAll();

portal_head('admin', 'Categories', 'categories', $u);
?>
<h1>Categories</h1>
<p class="p-hint">The colour is the background behind the category photo on the home page. Lower sort numbers show first.</p>
<table class="p-table">
  <thead><tr><th>Name</th><th>Colour</th><th>Sort</th><th>Products</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($cats as $c): ?>
    <?php $f = 'cat-' . h($c['id']); ?>
    <tr>
      <td><input form="<?= $f ?>" name="name" value="<?= h($c['name']) ?>" maxlength="40" required></td>
      <td><input form="<?= $f ?>" name="tint" type="color" value="<?= h($c['tint']) ?>"></td>
      <td><input form="<?= $f ?>" name="sort" type="number" value="<?= (int) $c['sort'] ?>" class="p-num"></td>
      <td><?= (int) $c['live'] ?> live of <?= (int) $c['n'] ?></td>
      <td class="p-row-actions"><form id="<?= $f ?>" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= h($c['id']) ?>">
        <button class="p-btn p-btn--sm" name="go" value="save">Save</button><?php if (!$c['n']) echo ' <button class="p-btn p-btn--sm p-btn--line" name="go" value="delete">Delete</button>'; ?></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<div class="p-card"><h2>Add a category</h2>
  <form method="post" class="p-form p-inline"><?= csrf_field() ?>
    <label>Name<input name="name" maxlength="40" required></label>
    <label>Colour<input name="tint" type="color" value="#eef1ff"></label>
    <label>Sort<input name="sort" type="number" value="<?= count($cats) ?>" class="p-num"></label>
    <button class="p-btn" name="go" value="add">Add category</button>
  </form>
</div>
<?php portal_foot($u);
