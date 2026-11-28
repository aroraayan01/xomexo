<?php
/* Review moderation. Approve honest reviews, good or bad; reject abuse,
   spam, personal details or reviews about something else. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$labels = ['pending' => 'To check', 'approved' => 'Published', 'rejected' => 'Rejected'];

if (is_post()) {
    csrf_check();
    $id = (int) post('id');
    if (post('go') === 'delete') { q('DELETE FROM reviews WHERE id = ?', [$id]); flash('Review deleted.'); }
    elseif (array_key_exists(post('go'), $labels)) { q('UPDATE reviews SET status = ? WHERE id = ?', [post('go'), $id]); flash('Review ' . strtolower($labels[post('go')]) . '.'); }
    redirect('/admin/reviews.php?s=' . urlencode(get('s', 'pending')));
}

$s = array_key_exists(get('s'), $labels) ? get('s') : 'pending';
$rows = q('SELECT r.*, p.name product, p.slug, c.email FROM reviews r JOIN products p ON p.id = r.product_id LEFT JOIN customers c ON c.id = r.customer_id WHERE r.status = ? ORDER BY r.id DESC LIMIT 300', [$s])->fetchAll();

portal_head('admin', 'Reviews', 'reviews', $u);
?>
<h1>Reviews</h1>
<p class="p-hint">Only customers whose order was delivered can write a review. Publish honest reviews, good or bad. Reject abuse, spam, phone numbers or reviews about something else.</p>
<div class="p-tabs"><?php foreach ($labels as $k => $v) echo '<a href="?s=' . $k . '"' . ($s === $k ? ' aria-current="page"' : '') . '>' . $v . ($k === 'pending' ? ' (' . (int) qv("SELECT COUNT(*) FROM reviews WHERE status = 'pending'") . ')' : '') . '</a>'; ?></div>
<?php if (!$rows): ?><div class="p-empty"><p>Nothing here.</p></div><?php endif; ?>
<?php foreach ($rows as $r): ?>
  <div class="p-card">
    <div class="p-head"><h2><span class="p-stars"><?= str_repeat('&#9733;', (int) $r['rating']) . '<span>' . str_repeat('&#9733;', 5 - (int) $r['rating']) . '</span>' ?></span> <?= h($r['title']) ?></h2><a class="p-link" href="/product.html?id=<?= h($r['slug']) ?>" target="_blank" rel="noopener"><?= h($r['product']) ?></a></div>
    <p><?= nl2br(h($r['body'])) ?></p>
    <p class="p-hint"><?= h($r['name']) ?><?= $r['email'] ? ' (' . h($r['email']) . ')' : '' ?> &middot; <?= h(nice_date($r['created_at'])) ?> &middot; verified purchase</p>
    <form method="post" class="p-row-actions" style="text-align:left"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
      <?php if ($r['status'] !== 'approved') echo '<button class="p-btn p-btn--sm" name="go" value="approved">Publish</button>'; ?>
      <?php if ($r['status'] !== 'rejected') echo '<button class="p-btn p-btn--sm p-btn--line" name="go" value="rejected">Reject</button>'; ?>
      <button class="p-btn p-btn--sm p-btn--danger" name="go" value="delete" onclick="return confirm('Delete this review for good?')">Delete</button>
    </form>
  </div>
<?php endforeach;
portal_foot($u);
