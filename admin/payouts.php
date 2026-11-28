<?php
/* What each seller has earned (their price x units, on delivered orders),
   what has been paid, and what is due. Payouts are recorded here after
   paying the seller outside the site (bank transfer or UPI). */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');

if (is_post()) {
    csrf_check();
    if (post('go') === 'add') {
        $amount = (int) post('amount');
        $sid = (int) post('seller_id');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('paid_on')) ? post('paid_on') : date('Y-m-d');
        if ($amount <= 0 || !qv("SELECT 1 FROM users WHERE id = ? AND role = 'seller'", [$sid])) flash('Choose a seller and an amount.', 'err');
        else {
            q('INSERT INTO seller_payouts (seller_id, amount, reference, note, paid_on, created_by) VALUES (?, ?, ?, ?, ?, ?)', [$sid, $amount, mb_substr(post('reference'), 0, 80), mb_substr(post('note'), 0, 200), $date, $u['id']]);
            flash('Payout recorded.');
        }
    }
    if (post('go') === 'delete') { q('DELETE FROM seller_payouts WHERE id = ?', [(int) post('id')]); flash('Payout removed.'); }
    redirect('/admin/payouts.php' . (get('seller') ? '?seller=' . (int) get('seller') : ''));
}

$rows = q("SELECT u.id, s.business_name,
             (SELECT COALESCE(SUM(i.qty * COALESCE(i.seller_price, 0)), 0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.seller_id = u.id AND o.status = 'delivered') earned,
             (SELECT COALESCE(SUM(i.qty * COALESCE(i.seller_price, 0)), 0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.seller_id = u.id AND o.status IN ('confirmed', 'shipped')) pipeline,
             (SELECT COALESCE(SUM(amount), 0) FROM seller_payouts p WHERE p.seller_id = u.id) paid
           FROM users u JOIN sellers s ON s.user_id = u.id WHERE u.role = 'seller' AND u.status <> 'rejected' ORDER BY s.business_name")->fetchAll();
$sel = (int) get('seller');
$history = q('SELECT p.*, s.business_name, a.name by_name FROM seller_payouts p JOIN sellers s ON s.user_id = p.seller_id LEFT JOIN users a ON a.id = p.created_by' . ($sel ? ' WHERE p.seller_id = ?' : '') . ' ORDER BY p.paid_on DESC, p.id DESC LIMIT 200', $sel ? [$sel] : [])->fetchAll();

portal_head('admin', 'Seller payouts', 'payouts', $u);
?>
<h1>Seller payouts</h1>
<p class="p-hint">Earned = the seller's price &times; units, on <b>delivered</b> orders. In progress = confirmed or shipped, not yet delivered. Pay sellers by bank transfer or UPI, then record it here; sellers see the same statement in their Seller Hub.</p>
<?php if (!$rows): ?><div class="p-empty"><p>No sellers yet.</p></div><?php else: ?>
<table class="p-table">
  <thead><tr><th>Seller</th><th>Earned</th><th>Paid</th><th>Due</th><th>In progress</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $due = (int) $r['earned'] - (int) $r['paid']; ?>
    <tr<?= $due > 0 ? ' class="p-row-hot"' : '' ?>><td><a class="p-link" href="/admin/seller.php?id=<?= (int) $r['id'] ?>"><?= h($r['business_name']) ?></a></td>
      <td><?= rupees((int) $r['earned']) ?></td><td><?= rupees((int) $r['paid']) ?></td><td><b><?= rupees($due) ?></b></td><td><?= rupees((int) $r['pipeline']) ?></td>
      <td><a class="p-link" href="?seller=<?= (int) $r['id'] ?>">History</a></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<div class="p-card"><h2>Record a payout</h2>
  <form method="post" class="p-form p-inline"><?= csrf_field() ?>
    <label>Seller<select name="seller_id" required><option value="">Select</option><?php foreach ($rows as $r) echo '<option value="' . (int) $r['id'] . '"' . ($sel === (int) $r['id'] ? ' selected' : '') . '>' . h($r['business_name']) . '</option>'; ?></select></label>
    <label>Amount (&#8377;)<input name="amount" type="number" min="1" required class="p-num"></label>
    <label>Paid on<input name="paid_on" type="date" value="<?= date('Y-m-d') ?>"></label>
    <label>UTR / reference<input name="reference" maxlength="80"></label>
    <label class="p-grow">Note<input name="note" maxlength="200" placeholder="e.g. November orders"></label>
    <button class="p-btn" name="go" value="add">Record payout</button>
  </form>
</div>
<?php endif; ?>
<div class="p-card"><h2>Payout history<?= $sel ? ' &middot; ' . h($history[0]['business_name'] ?? '') . ' <a class="p-link" href="/admin/payouts.php">(all sellers)</a>' : '' ?></h2>
  <?php if (!$history): ?><p class="p-hint">No payouts recorded yet.</p><?php else: ?>
  <table class="p-table p-table--plain"><thead><tr><th>Paid on</th><th>Seller</th><th>Amount</th><th>Reference</th><th>Note</th><th>By</th><th></th></tr></thead><tbody>
  <?php foreach ($history as $p): ?>
    <tr><td><?= h(date('j M Y', strtotime($p['paid_on']))) ?></td><td><?= h($p['business_name']) ?></td><td><?= rupees((int) $p['amount']) ?></td><td><?= h($p['reference']) ?></td><td><?= h($p['note']) ?></td><td><?= h($p['by_name'] ?? '') ?></td>
      <td><form method="post" onsubmit="return confirm('Remove this payout record?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="p-btn p-btn--sm p-btn--line" name="go" value="delete">Remove</button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table><?php endif; ?>
</div>
<?php portal_foot($u);
