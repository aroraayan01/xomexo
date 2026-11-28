<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('seller');
$s = q1('SELECT * FROM sellers WHERE user_id = ?', [$u['id']]) ?? [];

if (is_post()) {
    csrf_check();
    if (post('go') === 'password') {
        if (!password_verify(post('current'), $u['password_hash'])) flash('Your current password is not right.', 'err');
        elseif ($e = password_problem(post('new'))) flash($e, 'err');
        elseif (post('new') !== post('new2')) flash('The two new passwords do not match.', 'err');
        else { q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash(post('new'), PASSWORD_DEFAULT), $u['id']]); flash('Password changed.'); }
    } else {
        $f = fn($k, $max = 120) => mb_substr(post($k), 0, $max);
        if ($f('name') === '' || !preg_match('/^[6-9]\d{9}$/', $f('phone', 10)) || $f('address', 200) === '' || !in_array(post('state'), STATES, true) || !preg_match('/^[1-9]\d{5}$/', $f('pincode', 6))) {
            flash('Please fill in your name, a 10-digit mobile number and the full pickup address.', 'err');
        } else {
            q('UPDATE users SET name = ?, phone = ? WHERE id = ?', [$f('name', 80), $f('phone', 10), $u['id']]);
            q('UPDATE sellers SET address = ?, city = ?, state = ?, pincode = ? WHERE user_id = ?', [$f('address', 200), $f('city', 80), post('state'), $f('pincode', 6), $u['id']]);
            flash('Profile saved.');
        }
    }
    redirect('/seller/account.php');
}

portal_head('seller', 'Business Profile', 'account', $u);
?>
<h1>Business Profile</h1>
<div class="p-card">
  <h2><?= h($s['business_name'] ?? '') ?></h2>
  <p class="p-hint">Account status: <?= badge($u['status'], ['pending' => 'Under review', 'active' => 'Approved', 'suspended' => 'Suspended', 'rejected' => 'Not approved']) ?> &middot; <?= h($u['email']) ?><?= !empty($s['gstin']) ? ' &middot; GSTIN ' . h($s['gstin']) : '' ?></p>
  <p class="p-hint">To change your business name, email or GSTIN, write to <?= h((string) cfg('notify_email')) ?>.</p>
  <form method="post" class="p-form">
    <?= csrf_field() ?>
    <div class="p-grid">
      <label>Contact name<input name="name" value="<?= h($u['name']) ?>" required></label>
      <label>Mobile number<input name="phone" value="<?= h($u['phone']) ?>" inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" required></label>
      <label class="full">Pickup address<input name="address" value="<?= h($s['address'] ?? '') ?>" required></label>
      <label>Town or city<input name="city" value="<?= h($s['city'] ?? '') ?>" required></label>
      <label>State<select name="state" required><?php foreach (STATES as $st) echo '<option' . ($st === ($s['state'] ?? '') ? ' selected' : '') . '>' . h($st) . '</option>'; ?></select></label>
      <label>Pincode<input name="pincode" value="<?= h($s['pincode'] ?? '') ?>" inputmode="numeric" pattern="[1-9][0-9]{5}" maxlength="6" required></label>
    </div>
    <button class="p-btn" type="submit" name="go" value="profile">Save profile</button>
  </form>
</div>
<div class="p-card">
  <h2>Change password</h2>
  <form method="post" class="p-form p-form--narrow">
    <?= csrf_field() ?>
    <label>Current password<input name="current" type="password" autocomplete="current-password" required></label>
    <label>New password<input name="new" type="password" autocomplete="new-password" minlength="10" required></label>
    <label>New password again<input name="new2" type="password" autocomplete="new-password" minlength="10" required></label>
    <button class="p-btn" type="submit" name="go" value="password">Change password</button>
  </form>
</div>
<?php portal_foot($u);
