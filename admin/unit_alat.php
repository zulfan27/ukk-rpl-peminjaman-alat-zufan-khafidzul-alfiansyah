<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/label_studio.php';

$canManage = (currentUser()['role'] ?? '') === 'admin';
$selectedToolId = filter_var($_REQUEST['alat_id'] ?? 0, FILTER_VALIDATE_INT);
$selectedToolId = $selectedToolId !== false && $selectedToolId > 0 ? $selectedToolId : 0;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'update_condition') {
    verifyCsrf();
    if (!$canManage) {
        http_response_code(403);
        exit('Hanya admin yang dapat mengubah kondisi unit.');
    }
    $unitId = filter_var($_POST['id_unit'] ?? 0, FILTER_VALIDATE_INT);
    $condition = trim((string)($_POST['kondisi'] ?? ''));
    $redirectSuffix = $selectedToolId > 0 ? '?alat_id=' . $selectedToolId : '';
    if (!$unitId || !in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'error=' . urlencode('Kondisi unit tidak valid.'));
    }
    $check = executeStatement('SELECT id_unit, nomor_unit, id_alat FROM inventaris_unit WHERE id_unit = ? LIMIT 1', 'i', [$unitId]);
    $unitRow = statementRow($check);
    mysqli_stmt_close($check);
    if (!$unitRow) {
        redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'error=' . urlencode('Unit barang tidak ditemukan.'));
    }
    $update = executeStatement("UPDATE inventaris_unit SET kondisi = ? WHERE id_unit = ?", 'si', [$condition, $unitId]);
    mysqli_stmt_close($update);
    writeActivity('Mengubah kondisi unit', 'Unit #' . str_pad((string)$unitRow['nomor_unit'], 2, '0', STR_PAD_LEFT) . ' alat #' . $unitRow['id_alat'] . ' menjadi ' . $condition);
    redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'pesan=' . urlencode('Kondisi unit berhasil diperbarui.'));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'update_barcode') {
    verifyCsrf();
    if (!$canManage) {
        http_response_code(403);
        exit('Hanya admin yang dapat mengubah barcode unit.');
    }
    $unitId = filter_var($_POST['id_unit'] ?? 0, FILTER_VALIDATE_INT);
    $newBarcode = trim((string)($_POST['barcode_value'] ?? ''));
    $redirectSuffix = $selectedToolId > 0 ? '?alat_id=' . $selectedToolId : '';

    if (!$unitId || $unitId < 1 || $newBarcode === '' || strlen($newBarcode) > 160 || code128Svg($newBarcode) === null) {
        redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'error=' . urlencode('Barcode unit tidak valid. Gunakan karakter ASCII Code-128 maksimal 160 karakter.'));
    }

    $unitStmt = executeStatement('SELECT id_unit, id_alat, nomor_unit FROM inventaris_unit WHERE id_unit = ? LIMIT 1', 'i', [$unitId]);
    $unitRow = statementRow($unitStmt);
    mysqli_stmt_close($unitStmt);
    if (!$unitRow) {
        redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'error=' . urlencode('Unit barang tidak ditemukan.'));
    }

    $dupStmt = executeStatement('SELECT COUNT(*) AS total FROM inventaris_unit WHERE barcode_value = ? AND id_unit <> ?', 'si', [$newBarcode, $unitId]);
    $duplicate = (int)(statementRow($dupStmt)['total'] ?? 0);
    mysqli_stmt_close($dupStmt);
    if ($duplicate > 0) {
        redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'error=' . urlencode('Barcode unit "' . $newBarcode . '" sudah dipakai oleh unit lain. Setiap unit harus berbeda.'));
    }

    $updateStmt = executeStatement('UPDATE inventaris_unit SET barcode_value = ? WHERE id_unit = ?', 'si', [$newBarcode, $unitId]);
    mysqli_stmt_close($updateStmt);
    writeActivity('Memperbarui barcode unit', 'Unit #' . str_pad((string)$unitRow['nomor_unit'], 2, '0', STR_PAD_LEFT) . ' -> ' . $newBarcode);
    redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'pesan=' . urlencode('Barcode unit berhasil diperbarui menjadi "' . $newBarcode . '".'));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'delete_unit') {
    verifyCsrf();
    if (!$canManage) {
        http_response_code(403);
        exit('Hanya admin yang dapat menghapus unit barang.');
    }
    $unitId = filter_var($_POST['id_unit'] ?? 0, FILTER_VALIDATE_INT);
    $redirectSuffix = $selectedToolId > 0 ? '?alat_id=' . $selectedToolId : '';
    if (!$unitId || $unitId < 1) {
        redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'error=' . urlencode('ID unit tidak valid.'));
    }

    mysqli_begin_transaction($conn);
    try {
        $unitColumns = tableColumns('inventaris_unit');
        $hasUnitStatus = in_array('status', $unitColumns, true);
        $hasUnitLoan = in_array('id_peminjaman', $unitColumns, true);
        $selectCols = 'id_unit, id_alat, nomor_unit, id_unik'
            . ($hasUnitStatus ? ', status' : '')
            . ($hasUnitLoan ? ', id_peminjaman' : '');
        $unitStmt = executeStatement("SELECT $selectCols FROM inventaris_unit WHERE id_unit = ? FOR UPDATE", 'i', [$unitId]);
        $unitRow = statementRow($unitStmt);
        mysqli_stmt_close($unitStmt);
        if (!$unitRow) {
            throw new RuntimeException('Unit barang tidak ditemukan.');
        }

        $toolId = (int)$unitRow['id_alat'];
        $stockColumn = firstColumn('alat', ['stok', 'stock', 'jumlah']);
        $toolIdColumn = firstColumn('alat', ['id_alat', 'id']);
        $toolStmt = executeStatement("SELECT `$stockColumn` AS stok FROM alat WHERE `$toolIdColumn` = ? FOR UPDATE", 'i', [$toolId]);
        $toolRow = statementRow($toolStmt);
        mysqli_stmt_close($toolStmt);

        $borrowedColumn = firstColumn('peminjaman', ['jumlah', 'quantity']);
        $loanToolColumn = firstColumn('peminjaman', ['id_alat', 'alat_id']);
        $loanStatusColumn = firstColumn('peminjaman', ['status', 'status_peminjaman']);
        $borrowedCount = 0;
        if ($borrowedColumn && $loanToolColumn && $loanStatusColumn) {
            $borrowedStmt = executeStatement(
                "SELECT COALESCE(SUM(`$borrowedColumn`), 0) AS borrowed FROM peminjaman WHERE `$loanToolColumn` = ? AND LOWER(`$loanStatusColumn`) IN ('disetujui', 'dipinjam', 'aktif', 'borrowed')",
                'i',
                [$toolId]
            );
            $borrowedCount = (int)(statementRow($borrowedStmt)['borrowed'] ?? 0);
            mysqli_stmt_close($borrowedStmt);
        }

        $orderedCols = 'id_unit' . ($hasUnitStatus ? ', status' : '') . ($hasUnitLoan ? ', id_peminjaman' : '');
        $orderedStmt = executeStatement("SELECT $orderedCols FROM inventaris_unit WHERE id_alat = ? ORDER BY nomor_unit ASC FOR UPDATE", 'i', [$toolId]);
        $orderedUnits = statementRows($orderedStmt);
        mysqli_stmt_close($orderedStmt);

        $explicitBorrowedCount = 0;
        foreach ($orderedUnits as $entry) {
            if (($hasUnitStatus && strtolower((string)($entry['status'] ?? '')) === 'dipinjam')
                || ($hasUnitLoan && $entry['id_peminjaman'] !== null)) {
                $explicitBorrowedCount++;
            }
        }
        $unmarkedBorrowed = max(0, $borrowedCount - $explicitBorrowedCount);
        $unmarkedRank = 0;
        foreach ($orderedUnits as $entry) {
            $entryExplicit = ($hasUnitStatus && strtolower((string)($entry['status'] ?? '')) === 'dipinjam')
                || ($hasUnitLoan && $entry['id_peminjaman'] !== null);
            if (!$entryExplicit) {
                $unmarkedRank++;
            }
            if ((int)$entry['id_unit'] === (int)$unitId) {
                break;
            }
        }

        $isExplicitBorrowed = ($hasUnitStatus && strtolower((string)($unitRow['status'] ?? '')) === 'dipinjam')
            || ($hasUnitLoan && $unitRow['id_peminjaman'] !== null);
        $unitLabel = 'Unit #' . str_pad((string)$unitRow['nomor_unit'], 2, '0', STR_PAD_LEFT);

        if ($isExplicitBorrowed || ($unmarkedBorrowed > 0 && $unmarkedRank <= $unmarkedBorrowed) || count($orderedUnits) <= $borrowedCount) {
            throw new RuntimeException($unitLabel . ' (' . $unitRow['id_unik'] . ') tidak dapat dihapus karena masih sedang dipinjam.');
        }

        $delStmt = executeStatement('DELETE FROM inventaris_unit WHERE id_unit = ?', 'i', [$unitId]);
        $deleted = mysqli_stmt_affected_rows($delStmt) === 1;
        mysqli_stmt_close($delStmt);
        if (!$deleted) {
            throw new RuntimeException('Gagal menghapus unit barang.');
        }

        if ($toolRow && (int)$toolRow['stok'] > 0) {
            $stockStmt = executeStatement("UPDATE alat SET `$stockColumn` = `$stockColumn` - 1 WHERE `$toolIdColumn` = ? AND `$stockColumn` > 0", 'i', [$toolId]);
            mysqli_stmt_close($stockStmt);
        }

        writeActivity('Menghapus unit barang', $unitLabel . ' (' . $unitRow['id_unik'] . ')');
        mysqli_commit($conn);
        redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'pesan=' . urlencode($unitLabel . ' berhasil dihapus.'));
    } catch (Throwable $exception) {
        mysqli_rollback($conn);
        redirectTo('unit_alat.php' . $redirectSuffix . ($redirectSuffix ? '&' : '?') . 'error=' . urlencode($exception->getMessage()));
    }
}

$labelData = loadLabelToolsData();
$labelTools = $labelData['tools'];
$allUnits = $labelData['units'];

$selectedTool = null;
foreach ($labelTools as $tool) {
    if ((int)$tool['id'] === $selectedToolId) {
        $selectedTool = $tool;
        break;
    }
}
if ($selectedToolId > 0 && !$selectedTool) {
    $selectedToolId = 0;
}

pageHeader('Unit per Barang', 'unit_alat');
showMessage();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <ul class="nav nav-pills gap-2">
            <li class="nav-item">
                <a class="nav-link bg-white border text-dark" href="alat.php">
                    <i class="bi bi-grid me-1 text-primary"></i>Inventaris Lab (<?= count($labelTools) ?>)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link active" href="unit_alat.php">
                    <i class="bi bi-list-ol me-1"></i>Tabel 1 Barang Beda Unit (<?= count($allUnits) ?> unit)
                </a>
            </li>
        </ul>
    </div>
    <a href="label_alat.php<?= $selectedToolId > 0 ? '?mode=both&ids[]=' . (int)$selectedToolId : '?mode=both' ?>" class="btn btn-primary">
        <i class="bi bi-upc me-1"></i>Cetak Label <?= $selectedTool ? h($selectedTool['name']) : 'Semua Unit' ?>
    </a>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="small fw-semibold text-muted text-uppercase mb-2">Pilih Barang untuk Melihat &amp; Mengatur Barcode Tiap Unitnya</div>
        <div class="d-flex flex-wrap gap-2">
            <a href="unit_alat.php" class="btn btn-sm <?= $selectedToolId === 0 ? 'btn-primary' : 'btn-outline-primary' ?>">
                Semua Barang (<?= count($labelTools) ?> tabel · <?= count($allUnits) ?> unit)
            </a>
            <?php foreach ($labelTools as $tool): ?>
                <a href="unit_alat.php?alat_id=<?= (int)$tool['id'] ?>" class="btn btn-sm <?= $selectedToolId === (int)$tool['id'] ? 'btn-primary' : 'btn-outline-secondary' ?>">
                    <?= h($tool['name']) ?> <span class="badge <?= $selectedToolId === (int)$tool['id'] ? 'bg-white text-primary' : 'text-bg-light border' ?> ms-1"><?= count($tool['units']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php foreach ($labelTools as $tool): ?>
    <?php if ($selectedToolId > 0 && (int)$tool['id'] !== $selectedToolId) { continue; } ?>
    <?php $toolUnits = $tool['units']; ?>
    <div class="card border-0 shadow-sm mb-4" id="tabel-unit-<?= (int)$tool['id'] ?>">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
            <div class="d-flex align-items-center gap-3">
                <img src="<?= h(equipmentPhotoUrl($tool['photo'] ?: null, true)) ?>" alt="Foto <?= h($tool['name']) ?>" class="rounded object-fit-cover border" width="56" height="48">
                <div>
                    <h2 class="h6 fw-bold mb-0"><?= h($tool['name']) ?> — Tabel Unit Berbeda</h2>
                    <div class="small text-muted">
                        Kode Induk: <code><?= h($tool['code']) ?></code> · Barcode Alat: <code><?= h($tool['tool_barcode']) ?></code> · Kategori: <?= h($tool['category']) ?> · <strong><?= count($toolUnits) ?></strong> unit berbeda
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge text-bg-primary fs-6"><?= count($toolUnits) ?> unit</span>
                <a href="label_alat.php?mode=unit&ids[]=<?= (int)$tool['id'] ?>" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-printer me-1"></i>Cetak <?= count($toolUnits) ?: (int)$tool['capacity'] ?> Barcode Unit
                </a>
                <a href="label_alat.php?mode=both&ids[]=<?= (int)$tool['id'] ?>" class="btn btn-sm btn-primary">
                    <i class="bi bi-upc-scan me-1"></i>Cetak 2 Barcode (Alat + Unit)
                </a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:95px">No. Unit</th>
                        <th>Nama Unit Barang</th>
                        <th>ID Unik</th>
                        <th style="width:210px">Visual Barcode Unit</th>
                        <?php if ($canManage): ?><th style="width:250px">Ubah Kode Barcode Unit</th><?php endif; ?>
                        <th>Kondisi</th>
                        <th>Status</th>
                        <?php if ($canManage): ?><th class="text-end">Aksi</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($toolUnits as $unit): ?>
                        <?php $unitPad = str_pad((string)(int)$unit['number'], 2, '0', STR_PAD_LEFT); ?>
                        <?php $barcodeSvg = code128Svg((string)$unit['barcode']); ?>
                        <?php $isBorrowed = ($unit['status'] ?? 'tersedia') === 'dipinjam'; ?>
                        <tr>
                            <td><span class="badge text-bg-light border fw-semibold">Unit #<?= h($unitPad) ?></span></td>
                            <td class="fw-semibold"><?= h($tool['name']) ?> #<?= h($unitPad) ?></td>
                            <td><code class="text-primary fw-semibold"><?= h($unit['id']) ?></code></td>
                            <td>
                                <?php if ($barcodeSvg): ?>
                                    <div class="border rounded bg-white p-1" style="width:175px;height:36px"><?= $barcodeSvg ?></div>
                                <?php endif; ?>
                                <div class="small fw-semibold font-monospace mt-1 text-dark" style="font-size:.76rem"><?= h($unit['barcode']) ?></div>
                            </td>
                            <?php if ($canManage): ?>
                            <td>
                                <form method="post" class="input-group input-group-sm" style="min-width:195px">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="update_barcode">
                                    <input type="hidden" name="alat_id" value="<?= (int)$selectedToolId ?>">
                                    <input type="hidden" name="id_unit" value="<?= (int)$unit['id_unit'] ?>">
                                    <input class="form-control font-monospace" name="barcode_value" maxlength="160" value="<?= h($unit['barcode']) ?>" aria-label="Barcode <?= h($tool['name']) ?> Unit <?= h($unitPad) ?>" required>
                                    <button class="btn btn-outline-primary" type="submit" title="Simpan barcode unit ini">Simpan</button>
                                </form>
                            </td>
                            <?php endif; ?>
                            <td>
                                <?php if ($canManage): ?>
                                    <form method="post" class="d-flex gap-1 align-items-center">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="update_condition">
                                        <input type="hidden" name="alat_id" value="<?= (int)$selectedToolId ?>">
                                        <input type="hidden" name="id_unit" value="<?= (int)$unit['id_unit'] ?>">
                                        <select class="form-select form-select-sm" name="kondisi" aria-label="Kondisi <?= h($tool['name']) ?> Unit <?= h($unitPad) ?>">
                                            <?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $conditionOption): ?>
                                                <option value="<?= h($conditionOption) ?>" <?= $unit['condition'] === $conditionOption ? 'selected' : '' ?>><?= h(ucfirst($conditionOption)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="btn btn-sm btn-outline-primary" type="submit">Simpan</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge <?= $unit['condition'] === 'baik' ? 'text-bg-success' : ($unit['condition'] === 'rusak ringan' ? 'text-bg-warning' : 'text-bg-danger') ?>"><?= h(ucfirst($unit['condition'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= $isBorrowed ? 'text-bg-warning' : 'text-bg-success' ?>"><?= h(ucfirst($unit['status'] ?? 'tersedia')) ?></span></td>
                            <?php if ($canManage): ?>
                            <td class="text-end text-nowrap">
                                <?php if ($isBorrowed): ?>
                                    <button class="btn btn-sm btn-outline-secondary" type="button" disabled title="Unit masih dipinjam dan tidak dapat dihapus"><i class="bi bi-lock me-1"></i>Dipinjam</button>
                                <?php else: ?>
                                    <button
                                        class="btn btn-sm btn-outline-danger open-delete-unit"
                                        type="button"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalHapusUnit"
                                        data-unit-id="<?= (int)$unit['id_unit'] ?>"
                                        data-unit-name="<?= h($tool['name'] . ' #' . $unitPad) ?>"
                                        data-unit-code="<?= h($unit['id']) ?>"
                                        data-unit-barcode="<?= h($unit['barcode']) ?>"
                                        title="Hapus unit">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$toolUnits): ?>
                        <tr>
                            <td colspan="<?= $canManage ? 8 : 6 ?>" class="text-center text-muted py-4">Belum ada data unit tersimpan untuk <?= h($tool['name']) ?>. Gunakan menu <a href="label_alat.php?ids[]=<?= (int)$tool['id'] ?>">Label &amp; Barcode Aset</a> untuk mencetak dan menerbitkan unitnya.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endforeach; ?>

<?php if ($canManage): ?>
<div class="modal fade" id="modalHapusUnit" tabindex="-1" aria-labelledby="modalHapusUnitTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-danger text-white">
                <h2 class="modal-title fs-6 fw-bold" id="modalHapusUnitTitle"><i class="bi bi-exclamation-triangle me-2"></i>Konfirmasi Hapus Unit Barang</h2>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="action" value="delete_unit">
                <input type="hidden" name="alat_id" value="<?= (int)$selectedToolId ?>">
                <input type="hidden" name="id_unit" id="deleteUnitId" value="">
                <p class="mb-3">Apakah Anda yakin ingin menghapus unit barang berikut?</p>
                <div class="border rounded-3 bg-light p-3 small mb-3">
                    <div><strong>Nama Unit:</strong> <span id="deleteUnitName" class="text-dark"></span></div>
                    <div><strong>ID Unik:</strong> <code id="deleteUnitCode" class="text-primary"></code></div>
                    <div><strong>Barcode Unit:</strong> <code id="deleteUnitBarcode"></code></div>
                </div>
                <div class="alert alert-warning small mb-0">
                    <i class="bi bi-info-circle me-1"></i>Unit yang masih dipinjam tidak dapat dihapus. Menghapus unit tersedia akan mengurangi stok alat sebanyak 1 unit.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1"></i>Ya, Hapus Unit</button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const unitIdInput = document.getElementById('deleteUnitId');
    const unitNameText = document.getElementById('deleteUnitName');
    const unitCodeText = document.getElementById('deleteUnitCode');
    const unitBarcodeText = document.getElementById('deleteUnitBarcode');
    document.querySelectorAll('.open-delete-unit').forEach(function (button) {
        button.addEventListener('click', function () {
            unitIdInput.value = button.dataset.unitId || '';
            unitNameText.textContent = button.dataset.unitName || '-';
            unitCodeText.textContent = button.dataset.unitCode || '-';
            unitBarcodeText.textContent = button.dataset.unitBarcode || '-';
        });
    });
});
</script>
<?php endif; ?>

<?php pageFooter(); ?>
