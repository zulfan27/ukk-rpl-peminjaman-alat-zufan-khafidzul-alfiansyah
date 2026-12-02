<?php
require_once __DIR__ . '/admin/app.php';

$existingUser = refreshSessionUser();
if ($existingUser) {
    redirectTo(in_array($existingUser['role'] ?? '', ['admin', 'petugas'], true) ? 'admin/index.php' : 'inventaris.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $login = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $usernameColumn = firstColumn('users', ['username', 'email', 'no_telp']);
    $passwordColumn = firstColumn('users', ['password', 'kata_sandi', 'password_hash']);
    $idColumn = firstColumn('users', ['id_user', 'id']);
    $nameColumn = firstColumn('users', ['nama_lengkap', 'nama', 'name']);
    $roleColumn = firstColumn('users', ['role', 'peran']);
    $statusColumn = firstColumn('users', ['status', 'aktif']);
    $rfidColumn = firstColumn('users', ['rfid_uid', 'uid_rfid', 'kode_rfid']);
    if (!$usernameColumn || !$passwordColumn || !$idColumn || !$roleColumn) {
        throw new RuntimeException('Struktur tabel users belum mendukung autentikasi.');
    }
    $select = ["`$idColumn` AS id_user", "`$usernameColumn` AS username", "`$passwordColumn` AS password", "`$roleColumn` AS role"];
    $select[] = $nameColumn ? "`$nameColumn` AS nama_lengkap" : "`$usernameColumn` AS nama_lengkap";
    $loginConditions = ["`$usernameColumn` = ?"];
    $types = 's';
    $values = [$login];
    if ($rfidColumn) {
        $loginConditions[] = "`$rfidColumn` = ?";
        $types .= 's';
        $values[] = $login;
    }
    $sql = 'SELECT ' . implode(', ', $select) . ' FROM users WHERE (' . implode(' OR ', $loginConditions) . ')';
    if ($statusColumn) {
        $sql .= " AND (`$statusColumn` = 'aktif' OR `$statusColumn` = 1)";
    }
    $statement = executeStatement($sql . ' LIMIT 1', $types, $values);
    $account = statementRow($statement);
    mysqli_stmt_close($statement);
    if ($account && password_verify($password, (string)$account['password']) && in_array($account['role'], ['admin', 'petugas', 'peminjam'], true)) {
        unset($account['password']);
        session_regenerate_id(true);
        $_SESSION['user'] = $account;
        redirectTo(in_array($account['role'], ['admin', 'petugas'], true) ? 'admin/index.php' : 'inventaris.php');
    }
    $error = 'Username/UID atau kata sandi tidak valid, atau akun tidak aktif.';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#176ee8">
    <meta name="mobile-web-app-capable" content="yes">
    <title>Login - Inventaris Lab</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="apple-touch-icon" href="assets/images/logo.png">
    <link rel="manifest" href="manifest.json">
    <link rel="stylesheet" href="assets/css/branding.css">
</head>
<body>
<main class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
    <div class="card border-0 shadow-sm w-100" style="max-width:420px">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4"><img class="brand-logo brand-logo-login" src="assets/images/logo.png" alt="Logo Peminjaman Alat Lab Komputer"><h1 class="h4 fw-bold mt-2">Inventaris Lab</h1><p class="text-muted">Masuk sebagai admin, petugas, atau peminjam</p></div>
            <?php if (isset($_GET['pesan'])): ?><div class="alert alert-success"><?= h($_GET['pesan']) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <label class="form-label" for="login">Username atau UID RFID</label>
                <input class="form-control mb-3" id="login" name="login" value="<?= h($_GET['username'] ?? '') ?>" autocomplete="username" autofocus required>
                <label class="form-label" for="password">Kata sandi</label>
                <input class="form-control mb-4" type="password" id="password" name="password" autocomplete="current-password" required>
                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-box-arrow-in-right me-1"></i>Masuk</button>
            </form>
            <div class="text-center mt-4 pt-3 border-top small text-muted">
                Belum punya akun peminjam? <a href="register.php" class="fw-semibold text-decoration-none">Daftar peminjam</a>
            </div>
        </div>
    </div>
</main>
</body>
</html>
