<?php
require __DIR__ . '/../app/bootstrap.php';
$u = current_user();
if ($u && $u['role'] === 'seller') redirect('/seller/');
$err = null;
if (is_post()) {
    csrf_check();
    $err = attempt_login(post('email'), post('password'), 'seller');
    if (!$err) redirect('/seller/');
}
portal_head('seller', 'Sign in');
?>
<div class="p-auth-card">
  <h1>Seller Hub sign in</h1>
  <p class="p-hint">Sell your products on Xomexo.</p>
  <?php if ($err) echo '<div class="flash flash--err">' . h($err) . '</div>'; ?>
  <form method="post" class="p-form">
    <?= csrf_field() ?>
    <label>Email<input name="email" type="email" autocomplete="username" value="<?= h(post('email')) ?>" required autofocus></label>
    <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
    <button class="p-btn p-btn--block" type="submit">Sign in</button>
  </form>
  <p class="p-switch">New to Xomexo? <a href="/seller/register.php">Apply to sell</a></p>
</div>
<?php portal_foot();
