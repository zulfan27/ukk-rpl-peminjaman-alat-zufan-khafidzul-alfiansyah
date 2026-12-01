<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

if ((currentUser()['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Hanya admin yang dapat mengelola pengguna.');
}

$idColumn = firstColumn('users', ['id_user', 'id']);
$nameColumn = firstColumn('users', ['nama_lengkap', 'nama', 'name']);
$usernameColumn = firstColumn('users', ['username', 'email']);
$passwordColumn = firstColumn('users', ['password', 'kata_sandi', 'password_hash']);
$roleColumn = firstColumn('users', ['role', 'peran']);
$statusColumn = firstColumn('users', ['status', 'aktif']);
$phoneColumn = firstColumn('users', ['no_telp', 'telepon', 'phone']);
$rfidColumn = firstColumn('users', ['rfid_uid', 'uid_rfid', 'kode_rfid']);
if (!$idColumn || !$nameColumn || !$usernameColumn || !$passwordColumn || !$roleColumn) {
    throw new RuntimeException('Struktur tabel users belum mendukung pengelolaan pengguna.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0 && (currentUser()['role'] ?? '') !== 'admin') {
        $existing = executeStatement("SELECT `$roleColumn` AS role FROM users WHERE `$idColumn` = ? LIMIT 1", 'i', [$id]);
        $existingUser = statementRow($existing);
        mysqli_stmt_close($existing);
        if (($existingUser['role'] ?? '') === 'admin') {
            redirectTo('users.php?error=' . urlencode('Hanya admin yang dapat mengubah atau menghapus akun admin.'));
        }
    }
    if ($action === 'delete') {
        if ($id === (int)(currentUser()['id_user'] ?? 0)) {
            redirectTo('users.php?error=' . urlencode('Akun yang sedang digunakan tidak dapat dihapus.'));
        }
        $statement = executeStatement("DELETE FROM users WHERE `$idColumn` = ?", 'i', [$id]);
        mysqli_stmt_close($statement);
        writeActivity('Menghapus pengguna', 'ID pengguna: ' . $id);
        redirectTo('users.php?pesan=' . urlencode('Pengguna berhasil dihapus.'));
    }
    if ($action === 'save') {
        $name = trim((string)($_POST['nama_lengkap'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = trim((string)($_POST['role'] ?? 'peminjam'));
        $status = trim((string)($_POST['status'] ?? 'aktif'));
        $rfid = trim((string)($_POST['rfid_uid'] ?? ''));
        $phone = trim((string)($_POST['no_telp'] ?? ''));
        $allowedRoles = (currentUser()['role'] ?? '') === 'admin' ? ['admin', 'petugas', 'peminjam'] : ['petugas', 'peminjam'];
        if ($name === '' || $username === '' || !in_array($role, $allowedRoles, true) || !in_array($status, ['aktif', 'nonaktif'], true) || ($id === 0 && strlen($password) < 8) || ($password !== '' && strlen($password) < 8)) {
            redirectTo('users.php?error=' . urlencode('Nama, username, role, status, dan kata sandi minimal 8 karakter wajib valid.'));
        }
        if (!fitsColumn('users', $nameColumn, $name) || !fitsColumn('users', $usernameColumn, $username) || !fitsColumn('users', $phoneColumn, $phone) || !fitsColumn('users', $rfidColumn, $rfid)) {
            redirectTo('users.php?error=' . urlencode('Nama, username, telepon, atau UID RFID melebihi batas kolom database.'));
        }
        $duplicateSql = "SELECT COUNT(*) AS total FROM users WHERE `$usernameColumn` = ?" . ($id > 0 ? " AND `$idColumn` <> ?" : '');
        $duplicateStatement = executeStatement($duplicateSql, $id > 0 ? 'si' : 's', $id > 0 ? [$username, $id] : [$username]);
        $duplicateUsername = (int)(statementRow($duplicateStatement)['total'] ?? 0);
        mysqli_stmt_close($duplicateStatement);
        if ($duplicateUsername > 0) {
            redirectTo('users.php?error=' . urlencode('Username sudah digunakan.'));
        }
        if ($rfidColumn && $rfid !== '') {
            $rfidSql = "SELECT COUNT(*) AS total FROM users WHERE `$rfidColumn` = ?" . ($id > 0 ? " AND `$idColumn` <> ?" : '');
            $rfidStatement = executeStatement($rfidSql, $id > 0 ? 'si' : 's', $id > 0 ? [$rfid, $id] : [$rfid]);
            $duplicateRfid = (int)(statementRow($rfidStatement)['total'] ?? 0);
            mysqli_stmt_close($rfidStatement);
            if ($duplicateRfid > 0) {
                redirectTo('users.php?error=' . urlencode('UID RFID sudah terhubung ke pengguna lain.'));
            }
        }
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
        $add($roleColumn, $role, 's');
        $add($statusColumn, $status, 's');
        $add($phoneColumn, $phone, 's');
        $add($rfidColumn, $rfid === '' ? null : $rfid, 's');
        if ($password !== '') {
            $add($passwordColumn, password_hash($password, PASSWORD_DEFAULT), 's');
        }
        if ($id > 0) {
            $sets = implode(', ', array_map(static fn($field) => "`$field` = ?", $fields));
            $values[] = $id;
            $types .= 'i';
            $statement = executeStatement("UPDATE users SET $sets WHERE `$idColumn` = ?", $types, $values);
            mysqli_stmt_close($statement);
            writeActivity('Memperbarui pengguna', $username);
            $message = 'Data pengguna berhasil diperbarui.';
        } else {
            $fieldSql = implode(', ', array_map(static fn($field) => "`$field`", $fields));
            $statement = executeStatement("INSERT INTO users ($fieldSql) VALUES (" . implode(', ', array_fill(0, count($fields), '?')) . ')', $types, $values);
            mysqli_stmt_close($statement);
            writeActivity('Menambahkan pengguna', $username);
            $message = 'Pengguna berhasil ditambahkan.';
        }
        redirectTo('users.php?pesan=' . urlencode($message));
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$sql = 'SELECT * FROM users';
$types = '';
$params = [];
if ($search !== '') {
    $fields = array_filter([$nameColumn, $usernameColumn, $phoneColumn, $rfidColumn]);
    $sql .= ' WHERE (' . implode(' OR ', array_map(static fn($field) => "`$field` LIKE ?", $fields)) . ')';
    foreach ($fields as $_) {
        $params[] = '%' . $search . '%';
        $types .= 's';
    }
}
$sql .= " ORDER BY `$idColumn` DESC";
$statement = executeStatement($sql, $types, $params);
$users = statementRows($statement);
mysqli_stmt_close($statement);
$editId = (int)($_GET['edit'] ?? 0);
$editing = null;
foreach ($users as $person) {
    if ((int)$person[$idColumn] === $editId) {
        $editing = $person;
        break;
    }
}
pageHeader('Manajemen Pengguna & RFID', 'users');
showMessage();
?>
<?php if (!$rfidColumn): ?><div class="alert alert-warning"><strong>UID RFID belum dapat disimpan.</strong> Struktur tabel users saat ini belum memiliki kolom RFID. Jalankan <code>database/rfid_migration.sql</code> satu kali; fungsi lainnya tetap dapat digunakan tanpa UID RFID.</div><?php endif; ?>
<div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><form method="get" class="input-group" style="max-width:460px"><input class="form-control" name="q" value="<?= h($search) ?>" placeholder="Cari nama, username, telepon, RFID"><button class="btn btn-outline-primary"><i class="bi bi-search"></i></button></form><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalUser"><i class="bi bi-person-plus me-1"></i>Tambah Pengguna</button></div>
<div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>Nama</th><th>Username</th><th>UID RFID</th><th>Role</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
    <tbody><?php foreach ($users as $person): ?><tr>
        <td class="fw-semibold"><?= h($person[$nameColumn]) ?><div class="text-muted small"><?= h($person[$phoneColumn] ?? '') ?></div></td><td><?= h($person[$usernameColumn]) ?></td>
        <td><?= h($person[$rfidColumn] ?? '—') ?></td><td><span class="badge text-bg-light border"><?= h($person[$roleColumn]) ?></span></td>
        <td><span class="badge <?= ($person[$statusColumn] ?? 'aktif') === 'nonaktif' ? 'text-bg-secondary' : 'text-bg-success' ?>"><?= h($person[$statusColumn] ?? 'aktif') ?></span></td>
        <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="users.php?edit=<?= (int)$person[$idColumn] ?>"><i class="bi bi-pencil"></i></a>
        <?php if ((int)$person[$idColumn] !== (int)(currentUser()['id_user'] ?? 0)): ?><form method="post" class="d-inline" onsubmit="return confirm('Hapus pengguna ini?')"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$person[$idColumn] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form><?php endif; ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="6" class="text-center text-muted py-4">Tidak ada pengguna yang cocok.</td></tr><?php endif; ?></tbody>
</table></div></div>
<div class="modal fade" id="modalUser" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <div class="modal-header"><h2 class="modal-title fs-5"><?= $editing ? 'Edit Pengguna' : 'Tambah Pengguna' ?></h2><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing[$idColumn] ?? 0) ?>">
        <label class="form-label">Nama lengkap</label><input class="form-control mb-3" name="nama_lengkap" maxlength="<?= (int)(columnMaxLength('users', $nameColumn) ?? 255) ?>" value="<?= h($editing[$nameColumn] ?? '') ?>" required>
        <label class="form-label">Username</label><input class="form-control mb-3" name="username" maxlength="<?= (int)(columnMaxLength('users', $usernameColumn) ?? 255) ?>" value="<?= h($editing[$usernameColumn] ?? '') ?>" required>
        <label class="form-label">Kata sandi <?= $editing ? '(kosongkan jika tidak diubah)' : '(minimal 8 karakter)' ?></label><input class="form-control mb-3" type="password" name="password" <?= $editing ? '' : 'required' ?> minlength="8" autocomplete="new-password">
        <div class="row"><div class="col"><label class="form-label">Role</label><select class="form-select mb-3" name="role"><?php foreach ((currentUser()['role'] ?? '') === 'admin' ? ['admin', 'petugas', 'peminjam'] : ['petugas', 'peminjam'] as $role): ?><option <?= ($editing[$roleColumn] ?? 'peminjam') === $role ? 'selected' : '' ?>><?= h($role) ?></option><?php endforeach; ?></select></div><div class="col"><label class="form-label">Status</label><select class="form-select mb-3" name="status"><?php foreach (['aktif', 'nonaktif'] as $status): ?><option <?= ($editing[$statusColumn] ?? 'aktif') === $status ? 'selected' : '' ?>><?= h($status) ?></option><?php endforeach; ?></select></div></div>
        <?php if ($phoneColumn): ?><label class="form-label">Nomor telepon</label><input class="form-control mb-3" name="no_telp" maxlength="<?= (int)(columnMaxLength('users', $phoneColumn) ?? 255) ?>" value="<?= h($editing[$phoneColumn] ?? '') ?>"><?php endif; ?>
        <?php if ($rfidColumn): ?><label class="form-label">UID RFID</label><input class="form-control" name="rfid_uid" maxlength="<?= (int)(columnMaxLength('users', $rfidColumn) ?? 255) ?>" value="<?= h($editing[$rfidColumn] ?? '') ?>" placeholder="Tempel/pindai UID kartu"></div><?php else: ?></div><?php endif; ?>
    <div class="modal-footer"><a class="btn btn-light" href="users.php">Batal</a><button class="btn btn-primary">Simpan</button></div>
</form></div></div>
<?php if ($editing): ?><script>document.addEventListener("DOMContentLoaded", function () { new bootstrap.Modal(document.getElementById("modalUser")).show(); });</script><?php endif; pageFooter(); ?>
