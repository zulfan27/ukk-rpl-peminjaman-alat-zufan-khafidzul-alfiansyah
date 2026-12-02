<?php
require_once __DIR__ . '/admin/app.php';

$user = refreshSessionUser();
$isStaff = $user && in_array($user['role'] ?? '', ['admin', 'petugas'], true);
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$id = $id === false || $id < 1 ? 0 : $id;
$idColumn = firstColumn('alat', ['id_alat', 'id']);
$categoryColumn = firstColumn('alat', ['id_kategori', 'kategori_id']);
$photoColumn = firstColumn('alat', ['foto_alat']);
$codeColumn = firstColumn('alat', ['kode_alat', 'kode', 'code']);
$nameColumn = firstColumn('alat', ['nama_alat', 'nama', 'name']);
$conditionColumn = firstColumn('alat', ['kondisi', 'condition']);
$stockColumn = firstColumn('alat', ['stok', 'stock', 'jumlah']);
$descriptionColumn = firstColumn('alat', ['keterangan', 'deskripsi']);
$filters = ["a.`$idColumn` = ?"];
$values = [$id];
$types = 'i';
if (!$isStaff) {
    $filters[] = "a.`$stockColumn` > 0";
    if ($conditionColumn) {
        $filters[] = "a.`$conditionColumn` = 'baik'";
    }
}
$statement = executeStatement(
    'SELECT a.*, k.nama_kategori FROM alat a INNER JOIN kategori k ON a.`' . $categoryColumn . '` = k.id_kategori WHERE ' . implode(' AND ', $filters) . ' LIMIT 1',
    $types,
    $values
);
$equipment = statementRow($statement);
mysqli_stmt_close($statement);
if (!$equipment) {
    http_response_code(404);
}
$loanId = firstColumn('peminjaman', ['id_peminjaman', 'id']);
$loanEquipmentId = firstColumn('peminjaman', ['id_alat', 'alat_id']);
$loanUserId = firstColumn('peminjaman', ['id_user', 'user_id', 'id_peminjam']);
$loanDate = firstColumn('peminjaman', ['tgl_pinjam', 'tanggal_pinjam', 'borrowed_at']);
$loanDue = firstColumn('peminjaman', ['tgl_kembali_rencana', 'tanggal_jatuh_tempo', 'tgl_jatuh_tempo', 'tanggal_kembali']);
$loanStatus = firstColumn('peminjaman', ['status', 'status_peminjaman']);
$userId = firstColumn('users', ['id_user', 'id']);
$userName = firstColumn('users', ['nama_lengkap', 'nama', 'name']);
$history = [];
if ($equipment && $loanId && $loanEquipmentId && $loanUserId && $userId) {
    $select = ["p.`$loanId` AS loan_id"];
    if ($isStaff) {
        $select[] = $userName ? "u.`$userName` AS borrower_name" : "u.`$userId` AS borrower_name";
    }
    if ($loanDate) {
        $select[] = "p.`$loanDate` AS borrowed_on";
    }
    if ($loanDue) {
        $select[] = "p.`$loanDue` AS due_on";
    }
    if ($loanStatus) {
        $select[] = "p.`$loanStatus` AS loan_status";
    }
    $historyStatement = executeStatement(
        'SELECT ' . implode(', ', $select) . " FROM peminjaman p LEFT JOIN users u ON p.`$loanUserId` = u.`$userId` WHERE p.`$loanEquipmentId` = ? ORDER BY p.`$loanId` DESC LIMIT 20",
        'i',
        [(int)$equipment[$idColumn]]
    );
    $history = statementRows($historyStatement);
    mysqli_stmt_close($historyStatement);
}
$barcodeSvg = $equipment ? code39Svg((string)$equipment[$codeColumn]) : null;
$barcodeHtml = $barcodeSvg ? $barcodeSvg : '';
$equipmentUnits = [];
if ($equipment) {
    $unitStatement = executeStatement(
        'SELECT nomor_unit, id_unik, barcode_value FROM inventaris_unit WHERE id_alat = ? ORDER BY nomor_unit',
        'i',
        [(int)$equipment[$idColumn]]
    );
    $equipmentUnits = statementRows($unitStatement);
    mysqli_stmt_close($unitStatement);
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#176ee8">
    <meta name="mobile-web-app-capable" content="yes">
    <title><?= $equipment ? h($equipment[$nameColumn]) : 'Alat tidak ditemukan' ?> - Inventaris Lab</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="apple-touch-icon" href="assets/images/logo.png">
    <link rel="manifest" href="manifest.json">
    <link rel="stylesheet" href="assets/css/branding.css">
    <style>body{background:#f4f6f9}.detail-photo{width:100%;height:min(68vw,440px);object-fit:cover}</style>
</head>
<body>
<nav class="navbar bg-white border-bottom"><div class="container"><a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="inventaris.php"><img class="brand-logo brand-logo-nav" src="assets/images/logo.png" alt="Logo Peminjaman Alat Lab Komputer"><span>Inventaris Lab</span></a><a href="inventaris.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Kembali ke inventaris</a></div></nav>
<main class="container py-4 py-lg-5">
<?php if (!$equipment): ?>
    <div class="alert alert-warning">Alat tidak ditemukan, atau stok alat ini sedang tidak tersedia.</div>
<?php else: ?>
    <div class="row g-4">
        <div class="col-lg-6"><div class="card border-0 shadow-sm overflow-hidden"><img class="detail-photo" src="<?= h(equipmentPhotoUrl($equipment[$photoColumn] ?? null)) ?>" alt="Foto <?= h($equipment[$nameColumn]) ?>"></div></div>
        <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body p-4 p-lg-5">
            <div class="text-uppercase small text-muted mb-2"><?= h($equipment['nama_kategori']) ?></div><h1 class="h2 fw-bold"><?= h($equipment[$nameColumn]) ?></h1><p class="text-muted">Kode alat <code class="fs-6"><?= h($equipment[$codeColumn]) ?></code></p>
            <div class="d-flex gap-2 flex-wrap mb-4"><span class="badge fs-6 <?= (int)$equipment[$stockColumn] > 0 ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= (int)$equipment[$stockColumn] ?> unit tersedia</span><span class="badge fs-6 <?= ($equipment[$conditionColumn] ?? '') === 'baik' ? 'text-bg-success' : 'text-bg-warning' ?>"><?= h(ucfirst($equipment[$conditionColumn] ?? '—')) ?></span></div>
            <h2 class="h6 fw-semibold">Keterangan</h2><p><?= nl2br(h($equipment[$descriptionColumn] ?? 'Belum ada keterangan.')) ?></p>
            <h2 class="h6 fw-semibold mt-4">Barcode Alat (Jenis Alat)</h2><div class="border rounded bg-white p-3 text-center" style="max-width:380px"><?php if ($barcodeHtml): ?><?= $barcodeHtml ?><code class="d-block mt-1"><?= h($equipment[$codeColumn]) ?></code><?php else: ?><div class="alert alert-warning mb-0">Kode alat ini tidak mendukung karakter barcode Code 39.</div><?php endif; ?><div class="small text-muted mt-2">Barcode induk jenis alat: <?= h($equipment[$codeColumn]) ?></div></div>
            <?php if (($user['role'] ?? '') === 'peminjam'): ?><a class="btn btn-primary mt-4" href="peminjaman_saya.php"><i class="bi bi-send me-1"></i>Ajukan peminjaman alat ini</a>
            <?php elseif (!$user): ?><a class="btn btn-primary mt-4" href="login.php"><i class="bi bi-box-arrow-in-right me-1"></i>Masuk untuk meminjam</a><?php endif; ?>
            <?php if ($isStaff): ?><a class="btn btn-primary mt-4" href="admin/label_alat.php?mode=both&ids[]=<?= (int)$equipment[$idColumn] ?>"><i class="bi bi-upc me-1"></i>Preview &amp; cetak 2 barcode (Alat + Unit)</a><?php endif; ?>
        </div></div></div>
    </div>
    <?php if ($equipmentUnits): ?>
    <section class="card border-0 shadow-sm mt-4">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-semibold"><i class="bi bi-upc-scan me-2"></i>Barcode Unit Alat (<?= count($equipmentUnits) ?> unit berbeda)</span>
            <?php if ($isStaff): ?>
                <div class="d-flex gap-2">
                    <a class="btn btn-sm btn-outline-secondary" href="admin/unit_alat.php?alat_id=<?= (int)$equipment[$idColumn] ?>">Tabel unit admin</a>
                    <a class="btn btn-sm btn-outline-primary" href="admin/label_alat.php?ids[]=<?= (int)$equipment[$idColumn] ?>">Cetak semua label</a>
                </div>
            <?php endif; ?>
        </div>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>No. Unit</th><th>Nama Unit</th><th>ID Unik Unit</th><th>Barcode Code-128</th></tr></thead><tbody>
            <?php foreach ($equipmentUnits as $unit): ?>
                <?php $unitPad = str_pad((string)(int)$unit['nomor_unit'], 2, '0', STR_PAD_LEFT); ?>
                <?php $unitBarcode = code128Svg((string)$unit['barcode_value']); ?>
                <tr>
                    <td><span class="badge text-bg-light border">#<?= h($unitPad) ?></span></td>
                    <td class="fw-semibold"><?= h($equipment[$nameColumn]) ?> — Unit <?= h($unitPad) ?></td>
                    <td><code class="text-primary fw-semibold"><?= h($unit['id_unik']) ?></code></td>
                    <td><?php if ($unitBarcode): ?><div class="border rounded bg-white p-1" style="width:165px;height:36px"><?= $unitBarcode ?></div><?php endif; ?><div class="small text-muted font-monospace mt-1" style="font-size:.72rem"><?= h($unit['barcode_value']) ?></div></td>
                </tr>
            <?php endforeach; ?>
        </tbody></table></div>
    </section>
    <?php endif; ?>
    <section class="card border-0 shadow-sm mt-4"><div class="card-header bg-white fw-semibold"><i class="bi bi-clock-history me-2"></i>Riwayat peminjaman alat</div><div class="table-responsive"><table class="table table-hover mb-0"><thead class="table-light"><tr><th>No. transaksi</th><?php if ($isStaff): ?><th>Peminjam</th><?php endif; ?><th>Tanggal pinjam</th><th>Jatuh tempo</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($history as $loan): ?><tr><td><?= h(formatReceiptCode((int)$loan['loan_id'])) ?></td><?php if ($isStaff): ?><td><?= h($loan['borrower_name'] ?? '—') ?></td><?php endif; ?><td><?= h($loan['borrowed_on'] ?? '—') ?></td><td><?= h($loan['due_on'] ?? '—') ?></td><td><?= h($loan['loan_status'] ?? '—') ?></td></tr><?php endforeach; ?>
        <?php if (!$history): ?><tr><td colspan="<?= $isStaff ? 5 : 4 ?>" class="text-center text-muted py-4">Belum ada riwayat peminjaman.</td></tr><?php endif; ?>
    </tbody></table></div></section>
<?php endif; ?>
</main>
</body>
</html>
