<?php
require_once __DIR__ . '/app.php';

$user = currentUser();
if (!$user || empty($user['id_user'])) {
    redirectTo('../login.php');
}

$idColumn = firstColumn('users', ['id_user', 'id']);
$roleColumn = firstColumn('users', ['role', 'peran']);
$statusColumn = firstColumn('users', ['status', 'aktif']);
$nameColumn = firstColumn('users', ['nama_lengkap', 'nama', 'name']);
$usernameColumn = firstColumn('users', ['username', 'email', 'no_telp']);
if (!$idColumn || !$roleColumn) {
    throw new RuntimeException('Struktur tabel users belum mendukung validasi sesi admin.');
}
$select = ["`$roleColumn` AS role"];
if ($statusColumn) {
    $select[] = "`$statusColumn` AS account_status";
}
if ($nameColumn) {
    $select[] = "`$nameColumn` AS nama_lengkap";
}
if ($usernameColumn) {
    $select[] = "`$usernameColumn` AS username";
}
$statement = executeStatement('SELECT ' . implode(', ', $select) . " FROM users WHERE `$idColumn` = ? LIMIT 1", 'i', [(int)$user['id_user']]);
$account = statementRow($statement);
mysqli_stmt_close($statement);
$active = !$statusColumn || in_array(strtolower((string)($account['account_status'] ?? '')), ['aktif', 'active', '1'], true);
if (!$account || !$active || !in_array($account['role'] ?? '', ['admin', 'petugas'], true)) {
    $_SESSION = [];
    session_destroy();
    redirectTo('../login.php');
}
$_SESSION['user'] = array_merge($user, $account);
