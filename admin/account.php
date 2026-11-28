<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$newPass = null;

if (is_post()) {
    csrf_check();
    if (post('go') === 'password') {
        if (!password_verify(post('current'), $u['password_hash'])) flash('Your current password is not right.', 'err');
        elseif ($e = password_problem(post('new'))) flash($e, 'err');
        elseif (post('new') !== post('new2')) flash('The two new passwords do not match.', 'err');
        else { q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash(post('new'), PASSWORD_DEFAULT), $u['id']]); flash('Password changed.'); }
        redirect('/admin/account.php');
    }
    if (post('go') === 'add') {
        $email = strtolower(mb_substr(post('email'), 0, 120));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || post('name') === '') flash('Add a name and a valid email.', 'err');
        elseif (qv('SELECT 1 FROM users WHERE email = ?', [$email])) flash('That email already has an account.', 'err');
        else {
            $newPass = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Kx'), '=');
            q("INSERT INTO users (role, email, password_hash, name, status) VALUES ('admin', ?, ?, ?, 'active')", [$email, password_hash($newPass, PASSWORD_DEFAULT), mb_substr(post('name'), 0, 80)]);
            flash('Admin added. Give them the password below; they should change it after signing in.');
        }
    }
    if (post('go') === 'remove' && (int) post('id') !== (int) $u['id']) {
        q("UPDATE users SET status = 'suspended' WHERE id = ? AND role = 'admin'", [(int) post('id')]);
        flash('Admin access removed.');
        redirect('/admin/account.php');
    }
}
$admins = q("SELECT id, name, email, status, last_login FROM users WHERE role = 'admin' ORDER BY id")->fetchAll();

portal_head('admin', 'My Account', 'account', $u);
?>
<h1>My Account</h1>
<?php if ($newPass): ?><div class="flash flash--warn">Password for <b><?= h(post('email')) ?></b>: <code class="p-code"><?= h($newPass) ?></code> &middot; shown once only.</div><?php endif; ?>
<div class="p-cols">
  <div class="p-card"><h2>Change your password</h2>
    <form method="post" class="p-form"><?= csrf_field() ?>
      <label>Current password<input name="current" type="password" autocomplete="current-password" required></label>
      <label>New password<input name="new" type="password" autocomplete="new-password" minlength="10" required></label>
      <label>New password again<input name="new2" type="password" autocomplete="new-password" minlength="10" required></label>
      <button class="p-btn" name="go" value="password">Change password</button>
    </form>
  </div>
  <div class="p-card"><h2>Admins</h2>
    <table class="p-table p-table--plain"><tbody>
    <?php foreach ($admins as $a): ?>
      <tr><td><b><?= h($a['name']) ?></b><br><small><?= h($a['email']) ?></small></td><td><small><?= $a['status'] === 'active' ? 'Last sign in: ' . h(nice_date($a['last_login']) ?: 'never') : 'Access removed' ?></small></td>
        <td><?php if ($a['id'] !== $u['id'] && $a['status'] === 'active'): ?><form method="post" onsubmit="return confirm('Remove admin access for this person?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="p-btn p-btn--sm p-btn--line" name="go" value="remove">Remove</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <form method="post" class="p-form"><?= csrf_field() ?>
      <h3>Add an admin</h3>
      <label>Name<input name="name" required></label>
      <label>Email<input name="email" type="email" required></label>
      <button class="p-btn p-btn--line" name="go" value="add">Add admin</button>
    </form>
  </div>
</div>
<?php portal_foot($u);
