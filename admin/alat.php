<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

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

$borrowedColumn = firstColumn('peminjaman', ['jumlah', 'quantity']);
$loanToolColumn = firstColumn('peminjaman', ['id_alat', 'alat_id']);
$loanStatusColumn = firstColumn('peminjaman', ['status', 'status_peminjaman']);
$capacityByTool = [];
if ($borrowedColumn && $loanToolColumn && $loanStatusColumn) {
    $borrowedStatement = mysqli_query($conn, "SELECT `$loanToolColumn` AS id_alat, COALESCE(SUM(CASE WHEN `$loanStatusColumn` = 'disetujui' THEN `$borrowedColumn` ELSE 0 END), 0) AS borrowed FROM peminjaman GROUP BY `$loanToolColumn`");
    if (!$borrowedStatement) {
        throw new RuntimeException('Tidak dapat menghitung unit alat yang sedang dipinjam: ' . mysqli_error($conn));
    }
    while ($row = mysqli_fetch_assoc($borrowedStatement)) {
        $capacityByTool[(int)$row['id_alat']] = (int)$row['borrowed'];
    }
}
$unitStatement = mysqli_query($conn, 'SELECT id_alat, nomor_unit, id_unik, barcode_value FROM inventaris_unit ORDER BY id_alat, nomor_unit');
if (!$unitStatement) {
    throw new RuntimeException('Tabel inventaris_unit belum tersedia. Jalankan database/inventaris_unit_migration.sql terlebih dahulu: ' . mysqli_error($conn));
}
$unitsByTool = [];
while ($row = mysqli_fetch_assoc($unitStatement)) {
    $unitsByTool[(int)$row['id_alat']][] = [
        'number' => (int)$row['nomor_unit'],
        'id' => (string)$row['id_unik'],
        'barcode' => (string)$row['barcode_value'],
    ];
}
$catalogForLabels = equipmentCatalog();
$labelTools = [];
foreach ($catalogForLabels as $tool) {
    $id = (int)$tool[$idColumn];
    $savedUnits = $unitsByTool[$id] ?? [];
    $capacity = (int)$tool[$stockColumn] + ($capacityByTool[$id] ?? 0);
    $capacity = max($capacity, count($savedUnits));
    $labelTools[] = [
        'id' => $id,
        'name' => (string)$tool[$nameColumn],
        'code' => (string)$tool[$codeColumn],
        'category' => (string)$tool['nama_kategori'],
        'stock' => (int)$tool[$stockColumn],
        'condition' => (string)($tool[$conditionColumn] ?? 'baik'),
        'photo' => (string)($tool[$photoColumn] ?? ''),
        'capacity' => $capacity,
        'units' => $savedUnits,
    ];
}
$requestedLabelIds = $_GET['ids'] ?? [];
if (!is_array($requestedLabelIds)) {
    $requestedLabelIds = [$requestedLabelIds];
}
$requestedLabelIds = array_values(array_filter(array_map('intval', $requestedLabelIds), static fn($id) => $id > 0));
$requestedLabelQuantity = filter_var($_GET['quantity'] ?? null, FILTER_VALIDATE_INT);
$requestedLabelQuantity = $requestedLabelQuantity !== false && $requestedLabelQuantity !== null ? max(1, min(100, $requestedLabelQuantity)) : 1;
$settingsJson = json_encode($labelTools, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

pageHeader('Inventaris Lab', 'alat');
showMessage();
?>
<?php if (!$photoColumn): ?><div class="alert alert-warning">Fitur foto menunggu migrasi database. Jalankan <code>database/foto_alat_migration.sql</code> satu kali.</div><?php endif; ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <p class="text-muted mb-0">Kelola inventaris, lihat detail, dan cetak identitas barcode aset tersimpan.</p>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-success" id="openLabelPanel"><i class="bi bi-upc-scan me-1"></i>Cetak Label Inventaris & Barcode Aset</button>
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
        <?php foreach ($items as $item): ?>
            <?php $stock = (int)$item[$stockColumn]; $condition = (string)($item[$conditionColumn] ?? 'baik'); ?>
            <tr>
                <td><div class="d-flex align-items-center gap-3"><img src="<?= h(equipmentPhotoUrl($item[$photoColumn] ?? null, true)) ?>" alt="Foto <?= h($item[$nameColumn]) ?>" class="rounded object-fit-cover border" width="64" height="56"><div><a class="fw-semibold text-decoration-none" href="../detail_alat.php?id=<?= (int)$item[$idColumn] ?>"><?= h($item[$nameColumn]) ?></a><div class="small text-muted"><?= h($item[$codeColumn]) ?></div></div></div></td>
                <td><?= h($item['nama_kategori'] ?? '—') ?></td>
                <td><code><?= h($item[$codeColumn]) ?></code><div class="small text-muted">Identitas unit Code-128</div></td>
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
        <div class="modal-header text-white" style="background:#12294b"><div><h2 class="modal-title fs-5 fw-bold" id="assetLabelTitle">Cetak Label Inventaris &amp; Barcode Aset</h2><p class="small mb-0 opacity-75">Desain stiker 3 zona (Logo | Nama Alat | ID Unik &amp; Barcode Code-128) siap cetak A4.</p></div><button class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body p-3 p-lg-4">
            <div class="row g-4 label-controls">
                <section class="col-lg-7">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2"><div><h3 class="h6 fw-bold mb-1">Pilih alat &amp; jumlah salinan</h3><div class="small text-muted">Jumlah tidak boleh melampaui unit aset yang tercatat.</div></div><div class="btn-group btn-group-sm"><button type="button" id="selectAllUnits" class="btn btn-outline-primary">Pilih Semua</button><button type="button" id="clearAllUnits" class="btn btn-outline-secondary">Batalkan Pilihan</button></div></div>
                    <div class="row g-2" id="assetUnitOptions">
                        <?php foreach ($labelTools as $tool): ?>
                            <?php $registered = count($tool['units']); ?>
                            <div class="col-md-6"><label class="asset-option border rounded-3 p-2 h-100 d-flex gap-2 align-items-start">
                                <input class="form-check-input mt-1 asset-select" type="checkbox" value="<?= (int)$tool['id'] ?>" aria-label="Pilih <?= h($tool['name']) ?>" <?= $tool['capacity'] > 0 ? '' : 'disabled' ?>>
                                <img src="<?= h(equipmentPhotoUrl($tool['photo'] ?: null, true)) ?>" alt="" width="44" height="40" class="rounded object-fit-cover border flex-shrink-0">
                                <span class="flex-grow-1 overflow-hidden"><strong class="d-block text-truncate"><?= h($tool['name']) ?></strong><small class="text-muted"><?= h($tool['code']) ?> · <?= h($tool['category']) ?></small><small class="d-block text-muted"><span class="registered-units"><?= $registered ?></span>/<?= (int)$tool['capacity'] ?> identitas unit</small></span>
                                <input class="form-control form-control-sm asset-quantity" type="number" min="1" max="<?= (int)$tool['capacity'] ?>" value="<?= $tool['capacity'] > 0 ? 1 : 0 ?>" data-id="<?= (int)$tool['id'] ?>" style="width:68px" aria-label="Jumlah label <?= h($tool['name']) ?>" <?= $tool['capacity'] > 0 ? '' : 'disabled' ?>>
                            </label></div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <section class="col-lg-5">
                    <h3 class="h6 fw-bold mb-2">Pengaturan label</h3>
                    <label class="form-label small mb-1" for="assetIdFormat">Format ID unik</label><input id="assetIdFormat" class="form-control form-control-sm mb-1" maxlength="100" value="SMKPKP01/{YEAR}/{CODE}/{UNIT}">
                    <div class="form-text mb-3">Token tersedia: {CODE}, {YEAR}, dan {UNIT}. Pertahankan {CODE} serta {UNIT} agar barcode setiap aset berbeda.</div>
                    <div class="row g-2 mb-3">
                        <div class="col-4"><label class="form-label small mb-1" for="assetLabelWidth">Lebar (mm)</label><input id="assetLabelWidth" class="form-control form-control-sm" type="number" min="85" max="95" value="92"></div>
                        <div class="col-4"><label class="form-label small mb-1" for="assetLabelHeight">Tinggi (mm)</label><input id="assetLabelHeight" class="form-control form-control-sm" type="number" min="35" max="46" value="42"></div>
                        <div class="col-4"><label class="form-label small mb-1" for="assetLabelGap">Jarak (mm)</label><input id="assetLabelGap" class="form-control form-control-sm" type="number" min="1" max="8" value="4"></div>
                    </div>
                    <label class="form-label small mb-1" for="assetLogoColor">Warna panel logo</label><div class="d-flex align-items-center gap-2 mb-3"><input id="assetLogoColor" class="form-control form-control-color" type="color" value="#dc3545" title="Pilih warna panel logo"><span class="small text-muted">Warna akan tampil pada label cetak.</span></div>
                    <div class="alert alert-light border small mb-0"><i class="bi bi-shield-check me-1 text-success"></i>Setiap nomor unit dan barcode disimpan permanen dengan indeks unik di database.</div>
                    <div id="labelStatus" class="small mt-2" role="status" aria-live="polite"></div>
                </section>
            </div>
            <hr class="my-4 label-controls">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 label-controls"><div><h3 class="h6 fw-bold mb-1">Live Preview Stiker Aset</h3><div id="labelSummary" class="small text-muted">Pilih alat untuk melihat preview label A4 dua kolom.</div></div><div class="d-flex gap-2"><button type="button" id="previewPrint" class="btn btn-outline-primary"><i class="bi bi-eye me-1"></i>Preview Cetak</button><button type="button" id="printAssetLabels" class="btn btn-success"><i class="bi bi-printer me-1"></i>Print Label Aset</button></div></div>
            <div id="assetLabelSheet" class="asset-label-sheet" aria-live="polite"></div>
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
<style>
.asset-option { background:#fff; cursor:pointer; transition:border-color .15s,background .15s; }
.asset-option:has(.asset-select:checked) { border-color:#198754!important; background:#f0fbf5; }
.asset-label-sheet { --sticker-width:92mm; --sticker-height:42mm; --sticker-gap:4mm; display:grid; grid-template-columns:repeat(2,minmax(0,var(--sticker-width))); justify-content:center; gap:var(--sticker-gap); background:#f4f6f9; padding:8mm; min-height:48mm; }
.asset-sticker { box-sizing:border-box; width:var(--sticker-width); height:var(--sticker-height); display:grid; grid-template-columns:21mm 1fr; grid-template-rows:10mm 1fr; overflow:hidden; border:.25mm solid #233b5c; border-radius:1.5mm; color:#142137; background:#fff; break-inside:avoid; page-break-inside:avoid; }
.asset-sticker-logo { grid-row:1/3; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:2mm; padding:2mm; background:var(--logo-color,#dc3545); color:#fff; }
.asset-sticker-logo img { width:13mm; height:13mm; object-fit:contain; filter:drop-shadow(0 .3mm .4mm #0004); }
.asset-sticker-logo span { font-size:2mm; line-height:1.05; font-weight:800; text-align:center; }
.asset-sticker-title { display:flex; align-items:center; padding:1mm 3mm; overflow:hidden; background:#102a50; color:#fff; font-size:3.5mm; line-height:1.1; font-weight:800; text-transform:uppercase; }
.asset-sticker-identity { display:grid; grid-template-columns:1fr; grid-template-rows:auto minmax(0,1fr) auto; gap:.5mm; padding:1mm 2mm; overflow:hidden; background:#fff; }
.asset-sticker-id { overflow:hidden; color:#102a50; font-family:Arial,sans-serif; font-size:2.45mm; line-height:1.05; font-weight:700; white-space:nowrap; text-overflow:clip; }
.asset-sticker-barcode { width:100%; min-height:0; height:100%; display:flex; align-items:center; justify-content:center; }
.asset-sticker-barcode svg { width:100%; height:100%; max-height:15mm; }
.asset-sticker-human { text-align:center; color:#172033; font-family:Consolas,monospace; font-size:2mm; line-height:1; white-space:nowrap; overflow:hidden; }
@media print {
    @page { size:A4 portrait; margin:8mm; }
    html,body { width:194mm!important; margin:0!important; padding:0!important; background:#fff!important; }
    body * { visibility:hidden!important; }
    #assetLabelModal,#assetLabelModal * { visibility:visible!important; }
    body > .modal-backdrop { display:none!important; }
    #assetLabelModal { display:block!important; position:static!important; width:194mm!important; height:auto!important; max-height:none!important; overflow:visible!important; padding:0!important; background:transparent!important; }
    #assetLabelModal .modal-dialog { width:194mm!important; max-width:194mm!important; margin:0!important; transform:none!important; }
    #assetLabelModal .modal-content,#assetLabelModal .modal-body { display:block!important; width:194mm!important; padding:0!important; border:0!important; border-radius:0!important; box-shadow:none!important; }
    #assetLabelModal .modal-header,#assetLabelModal .label-controls { display:none!important; }
    #assetLabelSheet { width:194mm!important; min-height:0!important; padding:0!important; margin:0!important; background:#fff!important; grid-template-columns:repeat(2,var(--sticker-width))!important; justify-content:center!important; gap:var(--sticker-gap)!important; }
    .asset-sticker { width:var(--sticker-width)!important; height:var(--sticker-height)!important; border-radius:0!important; print-color-adjust:exact!important; -webkit-print-color-adjust:exact!important; }
}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tools = <?= $settingsJson ?: '[]' ?>;
    const byId = new Map(tools.map(function (tool) { return [String(tool.id), tool]; }));
    const modalElement = document.getElementById('assetLabelModal');
    const modal = new bootstrap.Modal(modalElement);
    const sheet = document.getElementById('assetLabelSheet');
    const summary = document.getElementById('labelSummary');
    const status = document.getElementById('labelStatus');
    const formatInput = document.getElementById('assetIdFormat');
    const colorInput = document.getElementById('assetLogoColor');
    const widthInput = document.getElementById('assetLabelWidth');
    const heightInput = document.getElementById('assetLabelHeight');
    const gapInput = document.getElementById('assetLabelGap');
    const printButton = document.getElementById('printAssetLabels');
    const inputs = Array.from(document.querySelectorAll('.asset-quantity'));
    const checks = Array.from(document.querySelectorAll('.asset-select'));
    const initiallySelected = <?= json_encode($requestedLabelIds) ?>;
    const initialQuantity = <?= (int)$requestedLabelQuantity ?>;
    const patternText = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112';
    const patterns = patternText.split(' ');
    const savedSettings = JSON.parse(localStorage.getItem('asset-label-settings') || '{}');
    if (typeof savedSettings.format === 'string') formatInput.value = savedSettings.format;
    if (/^#[0-9a-f]{6}$/i.test(savedSettings.color || '')) colorInput.value = savedSettings.color;
    if (savedSettings.width) widthInput.value = savedSettings.width;
    if (savedSettings.height) heightInput.value = savedSettings.height;
    if (savedSettings.gap) gapInput.value = savedSettings.gap;

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (character) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[character];
        });
    }

    function makeBarcode(value) {
        if (!value || /[^\x20-\x7e]/.test(value) || value.length > 160) return '';
        const codes = [104];
        let checksum = 104;
        for (let index = 0; index < value.length; index += 1) {
            const code = value.charCodeAt(index) - 32;
            codes.push(code);
            checksum += code * (index + 1);
        }
        codes.push(checksum % 103, 106);
        const module = 1.5;
        const quiet = 10;
        let total = 0;
        codes.forEach(function (code) {
            for (const width of patterns[code]) total += Number(width);
        });
        const svgWidth = quiet * 2 + total * module;
        let cursor = quiet;
        let bars = '';
        codes.forEach(function (code) {
            Array.from(patterns[code]).forEach(function (width, index) {
                const barWidth = Number(width) * module;
                if (index % 2 === 0) bars += '<rect x="' + cursor + '" y="1" width="' + barWidth + '" height="54"/>';
                cursor += barWidth;
            });
        });
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + svgWidth + ' 56" role="img" aria-label="Barcode Code 128 ' + escapeHtml(value) + '" preserveAspectRatio="none"><rect width="100%" height="100%" fill="#fff"/><g fill="#111">' + bars + '</g></svg>';
    }

    function currentSelections() {
        return checks.filter(function (checkbox) { return checkbox.checked; }).map(function (checkbox) {
            const quantityInput = inputs.find(function (input) { return input.dataset.id === checkbox.value; });
            return {tool:byId.get(checkbox.value), quantity:Number(quantityInput.value), input:quantityInput};
        });
    }

    function formatIdentifier(code, unit) {
        return formatInput.value.replaceAll('{CODE}', code).replaceAll('{YEAR}', String(new Date().getFullYear())).replaceAll('{UNIT}', String(unit).padStart(2, '0'));
    }

    function updatePreview(dataByTool) {
        const selected = currentSelections();
        const stickers = [];
        let total = 0;
        const format = formatInput.value;
        const formatValid = format.length <= 100 && format.includes('{CODE}') && format.includes('{UNIT}') && /^[A-Za-z0-9 ._\/{}-]+$/.test(format);
        if (!formatValid) status.textContent = 'Format wajib memuat {CODE} dan {UNIT}, maksimal 100 karakter, tanpa simbol barcode yang tidak didukung.';
        else status.textContent = '';

        selected.forEach(function (selection) {
            const tool = selection.tool;
            if (!tool || !Number.isInteger(selection.quantity) || selection.quantity < 1 || selection.quantity > tool.capacity || !formatValid) return;
            total += selection.quantity;
            const units = (dataByTool && dataByTool[String(tool.id)]) || tool.units || [];
            for (let index = 0; index < selection.quantity; index += 1) {
                const existing = units[index];
                const unitNumber = existing ? Number(existing.number || existing.nomor_unit) : index >= units.length ? (units.length ? Math.max.apply(null, units.map(function (unit) { return Number(unit.number || unit.nomor_unit); })) + (index - units.length) + 1 : index + 1) : index + 1;
                const identity = existing ? (existing.id || existing.id_unik) : formatIdentifier(tool.code, unitNumber);
                const barcode = existing ? (existing.barcode || existing.barcode_value) : identity;
                const barcodeSvg = makeBarcode(barcode);
                if (!barcodeSvg) {
                    status.textContent = 'ID barcode untuk ' + tool.name + ' berisi karakter yang tidak didukung Code-128.';
                    return;
                }
                stickers.push('<article class="asset-sticker" style="--logo-color:' + escapeHtml(colorInput.value) + '"><div class="asset-sticker-logo"><img src="../assets/logo-peminjaman-lab.svg" alt=""><span>PEMINJAMAN<br>LAB</span></div><div class="asset-sticker-title">' + escapeHtml(tool.name) + '</div><div class="asset-sticker-identity"><div class="asset-sticker-id">' + escapeHtml(identity) + '</div><div class="asset-sticker-barcode">' + barcodeSvg + '</div><div class="asset-sticker-human">' + escapeHtml(barcode) + '</div></div></article>');
            }
        });
        sheet.style.setProperty('--sticker-width', Number(widthInput.value) + 'mm');
        sheet.style.setProperty('--sticker-height', Number(heightInput.value) + 'mm');
        sheet.style.setProperty('--sticker-gap', Number(gapInput.value) + 'mm');
        sheet.innerHTML = stickers.join('');
        summary.textContent = selected.length ? total + ' label · Grid A4 dua kolom · ' + widthInput.value + ' × ' + heightInput.value + ' mm' : 'Pilih alat untuk melihat preview label A4 dua kolom.';
        printButton.disabled = total === 0 || stickers.length !== total || !formatValid;
    }

    function persistSettings() {
        const settings = {format:formatInput.value,color:colorInput.value,width:widthInput.value,height:heightInput.value,gap:gapInput.value};
        localStorage.setItem('asset-label-settings', JSON.stringify(settings));
    }

    function openLabelPanel(selectedIds) {
        const selected = new Set((selectedIds || []).map(String));
        checks.forEach(function (checkbox) { checkbox.checked = selected.has(checkbox.value); });
        if (selected.size && initialQuantity > 1) {
            inputs.forEach(function (input) {
                if (selected.has(input.dataset.id)) {
                    input.value = Math.min(initialQuantity, Number(input.max));
                }
            });
        }
        modal.show();
        updatePreview();
    }

    document.getElementById('openLabelPanel').addEventListener('click', function () { openLabelPanel([]); });
    document.querySelectorAll('.open-one-label').forEach(function (button) {
        button.addEventListener('click', function () { openLabelPanel([button.dataset.id]); });
    });
    document.querySelectorAll('.open-mass-label').forEach(function (button) {
        button.addEventListener('click', function () { openLabelPanel(button.dataset.ids.split(',')); });
    });
    checks.forEach(function (checkbox) { checkbox.addEventListener('change', function () { updatePreview(); }); });
    inputs.forEach(function (input) {
        input.addEventListener('input', function () {
            const tool = byId.get(input.dataset.id);
            const amount = Number(input.value);
            if (tool && amount > tool.capacity) input.setCustomValidity('Maksimal unit aset: ' + tool.capacity + '.');
            else input.setCustomValidity('');
            input.reportValidity();
            updatePreview();
        });
    });
    [formatInput, colorInput, widthInput, heightInput, gapInput].forEach(function (input) {
        input.addEventListener('input', function () { persistSettings(); updatePreview(); });
        input.addEventListener('change', function () { persistSettings(); updatePreview(); });
    });
    document.getElementById('selectAllUnits').addEventListener('click', function () {
        checks.forEach(function (checkbox) { checkbox.checked = !checkbox.disabled; });
        updatePreview();
    });
    document.getElementById('clearAllUnits').addEventListener('click', function () {
        checks.forEach(function (checkbox) { checkbox.checked = false; });
        updatePreview();
    });
    document.getElementById('previewPrint').addEventListener('click', function () {
        updatePreview();
        sheet.scrollIntoView({behavior:'smooth', block:'start'});
    });
    printButton.addEventListener('click', async function () {
        const selected = currentSelections();
        const payload = selected.map(function (entry) { return {id:entry.tool.id, quantity:entry.quantity}; });
        if (!payload.length || !formatInput.value.includes('{CODE}') || !formatInput.value.includes('{UNIT}')) return;
        printButton.disabled = true;
        status.className = 'small mt-2 text-primary';
        status.textContent = 'Menyimpan identitas barcode aset ke database...';
        try {
            const body = new FormData();
            body.append('csrf_token', <?= json_encode(csrfToken()) ?>);
            body.append('units', JSON.stringify(payload));
            body.append('format', formatInput.value);
            const response = await fetch('label_units.php', {method:'POST', body:body, credentials:'same-origin'});
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Identitas label tidak dapat disimpan.');
            const savedUnits = {};
            result.items.forEach(function (item) { savedUnits[String(item.id)] = item.units; });
            updatePreview(savedUnits);
            if (!printButton.disabled) {
                status.className = 'small mt-2 text-success';
                status.textContent = 'Identitas unit unik tersimpan. Pilih printer dan pastikan skala cetak 100%.';
                window.print();
            }
        } catch (error) {
            status.className = 'small mt-2 text-danger';
            status.textContent = error.message || 'Terjadi kesalahan saat menyimpan identitas label.';
        } finally {
            printButton.disabled = false;
        }
    });

    if (initiallySelected.length) {
        openLabelPanel(initiallySelected);
    }
    <?php if ($editing): ?>
    new bootstrap.Modal(document.getElementById('modalAlat')).show();
    <?php endif; ?>
});
</script>
<?php pageFooter(); ?>
