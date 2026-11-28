<?php
/* Spin & Win and scratch-card rewards. Every code is issued by the server,
   so a code that is not here is not real. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');

if (is_post()) {
    csrf_check();
    if (post('go') === 'void') { q("UPDATE rewards SET expires_at = datetime('now') WHERE code = ? AND used_order IS NULL", [strtoupper(post('code'))]); flash('Reward cancelled.'); }
    if (post('go') === 'spin') { set_setting('spin_enabled', post('on') === '1' ? '1' : '0'); flash(post('on') === '1' ? 'Spin & Win is on.' : 'Spin & Win is paused.'); }
    redirect('/admin/rewards.php' . (get('q') ? '?q=' . urlencode(get('q')) : ''));
}

$term = strtoupper(get('q'));
$rows = q("SELECT r.*, o.ref used_ref, f.ref from_ref, c.email FROM rewards r LEFT JOIN orders o ON o.id = r.used_order LEFT JOIN orders f ON f.id = r.from_order LEFT JOIN customers c ON c.id = r.customer_id" .
          ($term !== '' ? ' WHERE r.code LIKE ?' : '') . ' ORDER BY r.id DESC LIMIT 300', $term !== '' ? ["%$term%"] : [])->fetchAll();
$today = (int) qv("SELECT COUNT(*) FROM spins WHERE day = ?", [date('Y-m-d')]);
$wins = (int) qv("SELECT COUNT(*) FROM spins WHERE day = ? AND reward_id IS NOT NULL", [date('Y-m-d')]);
$used = (int) qv('SELECT COUNT(*) FROM rewards WHERE used_order IS NOT NULL');
$on = setting('spin_enabled') === '1';

portal_head('admin', 'Rewards', 'rewards', $u);
?>
<div class="p-head"><h1>Rewards</h1>
  <form class="p-search" method="get"><input name="q" value="<?= h($term) ?>" placeholder="Look up a code, e.g. XO-AB12"><button class="p-btn p-btn--line" type="submit">Look up</button></form>
</div>
<div class="p-stats">
  <div class="p-stat"><b><?= $today ?></b><span>Spins today</span></div>
  <div class="p-stat"><b><?= $wins ?></b><span>Prizes won today</span></div>
  <div class="p-stat"><b><?= $used ?></b><span>Rewards used on orders</span></div>
  <form method="post" class="p-stat"><?= csrf_field() ?><input type="hidden" name="go" value="spin"><input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>">
    <b><?= $on ? 'On' : 'Paused' ?></b><span>Spin &amp; Win &middot; <button class="link-plain" type="submit"><?= $on ? 'Pause it' : 'Turn it on' ?></button></span></form>
</div>
<p class="p-hint">A reward is added to the customer's next order automatically (one per order). Honour it when you confirm that order. Prize odds live in <code>app/bootstrap.php</code> (WHEEL, SCRATCH).</p>
<?php if (!$rows): ?><div class="p-empty"><p><?= $term ? 'No reward with that code. It is not a real Xomexo code.' : 'No rewards yet.' ?></p></div><?php else: ?>
<table class="p-table">
  <thead><tr><th>Code</th><th>Prize</th><th>From</th><th>Customer</th><th>Issued</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
      $expired = strtotime($r['expires_at'] . ' UTC') <= time();
      $state = $r['used_ref'] ? 'Used on <a class="p-link" href="/admin/order.php?ref=' . h($r['used_ref']) . '">' . h($r['used_ref']) . '</a>' : ($expired ? 'Expired' : 'Unused, till ' . h(date('j M', strtotime($r['expires_at'] . ' UTC')))); ?>
    <tr><td><b><?= h($r['code']) ?></b></td><td><?= h($r['label']) ?></td>
      <td><?= $r['source'] === 'spin' ? 'Spin & Win' : 'Scratch card' . ($r['from_ref'] ? ' (' . h($r['from_ref']) . ')' : '') ?></td>
      <td><?= h($r['email'] ?? 'Guest') ?></td><td><?= h(nice_date($r['created_at'])) ?></td><td><?= $state ?></td>
      <td><?php if (!$r['used_ref'] && !$expired): ?><form method="post" onsubmit="return confirm('Cancel this reward?')"><?= csrf_field() ?><input type="hidden" name="code" value="<?= h($r['code']) ?>"><button class="p-btn p-btn--sm p-btn--line" name="go" value="void">Cancel</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif;
portal_foot($u);
