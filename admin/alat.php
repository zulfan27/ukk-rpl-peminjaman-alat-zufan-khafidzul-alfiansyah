<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/label_studio.php';

$idColumn = firstColumn('alat', ['id_alat', 'id']);
$nameColumn = firstColumn('alat', ['nama_alat', 'nama', 'name']);
$stockColumn = firstColumn('alat', ['stok', 'stock', 'jumlah']);
$conditionColumn = firstColumn('alat', ['kondisi', 'condition']);
$codeColumn = firstColumn('alat', ['kode_alat', 'kode', 'code']);
$barcodeColumn = firstColumn('alat', ['barcode']);
$categoryIdColumn = firstColumn('alat', ['id_kategori', 'kategori_id']);
$descriptionColumn = firstColumn('alat', ['keterangan', 'deskripsi']);
$photoColumn = firstColumn('alat', ['foto_alat']);
$canManage = (currentUser()['role'] ?? '') === 'admin';
if (!$idColumn || !$nameColumn || !$stockColumn || !$categoryIdColumn || !$codeColumn) {
    throw new RuntimeException('Struktur tabel alat belum mendukung pengelolaan inventaris.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!$canManage) {
        http_response_code(403);
        exit('Hanya admin yang dapat mengubah data alat.');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $unitCountStatement = executeStatement('SELECT COUNT(*) AS total FROM inventaris_unit WHERE id_alat = ?', 'i', [$id]);
        $unitCount = (int)(statementRow($unitCountStatement)['total'] ?? 0);
        mysqli_stmt_close($unitCountStatement);
        if ($unitCount > 0) {
            redirectTo('alat.php?error=' . urlencode('Alat sudah memiliki identitas unit barcode dan tidak dapat dihapus.'));
        }
        $loanEquipmentId = firstColumn('peminjaman', ['id_alat', 'alat_id']);
        if ($loanEquipmentId) {
            $usage = executeStatement("SELECT COUNT(*) AS total FROM peminjaman WHERE `$loanEquipmentId` = ?", 'i', [$id]);
            $used = (int)(statementRow($usage)['total'] ?? 0);
            mysqli_stmt_close($usage);
            if ($used > 0) {
                redirectTo('alat.php?error=' . urlencode('Alat sudah tercatat pada transaksi dan tidak dapat dihapus.'));
            }
        }
        $photoStatement = $photoColumn ? executeStatement("SELECT `$photoColumn` AS foto FROM alat WHERE `$idColumn` = ?", 'i', [$id]) : null;
        $oldPhoto = $photoStatement ? (statementRow($photoStatement)['foto'] ?? null) : null;
        if ($photoStatement) {
            mysqli_stmt_close($photoStatement);
        }
        $statement = executeStatement("DELETE FROM alat WHERE `$idColumn` = ?", 'i', [$id]);
        $deleted = mysqli_stmt_affected_rows($statement) === 1;
        mysqli_stmt_close($statement);
        if (!$deleted) {
            redirectTo('alat.php?error=' . urlencode('Data alat tidak ditemukan.'));
        }
        writeActivity('Menghapus alat', 'ID alat: ' . $id);
        deleteEquipmentPhoto($oldPhoto);
        redirectTo('alat.php?pesan=' . urlencode('Data alat berhasil dihapus.'));
    }
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['nama_alat'] ?? ''));
        $code = strtoupper(trim((string)($_POST['kode_alat'] ?? '')));
        $categoryId = (int)($_POST['id_kategori'] ?? 0);
        $stock = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
        $condition = trim((string)($_POST['kondisi'] ?? 'baik'));
        $description = trim((string)($_POST['keterangan'] ?? ''));
        if ($name === '' || $code === '' || $categoryId < 1 || $stock === false || $stock < 0 || !in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true) || !preg_match('/\A[A-Za-z0-9 .\-$\/+%]+\z/', $code)) {
            redirectTo('alat.php?error=' . urlencode('Periksa nama, kode inventaris Code 39, kategori, stok, dan kondisi alat.'));
        }
        if (!fitsColumn('alat', $nameColumn, $name) || !fitsColumn('alat', $codeColumn, $code) || !fitsColumn('alat', $descriptionColumn, $description)) {
            redirectTo('alat.php?error=' . urlencode('Panjang nama, kode, atau keterangan melebihi batas kolom database.'));
        }
        $categoryExists = executeStatement('SELECT COUNT(*) AS total FROM kategori WHERE id_kategori = ?', 'i', [$categoryId]);
        $validCategory = (int)(statementRow($categoryExists)['total'] ?? 0) === 1;
        mysqli_stmt_close($categoryExists);
        if (!$validCategory) {
            redirectTo('alat.php?error=' . urlencode('Kategori yang dipilih tidak ditemukan.'));
        }
        foreach (array_filter([$codeColumn, $barcodeColumn]) as $uniqueColumn) {
            $uniqueSql = "SELECT COUNT(*) AS total FROM alat WHERE `$uniqueColumn` = ?" . ($id > 0 ? " AND `$idColumn` <> ?" : '');
            $unique = executeStatement($uniqueSql, $id > 0 ? 'si' : 's', $id > 0 ? [$code, $id] : [$code]);
            $duplicate = (int)(statementRow($unique)['total'] ?? 0);
            mysqli_stmt_close($unique);
            if ($duplicate > 0) {
                redirectTo('alat.php?error=' . urlencode('Kode inventaris tersebut sudah digunakan sebagai kode atau barcode alat lain.'));
            }
        }
        if (!$photoColumn) {
            redirectTo('alat.php?error=' . urlencode('Kolom foto_alat belum tersedia. Jalankan database/foto_alat_migration.sql terlebih dahulu.'));
        }

        $existing = null;
        if ($id > 0) {
            $existingStatement = executeStatement("SELECT `$photoColumn` AS foto FROM alat WHERE `$idColumn` = ?", 'i', [$id]);
            $existing = statementRow($existingStatement);
            mysqli_stmt_close($existingStatement);
            if (!$existing) {
                redirectTo('alat.php?error=' . urlencode('Data alat yang akan diedit tidak ditemukan.'));
            }
        }
        $oldPhoto = $existing['foto'] ?? null;
        $newPhoto = null;
        try {
            $newPhoto = uploadEquipmentPhoto($_FILES['foto_alat'] ?? []);
        } catch (RuntimeException $exception) {
            redirectTo('alat.php?error=' . urlencode($exception->getMessage()));
        }
        $removePhoto = isset($_POST['hapus_foto']) && $_POST['hapus_foto'] === '1';
        if ($id === 0 && !$newPhoto) {
            redirectTo('alat.php?error=' . urlencode('Foto wajib diunggah saat menambahkan alat.'));
        }
        $savedPhoto = $newPhoto ?? ($removePhoto ? null : $oldPhoto);

        $fields = [];
        $values = [];
        $types = '';
        $add = static function (string $field, $value, string $type) use (&$fields, &$values, &$types): void {
            $fields[] = $field;
            $values[] = $value;
            $types .= $type;
        };
        $add($nameColumn, $name, 's');
        $add($categoryIdColumn, $categoryId, 'i');
        $add($stockColumn, $stock, 'i');
        if ($conditionColumn) {
            $add($conditionColumn, $condition, 's');
        }
        $add($codeColumn, $code, 's');
        if ($descriptionColumn) {
            $add($descriptionColumn, $description, 's');
        }
        $add($photoColumn, $savedPhoto, 's');
        $committed = false;
        try {
            mysqli_begin_transaction($conn);
            if ($id > 0) {
                $sets = implode(', ', array_map(static fn($field) => "`$field` = ?", $fields));
                $values[] = $id;
                $types .= 'i';
                $statement = executeStatement("UPDATE alat SET $sets WHERE `$idColumn` = ?", $types, $values);
                mysqli_stmt_close($statement);
                writeActivity('Memperbarui alat', $name . ' (' . $code . ')');
                $message = 'Data alat berhasil diperbarui.';
            } else {
                $fieldSql = implode(', ', array_map(static fn($field) => "`$field`", $fields));
                $statement = executeStatement('INSERT INTO alat (' . $fieldSql . ') VALUES (' . implode(', ', array_fill(0, count($fields), '?')) . ')', $types, $values);
                mysqli_stmt_close($statement);
                writeActivity('Menambahkan alat', $name . ' (' . $code . ')');
                $message = 'Data alat berhasil ditambahkan.';
            }
            mysqli_commit($conn);
            $committed = true;
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            if ($newPhoto) {
                deleteEquipmentPhoto($newPhoto);
            }
            redirectTo('alat.php?error=' . urlencode('Data alat gagal disimpan: ' . $exception->getMessage()));
        }
        if ($committed && $oldPhoto && $oldPhoto !== $savedPhoto) {
            deleteEquipmentPhoto($oldPhoto);
        }
        redirectTo('alat.php?pesan=' . urlencode($message));
    }
}

$categories = statementRows(executeStatement('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori'));
$query = trim((string)($_GET['q'] ?? ''));
$categoryFilter = filter_var($_GET['kategori'] ?? 0, FILTER_VALIDATE_INT);
$categoryFilter = $categoryFilter === false || $categoryFilter < 0 ? 0 : $categoryFilter;
$conditionFilter = trim((string)($_GET['kondisi'] ?? ''));
$availabilityFilter = trim((string)($_GET['stok'] ?? ''));
$items = equipmentCatalog($query, $categoryFilter, $conditionFilter, $availabilityFilter);
$editId = (int)($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $editStatement = executeStatement("SELECT a.*, k.nama_kategori FROM alat a INNER JOIN kategori k ON a.`$categoryIdColumn` = k.id_kategori WHERE a.`$idColumn` = ? LIMIT 1", 'i', [$editId]);
    $editing = statementRow($editStatement);
    mysqli_stmt_close($editStatement);
}

$labelData = loadLabelToolsData();
$labelTools = $labelData['tools'];
$requestedLabelIds = $_GET['ids'] ?? [];
if (!is_array($requestedLabelIds)) {
    $requestedLabelIds = [$requestedLabelIds];
}
$requestedLabelIds = array_values(array_filter(array_map('intval', $requestedLabelIds), static fn($id) => $id > 0));
$requestedLabelQuantity = filter_var($_GET['quantity'] ?? null, FILTER_VALIDATE_INT);
$requestedLabelQuantity = $requestedLabelQuantity !== false && $requestedLabelQuantity !== null ? max(1, min(100, $requestedLabelQuantity)) : 1;

pageHeader('Inventaris Lab', 'alat');
showMessage();
?>
<?php if (!$photoColumn): ?><div class="alert alert-warning">Fitur foto menunggu migrasi database. Jalankan <code>database/foto_alat_migration.sql</code> satu kali.</div><?php endif; ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <ul class="nav nav-pills gap-2">
        <li class="nav-item">
            <a class="nav-link active" href="alat.php">
                <i class="bi bi-grid me-1"></i>Inventaris Lab (<?= count($labelTools) ?>)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link bg-white border text-dark" href="unit_alat.php">
                <i class="bi bi-list-ol me-1 text-primary"></i>Tabel 1 Barang Beda Unit (<?= array_sum(array_map(static fn($t) => count($t['units']), $labelTools)) ?> unit)
            </a>
        </li>
    </ul>
    <div class="d-flex flex-wrap gap-2">
        <a href="label_alat.php" class="btn btn-outline-primary"><i class="bi bi-upc me-1"></i>Halaman Semua Label</a>
        <button type="button" class="btn btn-outline-primary" id="openLabelPanel"><i class="bi bi-upc-scan me-1"></i>Cetak Label Cepat</button>
        <?php if ($canManage): ?><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalAlat"><i class="bi bi-plus-lg me-1"></i>Tambah Alat</button><?php endif; ?>
    </div>
</div>
<form class="card card-body border-0 shadow-sm mb-3" method="get">
    <div class="row g-2">
        <div class="col-md-4"><input class="form-control" name="q" value="<?= h($query) ?>" placeholder="Cari nama atau kode inventaris"></div>
        <div class="col-md-3"><select class="form-select" name="kategori"><option value="0">Semua kategori</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id_kategori'] ?>" <?= $categoryFilter === (int)$category['id_kategori'] ? 'selected' : '' ?>><?= h($category['nama_kategori']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><select class="form-select" name="kondisi"><option value="">Semua kondisi</option><?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $condition): ?><option value="<?= h($condition) ?>" <?= $conditionFilter === $condition ? 'selected' : '' ?>><?= h(ucfirst($condition)) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><select class="form-select" name="stok"><option value="">Semua stok</option><option value="available" <?= $availabilityFilter === 'available' ? 'selected' : '' ?>>Tersedia</option><option value="empty" <?= $availabilityFilter === 'empty' ? 'selected' : '' ?>>Habis</option></select></div>
        <div class="col-md-1 d-grid"><button class="btn btn-outline-primary" title="Terapkan filter"><i class="bi bi-search"></i></button></div>
    </div>
</form>
<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>Foto / Alat</th><th>Kategori</th><th>Barcode Code-128</th><th>Stok</th><th>Kondisi</th><th>Keterangan</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        <?php $unitsCountMap = []; foreach ($labelTools as $lt) { $unitsCountMap[(int)$lt['id']] = count($lt['units']); } ?>
        <?php foreach ($items as $item): ?>
            <?php $stock = (int)$item[$stockColumn]; $condition = (string)($item[$conditionColumn] ?? 'baik'); $itemUnitCount = $unitsCountMap[(int)$item[$idColumn]] ?? 0; ?>
            <tr>
                <td><div class="d-flex align-items-center gap-3"><img src="<?= h(equipmentPhotoUrl($item[$photoColumn] ?? null, true)) ?>" alt="Foto <?= h($item[$nameColumn]) ?>" class="rounded object-fit-cover border" width="64" height="56"><div><a class="fw-semibold text-decoration-none" href="../detail_alat.php?id=<?= (int)$item[$idColumn] ?>"><?= h($item[$nameColumn]) ?></a><div class="small text-muted"><?= h($item[$codeColumn]) ?></div></div></div></td>
                <td><?= h($item['nama_kategori'] ?? '—') ?></td>
                <td><code><?= h($item[$codeColumn]) ?></code><div class="small text-muted"><a class="text-decoration-none" href="unit_alat.php?alat_id=<?= (int)$item[$idColumn] ?>"><?= $itemUnitCount ?> unit berbeda <i class="bi bi-arrow-right-short"></i></a></div></td>
                <td><span class="badge <?= $stock > 0 ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $stock ?> tersedia</span></td>
                <td><span class="badge <?= $condition === 'baik' ? 'text-bg-success' : ($condition === 'rusak ringan' ? 'text-bg-warning' : 'text-bg-danger') ?>"><?= h($condition) ?></span></td>
                <td><?= h($item[$descriptionColumn] ?? '—') ?></td>
                <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-secondary" title="Detail" href="../detail_alat.php?id=<?= (int)$item[$idColumn] ?>"><i class="bi bi-eye"></i></a>
                    <button class="btn btn-sm btn-outline-success open-one-label" type="button" data-id="<?= (int)$item[$idColumn] ?>" title="Cetak Label"><i class="bi bi-printer"></i></button>
                    <?php if ($canManage): ?>
                        <a class="btn btn-sm btn-outline-primary" title="Edit" href="alat.php?edit=<?= (int)$item[$idColumn] ?>"><i class="bi bi-pencil"></i></a>
                        <form method="post" class="d-inline" onsubmit="return confirm('Hapus alat ini?')"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$item[$idColumn] ?>"><button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$items): ?><tr><td colspan="7" class="text-center text-muted py-4">Tidak ada alat yang cocok dengan filter.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div></div>

<div class="modal fade" id="assetLabelModal" tabindex="-1" aria-labelledby="assetLabelTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content border-0 shadow-lg">
        <div class="modal-header text-white" style="background:linear-gradient(120deg,#102a50,#176ee8)"><div><h2 class="modal-title fs-5 fw-bold" id="assetLabelTitle">Cetak Label Inventaris &amp; Barcode Aset</h2><p class="small mb-0 opacity-75">Desain stiker 3 zona (Panel Logo Biru | Nama Alat | ID Unik &amp; Barcode Code-128) siap cetak A4.</p></div><button class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body p-3 p-lg-4">
            <?php renderLabelStudioBody($labelTools); ?>
        </div>
    </div></div>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="modalAlat" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" enctype="multipart/form-data" class="modal-content">
    <div class="modal-header"><h2 class="modal-title fs-5"><?= $editing ? 'Edit Alat' : 'Tambah Alat' ?></h2><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing[$idColumn] ?? 0) ?>">
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Nama alat</label><input class="form-control" name="nama_alat" maxlength="<?= (int)(columnMaxLength('alat', $nameColumn) ?? 255) ?>" required value="<?= h($editing[$nameColumn] ?? '') ?>"></div>
            <div class="col-md-6"><label class="form-label">Kode alat / barcode lama</label><input class="form-control" name="kode_alat" maxlength="<?= (int)(columnMaxLength('alat', $codeColumn) ?? 255) ?>" pattern="[A-Za-z0-9 .\-$/+%]+" required value="<?= h($editing[$codeColumn] ?? '') ?>"><div class="form-text">Kode inventaris lama tetap dipertahankan. Unit label memakai barcode Code-128.</div></div>
            <div class="col-md-6"><label class="form-label">Kategori</label><select class="form-select" name="id_kategori" required><option value="">Pilih kategori</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id_kategori'] ?>" <?= (int)($editing[$categoryIdColumn] ?? 0) === (int)$category['id_kategori'] ? 'selected' : '' ?>><?= h($category['nama_kategori']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3"><label class="form-label">Stok</label><input class="form-control" type="number" min="0" name="stok" value="<?= h($editing[$stockColumn] ?? 0) ?>" required></div>
            <div class="col-md-3"><label class="form-label">Kondisi</label><select class="form-select" name="kondisi"><?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $condition): ?><option value="<?= h($condition) ?>" <?= ($editing[$conditionColumn] ?? 'baik') === $condition ? 'selected' : '' ?>><?= h(ucfirst($condition)) ?></option><?php endforeach; ?></select></div>
            <?php if ($barcodeColumn): ?><div class="col-md-6"><label class="form-label">Barcode saat ini</label><input class="form-control" value="<?= h($editing[$barcodeColumn] ?? $editing[$codeColumn] ?? '') ?>" readonly><div class="form-text">Barcode lama pada tabel alat tidak diubah oleh cetak label.</div></div><?php endif; ?>
            <?php if ($descriptionColumn): ?><div class="col-12"><label class="form-label">Keterangan singkat</label><textarea class="form-control" name="keterangan" maxlength="<?= (int)(columnMaxLength('alat', $descriptionColumn) ?? 255) ?>" rows="2"><?= h($editing[$descriptionColumn] ?? '') ?></textarea></div><?php endif; ?>
            <div class="col-md-6"><label class="form-label">Foto alat <?= $editing ? '(opsional jika tetap memakai foto lama)' : '(wajib)' ?></label><input id="photoInput" class="form-control" type="file" name="foto_alat" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" <?= $editing ? '' : 'required' ?>><div class="form-text">JPG, JPEG, PNG, atau WEBP. Maksimal 2 MB.</div>
                <?php if ($editing && $photoColumn && !empty($editing[$photoColumn])): ?><div class="form-check mt-2"><input class="form-check-input" id="deletePhoto" type="checkbox" name="hapus_foto" value="1"><label class="form-check-label" for="deletePhoto">Hapus foto lama dan gunakan placeholder</label></div><?php endif; ?>
            </div>
            <div class="col-md-6"><img id="photoPreview" src="<?= h(equipmentPhotoUrl($editing[$photoColumn] ?? null, true)) ?>" class="rounded border object-fit-cover w-100" style="height:180px" alt="Preview foto alat"></div>
        </div>
    </div>
    <div class="modal-footer"><a class="btn btn-light" href="alat.php">Batal</a><button class="btn btn-primary">Simpan alat</button></div>
</form></div></div>
<?php endif; ?>
<?php
renderLabelStudioStylesAndScript($labelTools, $requestedLabelIds, $requestedLabelQuantity, true, false);
if ($editing):
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    new bootstrap.Modal(document.getElementById('modalAlat')).show();
});
</script>
<?php
endif;
pageFooter();
?>
