<?php
/* Seller application. The account starts "pending": the seller can sign in,
   add products and save drafts, but nothing goes live until an admin approves
   the seller and each product. */
require __DIR__ . '/../app/bootstrap.php';
$cats = q('SELECT id, name FROM categories ORDER BY sort, name')->fetchAll();
$errors = [];
if (is_post()) {
    csrf_check();
    $f = fn($k, $max = 120) => mb_substr(post($k), 0, $max);
    $email = strtolower($f('email'));
    $gstin = strtoupper($f('gstin', 15));
    if ($f('business') === '') $errors[] = 'Add your business name.';
    if ($f('name') === '') $errors[] = 'Add your name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Add a valid email.';
    if (!preg_match('/^[6-9]\d{9}$/', $f('phone', 10))) $errors[] = 'Add a 10-digit mobile number.';
    if ($gstin !== '' && !preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z\d]Z[A-Z\d]$/', $gstin)) $errors[] = 'That GSTIN does not look right. Leave it empty if you do not have one.';
    if ($f('address', 200) === '' || $f('city') === '') $errors[] = 'Add your pickup address.';
    if (!in_array(post('state'), STATES, true)) $errors[] = 'Choose your state.';
    if (!preg_match('/^[1-9]\d{5}$/', $f('pincode', 6))) $errors[] = 'Add a 6-digit pincode.';
    if ($p = password_problem(post('password'))) $errors[] = $p;
    if (post('password') !== post('password2')) $errors[] = 'The two passwords do not match.';
    if (post('agree') !== '1') $errors[] = 'Please confirm the seller terms.';
    if (!$errors && qv('SELECT 1 FROM users WHERE email = ?', [$email])) $errors[] = 'An account with that email already exists. Sign in instead.';
    if (!$errors) {
        $picked = array_values(array_intersect((array) ($_POST['cats'] ?? []), array_column($cats, 'id')));
        db()->beginTransaction();
        q("INSERT INTO users (role, email, password_hash, name, phone, status) VALUES ('seller', ?, ?, ?, ?, 'pending')",
          [$email, password_hash(post('password'), PASSWORD_DEFAULT), $f('name', 80), $f('phone', 10)]);
        $uid = (int) db()->lastInsertId();
        q('INSERT INTO sellers (user_id, business_name, gstin, address, city, state, pincode, categories) VALUES (?,?,?,?,?,?,?,?)',
          [$uid, $f('business', 100), $gstin, $f('address', 200), $f('city', 80), post('state'), $f('pincode', 6), implode(',', $picked)]);
        db()->commit();
        notify_mail('New seller application: ' . $f('business', 100),
            "Business: " . $f('business', 100) . "\nContact: " . $f('name', 80) . ', ' . $f('phone', 10) . ", $email\nCity: " . $f('city') . ', ' . post('state') .
            "\n\nReview: " . cfg('site_url') . '/admin/seller.php?id=' . $uid . "\n");
        attempt_login($email, post('password'), 'seller');
        flash('Thanks, your application is in. You can add products now; they go live once we approve your account and each product.');
        redirect('/seller/');
    }
}
portal_head('seller', 'Apply to sell');
?>
<div class="p-auth-card p-auth-card--wide">
  <h1>Sell on Xomexo</h1>
  <p class="p-hint">Good quality products at budget prices, for homes all over India. We check every product before it ships, so we look for sellers who get the basics right: honest photos, sturdy packing, sizes that match.</p>
  <ol class="p-steps"><li>Apply below</li><li>We review your business, usually within 2 working days</li><li>Add products; we approve each one</li><li>When orders come in, send the stock to us; we check, pack and deliver</li></ol>
  <?php foreach ($errors as $e) echo '<div class="flash flash--err">' . h($e) . '</div>'; ?>
  <form method="post" class="p-form">
    <?= csrf_field() ?>
    <div class="p-grid">
      <label class="full">Business name<input name="business" value="<?= h(post('business')) ?>" required maxlength="100"></label>
      <label>Your name<input name="name" value="<?= h(post('name')) ?>" autocomplete="name" required></label>
      <label>Mobile number<input name="phone" value="<?= h(post('phone')) ?>" inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" required></label>
      <label>Email<input name="email" type="email" value="<?= h(post('email')) ?>" autocomplete="email" required></label>
      <label>GSTIN (optional)<input name="gstin" value="<?= h(post('gstin')) ?>" maxlength="15"></label>
      <label class="full">Pickup address<input name="address" value="<?= h(post('address')) ?>" required maxlength="200"></label>
      <label>Town or city<input name="city" value="<?= h(post('city')) ?>" required></label>
      <label>State<select name="state" required><option value="">Select</option><?php foreach (STATES as $s) echo '<option' . ($s === post('state') ? ' selected' : '') . '>' . h($s) . '</option>'; ?></select></label>
      <label>Pincode<input name="pincode" value="<?= h(post('pincode')) ?>" inputmode="numeric" pattern="[1-9][0-9]{5}" maxlength="6" required></label>
      <fieldset class="full"><legend>What do you sell?</legend><div class="p-chips"><?php foreach ($cats as $c) echo '<label><input type="checkbox" name="cats[]" value="' . h($c['id']) . '"' . (in_array($c['id'], (array) ($_POST['cats'] ?? []), true) ? ' checked' : '') . '> ' . h($c['name']) . '</label>'; ?></div></fieldset>
      <label>Password<input name="password" type="password" autocomplete="new-password" minlength="10" required><small>At least 10 characters.</small></label>
      <label>Password again<input name="password2" type="password" autocomplete="new-password" minlength="10" required></label>
      <label class="p-check full"><input type="checkbox" name="agree" value="1" required> My products are genuine, my photos show the real product, and I will send stock to Xomexo for checking before dispatch.</label>
    </div>
    <button class="p-btn" type="submit">Submit application</button>
  </form>
  <p class="p-switch">Already applied? <a href="/seller/login.php">Sign in</a></p>
</div>
<?php portal_foot();
