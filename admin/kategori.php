<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

$idColumn = firstColumn('kategori', ['id_kategori', 'id']);
$nameColumn = firstColumn('kategori', ['nama_kategori', 'nama', 'name']);
$descriptionColumn = firstColumn('kategori', ['deskripsi', 'keterangan']);
if (!$idColumn || !$nameColumn) {
    throw new RuntimeException('Struktur tabel kategori belum mendukung pengelolaan kategori.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if ((currentUser()['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Hanya admin yang dapat mengubah kategori.');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $usage = executeStatement('SELECT COUNT(*) AS total FROM alat WHERE id_kategori = ?', 'i', [$id]);
        $used = (int)(statementRow($usage)['total'] ?? 0);
        mysqli_stmt_close($usage);
        if ($used > 0) {
            redirectTo('kategori.php?error=' . urlencode('Kategori masih digunakan alat dan tidak dapat dihapus.'));
        }
        $statement = executeStatement("DELETE FROM kategori WHERE `$idColumn` = ?", 'i', [$id]);
        mysqli_stmt_close($statement);
        writeActivity('Menghapus kategori', 'ID kategori: ' . $id);
        redirectTo('kategori.php?pesan=' . urlencode('Kategori berhasil dihapus.'));
    }
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['nama_kategori'] ?? ''));
        $description = trim((string)($_POST['deskripsi'] ?? ''));
        if ($name === '') {
            redirectTo('kategori.php?error=' . urlencode('Nama kategori wajib diisi.'));
        }
        if (!fitsColumn('kategori', $nameColumn, $name) || !fitsColumn('kategori', $descriptionColumn, $description)) {
            redirectTo('kategori.php?error=' . urlencode('Nama atau deskripsi kategori melebihi batas kolom database.'));
        }
        if ($id > 0) {
            $sql = "UPDATE kategori SET `$nameColumn` = ?" . ($descriptionColumn ? ", `$descriptionColumn` = ?" : '') . " WHERE `$idColumn` = ?";
            $values = $descriptionColumn ? [$name, $description, $id] : [$name, $id];
            $statement = executeStatement($sql, $descriptionColumn ? 'ssi' : 'si', $values);
            mysqli_stmt_close($statement);
            writeActivity('Memperbarui kategori', $name);
            $message = 'Kategori berhasil diperbarui.';
        } else {
            $fields = ["`$nameColumn`"];
            $values = [$name];
            $types = 's';
            if ($descriptionColumn) {
                $fields[] = "`$descriptionColumn`";
                $values[] = $description;
                $types .= 's';
            }
            $statement = executeStatement('INSERT INTO kategori (' . implode(', ', $fields) . ') VALUES (' . implode(', ', array_fill(0, count($fields), '?')) . ')', $types, $values);
            mysqli_stmt_close($statement);
            writeActivity('Menambahkan kategori', $name);
            $message = 'Kategori berhasil ditambahkan.';
        }
        redirectTo('kategori.php?pesan=' . urlencode($message));
    }
}

$statement = executeStatement("SELECT k.*, (SELECT COUNT(*) FROM alat a WHERE a.id_kategori = k.`$idColumn`) AS jumlah_alat FROM kategori k ORDER BY k.`$nameColumn`");
$categories = statementRows($statement);
mysqli_stmt_close($statement);
$editId = (int)($_GET['edit'] ?? 0);
$editing = null;
foreach ($categories as $category) {
    if ((int)$category[$idColumn] === $editId) {
        $editing = $category;
        break;
    }
}

pageHeader('Manajemen Kategori', 'kategori');
showMessage();
?>
<div class="d-flex justify-content-end mb-3"><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalKategori"><i class="bi bi-plus-lg me-1"></i>Tambah Kategori</button></div>
<div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>Nama kategori</th><th>Deskripsi</th><th>Jumlah jenis alat</th><th class="text-end">Aksi</th></tr></thead>
    <tbody><?php foreach ($categories as $category): ?><tr>
        <td class="fw-semibold"><?= h($category[$nameColumn]) ?></td><td><?= h($category[$descriptionColumn] ?? '—') ?></td>
        <td><span class="badge text-bg-light border"><?= (int)$category['jumlah_alat'] ?> jenis</span></td>
        <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="kategori.php?edit=<?= (int)$category[$idColumn] ?>"><i class="bi bi-pencil"></i></a>
            <form method="post" class="d-inline" onsubmit="return confirm('Hapus kategori ini? Kategori yang digunakan alat tidak dapat dihapus.')"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$category[$idColumn] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td>
    </tr><?php endforeach; ?>
    <?php if (!$categories): ?><tr><td colspan="4" class="text-center text-muted py-4">Belum ada kategori.</td></tr><?php endif; ?></tbody>
</table></div></div>
<div class="modal fade" id="modalKategori" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <div class="modal-header"><h2 class="modal-title fs-5"><?= $editing ? 'Edit Kategori' : 'Tambah Kategori' ?></h2><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing[$idColumn] ?? 0) ?>">
        <label class="form-label">Nama kategori</label><input class="form-control mb-3" name="nama_kategori" maxlength="<?= (int)(columnMaxLength('kategori', $nameColumn) ?? 255) ?>" required value="<?= h($editing[$nameColumn] ?? '') ?>">
        <?php if ($descriptionColumn): ?><label class="form-label">Deskripsi</label><textarea class="form-control" name="deskripsi" maxlength="<?= (int)(columnMaxLength('kategori', $descriptionColumn) ?? 255) ?>" rows="3"><?= h($editing[$descriptionColumn] ?? '') ?></textarea><?php endif; ?>
    </div><div class="modal-footer"><a class="btn btn-light" href="kategori.php">Batal</a><button class="btn btn-primary">Simpan</button></div>
</form></div></div>
<?php if ($editing): ?><script>document.addEventListener("DOMContentLoaded", function () { new bootstrap.Modal(document.getElementById("modalKategori")).show(); });</script><?php endif; pageFooter(); ?>
