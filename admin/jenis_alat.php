<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/label_studio.php';

$idColumn = firstColumn('alat', ['id_alat', 'id']);
$nameColumn = firstColumn('alat', ['nama_alat', 'nama', 'name']);
$codeColumn = firstColumn('alat', ['kode_alat', 'kode', 'code']);
$barcodeColumn = firstColumn('alat', ['barcode']);
$stockColumn = firstColumn('alat', ['stok', 'stock', 'jumlah']);
$conditionColumn = firstColumn('alat', ['kondisi', 'condition']);
$categoryIdColumn = firstColumn('alat', ['id_kategori', 'kategori_id']);

if (!$idColumn || !$nameColumn || !$codeColumn || !$stockColumn || !$categoryIdColumn) {
    throw new RuntimeException('Struktur tabel alat belum mendukung daftar jenis alat.');
}

$search = trim((string)($_GET['q'] ?? ''));
$categoryFilter = filter_var($_GET['kategori'] ?? 0, FILTER_VALIDATE_INT);
$categoryFilter = $categoryFilter === false || $categoryFilter < 0 ? 0 : $categoryFilter;

$categories = statementRows(executeStatement('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori'));
$items = equipmentCatalog($search, $categoryFilter);
$labelData = loadLabelToolsData();
$allTools = $labelData['tools'];
$allUnits = $labelData['units'];

$totalStockSum = 0;
foreach ($items as $item) {
    $totalStockSum += (int)$item[$stockColumn];
}

pageHeader('Daftar Jenis Alat', 'jenis_alat');
showMessage();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <ul class="nav nav-pills gap-2">
        <li class="nav-item">
            <a class="nav-link bg-white border text-dark" href="alat.php">
                <i class="bi bi-grid me-1 text-primary"></i>Inventaris Lab (<?= count($allTools) ?>)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link bg-white border text-dark" href="unit_alat.php">
                <i class="bi bi-list-ol me-1 text-primary"></i>Tabel 1 Barang Beda Unit (<?= count($allUnits) ?>)
            </a>
        </li>
    </ul>
    <a href="label_alat.php?mode=tool" class="btn btn-primary">
        <i class="bi bi-printer me-1"></i>Cetak Semua Barcode Alat
    </a>
</div>

<form class="card card-body border-0 shadow-sm mb-3" method="get">
    <div class="row g-2">
        <div class="col-md-6">
            <input class="form-control" name="q" value="<?= h($search) ?>" placeholder="Cari nama jenis alat atau kode (misal: Mouse USB, ALT-002)">
        </div>
        <div class="col-md-4">
            <select class="form-select" name="kategori">
                <option value="0">Semua kategori</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int)$category['id_kategori'] ?>" <?= $categoryFilter === (int)$category['id_kategori'] ? 'selected' : '' ?>>
                        <?= h($category['nama_kategori']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button class="btn btn-primary flex-grow-1"><i class="bi bi-search me-1"></i>Filter</button>
            <?php if ($search !== '' || $categoryFilter > 0): ?>
                <a href="jenis_alat.php" class="btn btn-outline-secondary" title="Reset filter"><i class="bi bi-x-lg"></i></a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <span class="fw-semibold"><i class="bi bi-table me-2 text-primary"></i>Tabel Khusus Jenis Alat &amp; Barcode Alat</span>
            <div class="small text-muted">Setiap jenis alat memiliki 1 <strong>Barcode Alat</strong> induk (berbeda dari <strong>Barcode Unit Alat</strong> di menu Unit per Barang).</div>
        </div>
        <span class="badge text-bg-primary"><?= count($items) ?> jenis alat</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:65px">No</th>
                    <th style="width:120px">Kode Alat</th>
                    <th>Nama Jenis Alat</th>
                    <th>Kategori</th>
                    <th style="width:210px">Barcode Alat (Induk)</th>
                    <th style="width:120px">Jumlah Stok</th>
                    <th style="width:130px">Kondisi</th>
                    <th class="text-end" style="width:150px">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $index => $item): ?>
                    <?php
                    $stock = (int)$item[$stockColumn];
                    $condition = (string)($item[$conditionColumn] ?? 'baik');
                    $toolBarcodeValue = (string)(($barcodeColumn && !empty($item[$barcodeColumn])) ? $item[$barcodeColumn] : $item[$codeColumn]);
                    $toolBarcodeSvg = code128Svg($toolBarcodeValue);
                    ?>
                    <tr>
                        <td><?= $index + 1 ?></td>
                        <td><code><?= h($item[$codeColumn]) ?></code></td>
                        <td class="fw-semibold"><?= h($item[$nameColumn]) ?></td>
                        <td><span class="badge text-bg-light border"><?= h($item['nama_kategori'] ?? '—') ?></span></td>
                        <td>
                            <?php if ($toolBarcodeSvg): ?>
                                <div class="border rounded bg-white p-1" style="width:165px;height:36px"><?= $toolBarcodeSvg ?></div>
                            <?php endif; ?>
                            <div class="small text-muted font-monospace mt-1" style="font-size:.74rem"><?= h($toolBarcodeValue) ?></div>
                        </td>
                        <td><strong><?= $stock ?></strong> unit</td>
                        <td>
                            <span class="badge <?= $condition === 'baik' ? 'text-bg-success' : ($condition === 'rusak ringan' ? 'text-bg-warning' : 'text-bg-danger') ?>">
                                <?= h(ucfirst($condition)) ?>
                            </span>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="label_alat.php?mode=tool&ids[]=<?= (int)$item[$idColumn] ?>" class="btn btn-sm btn-outline-primary" title="Cetak Barcode Alat">
                                <i class="bi bi-upc me-1"></i>Cetak
                            </a>
                            <a href="unit_alat.php?alat_id=<?= (int)$item[$idColumn] ?>" class="btn btn-sm btn-outline-secondary" title="Lihat Barcode Unit">
                                <i class="bi bi-list-ol"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Tidak ada jenis alat yang cocok dengan filter.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
            <?php if ($items): ?>
                <tfoot class="table-light">
                    <tr>
                        <th colspan="5" class="text-end">Total</th>
                        <th><?= $totalStockSum ?> unit</th>
                        <th colspan="2" class="text-muted fw-normal small"><?= count($items) ?> jenis alat</th>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php pageFooter(); ?>
