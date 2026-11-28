<?php
require __DIR__ . '/../app/bootstrap.php';
$u = current_user();
if ($u && $u['role'] === 'admin') redirect('/admin/');
$err = null;
if (is_post()) {
    csrf_check();
    $err = attempt_login(post('email'), post('password'), 'admin');
    if (!$err) redirect('/admin/');
}
portal_head('admin', 'Sign in');
?>
<div class="p-auth-card">
  <h1>Admin sign in</h1>
  <?php if ($err) echo '<div class="flash flash--err">' . h($err) . '</div>'; ?>
  <form method="post" class="p-form">
    <?= csrf_field() ?>
    <label>Email<input name="email" type="email" autocomplete="username" value="<?= h(post('email')) ?>" required autofocus></label>
    <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
    <button class="p-btn p-btn--block" type="submit">Sign in</button>
  </form>
</div>
<?php portal_foot();
