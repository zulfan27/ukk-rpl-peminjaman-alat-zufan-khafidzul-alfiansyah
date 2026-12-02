<?php
require_once __DIR__ . '/admin/app.php';

$existingUser = refreshSessionUser();
if ($existingUser) {
    redirectTo(in_array($existingUser['role'] ?? '', ['admin', 'petugas'], true) ? 'admin/index.php' : 'inventaris.php');
}

$idColumn = firstColumn('users', ['id_user', 'id']);
$nameColumn = firstColumn('users', ['nama_lengkap', 'nama', 'name']);
$usernameColumn = firstColumn('users', ['username', 'email']);
$passwordColumn = firstColumn('users', ['password', 'kata_sandi', 'password_hash']);
$roleColumn = firstColumn('users', ['role', 'peran']);
$statusColumn = firstColumn('users', ['status', 'aktif']);
$phoneColumn = firstColumn('users', ['no_telp', 'telepon', 'phone']);

if (!$idColumn || !$nameColumn || !$usernameColumn || !$passwordColumn || !$roleColumn) {
    throw new RuntimeException('Struktur tabel users belum mendukung pendaftaran akun.');
}

$error = '';
$formData = [
    'nama_lengkap' => '',
    'username' => '',
    'no_telp' => '',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verifyCsrf();
    $name = trim((string)($_POST['nama_lengkap'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $phone = trim((string)($_POST['no_telp'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');

    $formData['nama_lengkap'] = $name;
    $formData['username'] = $username;
    $formData['no_telp'] = $phone;

    if ($name === '' || $username === '') {
        $error = 'Nama lengkap dan username wajib diisi.';
    } elseif (!preg_match('/\A[A-Za-z0-9._-]{3,50}\z/', $username)) {
        $error = 'Username hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung (3-50 karakter).';
    } elseif ($phone !== '' && !preg_match('/\A[0-9+\-\s]{6,15}\z/', $phone)) {
        $error = 'Nomor telepon tidak valid (6-15 karakter angka).';
    } elseif (strlen($password) < 8) {
        $error = 'Kata sandi minimal 8 karakter.';
    } elseif ($password !== $passwordConfirm) {
        $error = 'Konfirmasi kata sandi tidak cocok.';
    } elseif (!fitsColumn('users', $nameColumn, $name) || !fitsColumn('users', $usernameColumn, $username) || ($phoneColumn && !fitsColumn('users', $phoneColumn, $phone))) {
        $error = 'Panjang nama, username, atau nomor telepon melebihi batas kolom database.';
    } else {
        $dupStmt = executeStatement("SELECT COUNT(*) AS total FROM users WHERE `$usernameColumn` = ?", 's', [$username]);
        $duplicate = (int)(statementRow($dupStmt)['total'] ?? 0);
        mysqli_stmt_close($dupStmt);

        if ($duplicate > 0) {
            $error = 'Username "' . $username . '" sudah terdaftar. Gunakan username lain.';
        } else {
            $fields = [];
            $values = [];
            $types = '';
            $add = static function (?string $field, $value, string $type) use (&$fields, &$values, &$types): void {
                if ($field) {
                    $fields[] = $field;
                    $values[] = $value;
                    $types .= $type;
                }
            };
            $add($nameColumn, $name, 's');
            $add($usernameColumn, $username, 's');
            $add($passwordColumn, password_hash($password, PASSWORD_DEFAULT), 's');
            $add($roleColumn, 'peminjam', 's');
            if ($statusColumn) {
                $add($statusColumn, 'aktif', 's');
            }
            if ($phoneColumn) {
                $add($phoneColumn, $phone !== '' ? $phone : null, 's');
            }

            $fieldSql = implode(', ', array_map(static fn($field) => "`$field`", $fields));
            $placeholders = implode(', ', array_fill(0, count($fields), '?'));
            $stmt = executeStatement("INSERT INTO users ($fieldSql) VALUES ($placeholders)", $types, $values);
            $newUserId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            $_SESSION['user'] = [
                'id_user' => $newUserId,
                'username' => $username,
                'role' => 'peminjam',
                'nama_lengkap' => $name,
            ];
            writeActivity('Registrasi peminjam baru', $username . ' (' . $name . ')');
            unset($_SESSION['user']);

            redirectTo('login.php?username=' . urlencode($username) . '&pesan=' . urlencode('Pendaftaran berhasil! Silakan masuk menggunakan username dan kata sandi Anda.'));
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#176ee8">
    <meta name="mobile-web-app-capable" content="yes">
    <title>Daftar Peminjam - Inventaris Lab</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="apple-touch-icon" href="assets/images/logo.png">
    <link rel="manifest" href="manifest.json">
    <link rel="stylesheet" href="assets/css/branding.css">
</head>
<body>
<main class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
    <div class="card border-0 shadow-sm w-100" style="max-width:460px">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <img class="brand-logo brand-logo-login" src="assets/images/logo.png" alt="Logo Peminjaman Alat Lab Komputer">
                <h1 class="h4 fw-bold mt-2">Daftar Akun Peminjam</h1>
                <p class="text-muted small mb-0">Buat akun peminjam untuk mengajukan peminjaman alat lab</p>
            </div>
            <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <label class="form-label" for="nama_lengkap">Nama lengkap</label>
                <input class="form-control mb-3" id="nama_lengkap" name="nama_lengkap" maxlength="<?= (int)(columnMaxLength('users', $nameColumn) ?? 100) ?>" value="<?= h($formData['nama_lengkap']) ?>" placeholder="Contoh: Budi Santoso" autocomplete="name" required autofocus>

                <label class="form-label" for="username">Username</label>
                <input class="form-control mb-3" id="username" name="username" maxlength="<?= (int)(columnMaxLength('users', $usernameColumn) ?? 50) ?>" pattern="[A-Za-z0-9._-]{3,50}" value="<?= h($formData['username']) ?>" placeholder="Huruf, angka, titik, atau garis bawah" autocomplete="username" required>

                <?php if ($phoneColumn): ?>
                <label class="form-label" for="no_telp">Nomor telepon / WhatsApp (opsional)</label>
                <input class="form-control mb-3" id="no_telp" name="no_telp" type="tel" maxlength="<?= (int)(columnMaxLength('users', $phoneColumn) ?? 15) ?>" value="<?= h($formData['no_telp']) ?>" placeholder="08xxxxxxxxxx" autocomplete="tel">
                <?php endif; ?>

                <label class="form-label" for="password">Kata sandi</label>
                <input class="form-control mb-1" type="password" id="password" name="password" minlength="8" autocomplete="new-password" required>
                <div class="form-text mb-3">Minimal 8 karakter.</div>

                <label class="form-label" for="password_confirm">Ulangi kata sandi</label>
                <input class="form-control mb-4" type="password" id="password_confirm" name="password_confirm" minlength="8" autocomplete="new-password" required>

                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-person-plus me-1"></i>Daftar Sekarang</button>
            </form>
            <div class="text-center mt-4 pt-3 border-top small text-muted">
                Sudah punya akun? <a href="login.php" class="fw-semibold text-decoration-none">Masuk di sini</a>
                <span class="mx-1">·</span>
                <a href="inventaris.php" class="text-decoration-none">Lihat Katalog</a>
            </div>
        </div>
    </div>
</main>
</body>
</html>
