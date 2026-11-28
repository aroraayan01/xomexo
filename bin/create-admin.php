<?php
/* Create the first admin (or reset an admin's password) from the command line.
     php bin/create-admin.php you@example.com "Your Name"
   Prints a random password once. Change it after signing in. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';

[$self, $email, $name] = array_pad($argv, 3, '');
$email = strtolower(trim($email));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "usage: php bin/create-admin.php email \"Name\"\n"); exit(1); }

$pass = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Kx'), '=');
$hash = password_hash($pass, PASSWORD_DEFAULT);
$existing = q1('SELECT id, role FROM users WHERE email = ?', [$email]);
if ($existing && $existing['role'] !== 'admin') { fwrite(STDERR, "That email belongs to a seller account.\n"); exit(1); }
if ($existing) {
    q("UPDATE users SET password_hash = ?, status = 'active' WHERE id = ?", [$hash, $existing['id']]);
    echo "Password reset for $email\n";
} else {
    q("INSERT INTO users (role, email, password_hash, name, status) VALUES ('admin', ?, ?, ?, 'active')", [$email, $hash, $name !== '' ? $name : 'Admin']);
    echo "Admin created: $email\n";
}
echo "Password: $pass\n";
echo "Sign in at " . cfg('site_url') . "/admin/ and change it under My Account.\n";
