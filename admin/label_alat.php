<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/label_studio.php';

$labelData = loadLabelToolsData();
$labelTools = $labelData['tools'];

$rawIds = $_GET['ids'] ?? (isset($_GET['id']) ? [$_GET['id']] : []);
if (!is_array($rawIds)) {
    $rawIds = [$rawIds];
}
$requestedLabelIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn($id) => $id > 0)));
$requestedLabelQuantity = filter_var($_GET['quantity'] ?? null, FILTER_VALIDATE_INT);
$requestedLabelQuantity = $requestedLabelQuantity !== false && $requestedLabelQuantity !== null ? max(1, min(100, $requestedLabelQuantity)) : 1;
$requestedMode = trim((string)($_GET['mode'] ?? ''));
if (!in_array($requestedMode, ['both', 'tool', 'unit'], true)) {
    $requestedMode = '';
}

pageHeader('Label & Barcode Aset', 'label_alat');
showMessage();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <p class="text-muted mb-0">Menampilkan seluruh label aset siap cetak dengan desain stiker biru 3 zona dan logo web.</p>
    <div class="d-flex flex-wrap gap-2">
        <a href="unit_alat.php" class="btn btn-outline-primary"><i class="bi bi-list-ol me-1"></i>Tabel Unit per Barang</a>
        <a href="alat.php" class="btn btn-outline-primary"><i class="bi bi-grid me-1"></i>Inventaris Lab</a>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header text-white py-3" style="background:linear-gradient(120deg,#102a50,#176ee8)">
        <h2 class="fs-5 fw-bold mb-1">Cetak Label Inventaris &amp; Barcode Aset</h2>
        <p class="small mb-0 opacity-75">Desain stiker 3 zona (Panel Logo Biru | Nama Alat | ID Unik &amp; Barcode Code-128) siap cetak A4.</p>
    </div>
    <div class="card-body p-3 p-lg-4">
        <?php renderLabelStudioBody($labelTools); ?>
    </div>
</div>

<?php
renderLabelStudioStylesAndScript($labelTools, $requestedLabelIds, $requestedLabelQuantity, false, true, $requestedMode);
pageFooter();
?>
