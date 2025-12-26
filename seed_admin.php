<?php
require_once __DIR__ . '/includes/config/koneksi.php';

$hash = password_hash('admin123', PASSWORD_BCRYPT);

$sql = "UPDATE users SET password_hash = ? WHERE email = ?";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ss', $hash, $email);

$email = 'admin22@example.com';
mysqli_stmt_execute($stmt);

echo "DONE\n";
echo $hash;
