<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

$loanId = firstColumn('peminjaman', ['id_peminjaman', 'id']);
$loanUserId = firstColumn('peminjaman', ['id_user', 'user_id', 'id_peminjam']);
$loanEquipmentId = firstColumn('peminjaman', ['id_alat', 'alat_id']);
$loanOfficerId = firstColumn('peminjaman', ['id_petugas', 'id_admin', 'officer_id']);
$loanQuantity = firstColumn('peminjaman', ['jumlah', 'quantity']);
$loanRequested = firstColumn('peminjaman', ['tgl_pengajuan', 'created_at', 'tanggal_pengajuan']);
$loanDate = firstColumn('peminjaman', ['tgl_pinjam', 'tanggal_pinjam', 'borrowed_at']);
$dueDate = firstColumn('peminjaman', ['tgl_kembali_rencana', 'tanggal_jatuh_tempo', 'tgl_jatuh_tempo', 'tanggal_kembali']);
$loanStatus = firstColumn('peminjaman', ['status', 'status_peminjaman']);
$loanNote = firstColumn('peminjaman', ['catatan', 'keterangan', 'notes']);
$equipmentId = firstColumn('alat', ['id_alat', 'id']);
$equipmentName = firstColumn('alat', ['nama_alat', 'nama', 'name']);
$equipmentStock = firstColumn('alat', ['stok', 'stock', 'jumlah']);
$equipmentCondition = firstColumn('alat', ['kondisi', 'condition']);
$equipmentPhoto = firstColumn('alat', ['foto_alat']);
$userId = firstColumn('users', ['id_user', 'id']);
$userName = firstColumn('users', ['nama_lengkap', 'nama', 'name']);
$userStatus = firstColumn('users', ['status', 'aktif']);
if (!$loanId || !$loanUserId || !$loanEquipmentId || !$loanQuantity || !$loanStatus || !$dueDate || !$equipmentId || !$equipmentStock || !$userId) {
    throw new RuntimeException('Struktur tabel belum mendukung transaksi peminjaman.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['approve', 'reject'], true)) {
    verifyCsrf();
    $id = (int)($_POST['id'] ?? 0);
    $action = (string)$_POST['action'];
    if ($id < 1) {
        redirectTo('peminjaman.php?error=' . urlencode('Pengajuan tidak valid.'));
    }
    mysqli_begin_transaction($conn);
    try {
        $loanStatement = executeStatement("SELECT * FROM peminjaman WHERE `$loanId` = ? FOR UPDATE", 'i', [$id]);
        $loan = statementRow($loanStatement);
        mysqli_stmt_close($loanStatement);
        if (!$loan) {
            throw new RuntimeException('Pengajuan tidak ditemukan.');
        }
        if (strtolower((string)$loan[$loanStatus]) !== 'menunggu') {
            throw new RuntimeException('Pengajuan sudah diproses.');
        }
        $note = trim((string)($_POST['catatan'] ?? ''));
        if ($action === 'approve') {
            $quantity = (int)$loan[$loanQuantity];
            $activeStatement = executeStatement("SELECT COALESCE(SUM(`$loanQuantity`),0) AS total FROM peminjaman WHERE `$loanUserId` = ? AND `$loanId` <> ? AND LOWER(`$loanStatus`) IN ('menunggu','disetujui','dipinjam','aktif')", 'ii', [(int)$loan[$loanUserId], (int)$loan[$loanId]]);
            $activeCount = (int)(statementRow($activeStatement)['total'] ?? 0);
            mysqli_stmt_close($activeStatement);
            if ($activeCount + $quantity > 3) {
                throw new RuntimeException('Batas peminjaman pengguna adalah 3 barang. Peminjam sudah memiliki ' . $activeCount . ' barang aktif.');
            }
            $toolStatement = executeStatement("SELECT `$equipmentStock` AS stok" . ($equipmentCondition ? ", `$equipmentCondition` AS kondisi" : '') . " FROM alat WHERE `$equipmentId` = ? FOR UPDATE", 'i', [(int)$loan[$loanEquipmentId]]);
            $tool = statementRow($toolStatement);
            mysqli_stmt_close($toolStatement);
            $quantity = (int)$loan[$loanQuantity];
            if (!$tool || (int)$tool['stok'] < $quantity) {
                throw new RuntimeException('Stok alat tidak mencukupi untuk menyetujui pengajuan.');
            }
            if (($tool['kondisi'] ?? 'baik') !== 'baik') {
                throw new RuntimeException('Alat tidak dalam kondisi baik.');
            }
            $stockUpdate = executeStatement("UPDATE alat SET `$equipmentStock` = `$equipmentStock` - ? WHERE `$equipmentId` = ? AND `$equipmentStock` >= ?", 'iii', [$quantity, (int)$loan[$loanEquipmentId], $quantity]);
            mysqli_stmt_close($stockUpdate);
        }
        $newStatus = $action === 'approve' ? 'disetujui' : 'ditolak';
        $sets = ["`$loanStatus` = ?", "`$loanOfficerId` = ?"];
        $values = [$newStatus, (int)(currentUser()['id_user'] ?? 0)];
        $types = 'si';
        if ($loanNote && $note !== '') {
            $sets[] = "`$loanNote` = ?";
            $values[] = $note;
            $types .= 's';
        }
        $values[] = $id;
        $types .= 'i';
        $statusUpdate = executeStatement('UPDATE peminjaman SET ' . implode(', ', $sets) . " WHERE `$loanId` = ?", $types, $values);
        mysqli_stmt_close($statusUpdate);
        writeActivity($action === 'approve' ? 'Menyetujui peminjaman' : 'Menolak peminjaman', formatReceiptCode($id));
        mysqli_commit($conn);
        if ($action === 'approve') {
            redirectTo('peminjaman.php?struk=' . urlencode(formatReceiptCode($id)) . '&cetak=1&pesan=' . urlencode('Pengajuan berhasil disetujui.'));
        }
        redirectTo('peminjaman.php?pesan=' . urlencode('Pengajuan berhasil ditolak.'));
    } catch (Throwable $exception) {
        mysqli_rollback($conn);
        redirectTo('peminjaman.php?error=' . urlencode($exception->getMessage()));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    verifyCsrf();
    $borrowerId = (int)($_POST['id_user'] ?? 0);
    $toolId = (int)($_POST['id_alat'] ?? 0);
    $quantity = filter_var($_POST['jumlah'] ?? null, FILTER_VALIDATE_INT);
    $borrowedDate = trim((string)($_POST['tgl_pinjam'] ?? ''));
    $returnDate = trim((string)($_POST['tgl_kembali_rencana'] ?? ''));
    $note = trim((string)($_POST['catatan'] ?? ''));
    if ($borrowerId < 1 || $toolId < 1 || $quantity === false || $quantity < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $borrowedDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnDate) || $returnDate < $borrowedDate || !fitsColumn('peminjaman', $loanNote, $note)) {
        redirectTo('peminjaman.php?error=' . urlencode('Lengkapi peminjam, alat, jumlah, dan tanggal dengan benar.'));
    }

    mysqli_begin_transaction($conn);
    try {
        $userStatement = executeStatement("SELECT `$userId` AS id_user" . ($userName ? ", `$userName` AS nama" : '') . " FROM users WHERE `$userId` = ?" . ($userStatus ? " AND (`$userStatus` = 'aktif' OR `$userStatus` = 1)" : '') . ' LIMIT 1', 'i', [$borrowerId]);
        $borrower = statementRow($userStatement);
        mysqli_stmt_close($userStatement);
        if (!$borrower) {
            throw new RuntimeException('Peminjam tidak ditemukan atau akunnya tidak aktif.');
        }
        $activeStatement = executeStatement("SELECT COALESCE(SUM(`$loanQuantity`),0) AS total FROM peminjaman WHERE `$loanUserId` = ? AND LOWER(`$loanStatus`) IN ('menunggu','disetujui','dipinjam','aktif')", 'i', [$borrowerId]);
        $activeCount = (int)(statementRow($activeStatement)['total'] ?? 0);
        mysqli_stmt_close($activeStatement);
        if ($activeCount + $quantity > 3) {
            throw new RuntimeException('Batas peminjaman pengguna adalah 3 barang. Peminjam sudah memiliki ' . $activeCount . ' barang aktif.');
        }
        $toolStatement = executeStatement("SELECT `$equipmentStock` AS stok" . ($equipmentCondition ? ", `$equipmentCondition` AS kondisi" : '') . " FROM alat WHERE `$equipmentId` = ? FOR UPDATE", 'i', [$toolId]);
        $tool = statementRow($toolStatement);
        mysqli_stmt_close($toolStatement);
        if (!$tool || (int)$tool['stok'] < $quantity) {
            throw new RuntimeException('Stok alat tidak mencukupi.');
        }
        if (($tool['kondisi'] ?? 'baik') !== 'baik') {
            throw new RuntimeException('Alat dengan kondisi tidak baik tidak dapat dipinjam.');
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
        $add($loanUserId, $borrowerId, 'i');
        $add($loanEquipmentId, $toolId, 'i');
        $add($loanOfficerId, (int)(currentUser()['id_user'] ?? 0), 'i');
        $add($loanQuantity, $quantity, 'i');
        $add($loanRequested, date('Y-m-d H:i:s'), 's');
        $add($loanDate, $borrowedDate, 's');
        $add($dueDate, $returnDate, 's');
        $add($loanStatus, 'disetujui', 's');
        $add($loanNote, $note, 's');
        $fieldSql = implode(', ', array_map(static fn($field) => "`$field`", $fields));
        $insert = executeStatement('INSERT INTO peminjaman (' . $fieldSql . ') VALUES (' . implode(', ', array_fill(0, count($fields), '?')) . ')', $types, $values);
        mysqli_stmt_close($insert);
        $newLoanId = mysqli_insert_id($conn);
        $stockUpdate = executeStatement("UPDATE alat SET `$equipmentStock` = `$equipmentStock` - ? WHERE `$equipmentId` = ? AND `$equipmentStock` >= ?", 'iii', [$quantity, $toolId, $quantity]);
        if (mysqli_stmt_affected_rows($stockUpdate) !== 1) {
            mysqli_stmt_close($stockUpdate);
            throw new RuntimeException('Stok berubah atau tidak mencukupi. Silakan coba kembali.');
        }
        mysqli_stmt_close($stockUpdate);
        writeActivity('Membuat peminjaman', formatReceiptCode($newLoanId) . ' - ' . ($borrower['nama'] ?? 'Peminjam'));
        mysqli_commit($conn);
        redirectTo('peminjaman.php?struk=' . urlencode(formatReceiptCode($newLoanId)));
    } catch (Throwable $exception) {
        mysqli_rollback($conn);
        redirectTo('peminjaman.php?error=' . urlencode($exception->getMessage()));
    }
}

$receipt = null;
$receiptCode = trim((string)($_GET['struk'] ?? ''));
if ($receiptCode !== '' && ($id = receiptId($receiptCode)) !== null) {
    $statement = executeStatement(
        "SELECT p.*, p.`$loanId` AS receipt_id, u.`" . ($userName ?? $userId) . "` AS borrower_name, a.`" . ($equipmentName ?? $equipmentId) . "` AS equipment_name, a.`" . (firstColumn('alat', ['kode_alat', 'kode', 'code']) ?? $equipmentId) . "` AS equipment_code FROM peminjaman p LEFT JOIN users u ON p.`$loanUserId` = u.`$userId` LEFT JOIN alat a ON p.`$loanEquipmentId` = a.`$equipmentId` WHERE p.`$loanId` = ? LIMIT 1",
        'i',
        [$id]
    );
    $receipt = statementRow($statement);
    mysqli_stmt_close($statement);
    if ($receipt) {
        $unitStatement = executeStatement(
            'SELECT nomor_unit, id_unik, barcode_value FROM inventaris_unit WHERE id_alat = ? ORDER BY nomor_unit LIMIT ?',
            'ii',
            [(int)$receipt[$loanEquipmentId], (int)$receipt[$loanQuantity]]
        );
        $receipt['units'] = statementRows($unitStatement);
        mysqli_stmt_close($unitStatement);
    }
}

$usersSql = "SELECT `$userId` AS id_user" . ($userName ? ", `$userName` AS nama" : '') . (firstColumn('users', ['username']) ? ", username" : '') . ' FROM users' . ($userStatus ? " WHERE `$userStatus` = 'aktif' OR `$userStatus` = 1" : '') . ' ORDER BY ' . ($userName ? "`$userName`" : "`$userId`");
$users = statementRows(executeStatement($usersSql));
$toolsSql = "SELECT `$equipmentId` AS id_alat, `$equipmentName` AS nama_alat, `$equipmentStock` AS stok" . ($equipmentCondition ? ", `$equipmentCondition` AS kondisi" : '') . ($equipmentPhoto ? ", `$equipmentPhoto` AS foto_alat" : '') . " FROM alat WHERE `$equipmentStock` > 0" . ($equipmentCondition ? " AND `$equipmentCondition` = 'baik'" : '') . " ORDER BY `$equipmentName`";
$tools = statementRows(executeStatement($toolsSql));
$list = mysqli_query($conn, "SELECT p.*, u.`" . ($userName ?? $userId) . "` AS borrower_name, a.`" . ($equipmentName ?? $equipmentId) . "` AS equipment_name" . ($equipmentPhoto ? ", a.`$equipmentPhoto` AS equipment_photo" : '') . " FROM peminjaman p LEFT JOIN users u ON p.`$loanUserId` = u.`$userId` LEFT JOIN alat a ON p.`$loanEquipmentId` = a.`$equipmentId` ORDER BY p.`$loanId` DESC LIMIT 50");

$unitSearch = trim((string)($_GET['cari_unit'] ?? ''));
$unitMatches = [];
if ($unitSearch !== '') {
    $unitStatement = executeStatement(
        'SELECT id_unit, id_alat, nomor_unit, id_unik, barcode_value FROM inventaris_unit WHERE barcode_value = ? OR id_unik = ? OR barcode_value LIKE ? OR id_unik LIKE ? ORDER BY id_alat, nomor_unit',
        'ssss',
        [$unitSearch, $unitSearch, '%' . $unitSearch . '%', '%' . $unitSearch . '%']
    );
    $matchedUnits = statementRows($unitStatement);
    mysqli_stmt_close($unitStatement);
    foreach ($matchedUnits as $matchedUnit) {
        $loanStatement = executeStatement(
            "SELECT p.*, u.`" . ($userName ?? $userId) . "` AS borrower_name, a.`" . ($equipmentName ?? $equipmentId) . "` AS equipment_name FROM peminjaman p LEFT JOIN users u ON p.`$loanUserId` = u.`$userId` LEFT JOIN alat a ON p.`$loanEquipmentId` = a.`$equipmentId` WHERE p.`$loanEquipmentId` = ? AND LOWER(p.`$loanStatus`) IN ('menunggu','disetujui','dipinjam','aktif') ORDER BY p.`$loanId` DESC",
            'i',
            [(int)$matchedUnit['id_alat']]
        );
        $matchedLoans = statementRows($loanStatement);
        mysqli_stmt_close($loanStatement);
        if ($matchedLoans) {
            $unitMatches[] = [
                'unit' => $matchedUnit,
                'loans' => $matchedLoans,
            ];
        }
    }
}

pageHeader('Transaksi Peminjaman', 'peminjaman');
showMessage();
?>
<?php if ($receipt): ?>
    <style>
        .receipt-screen { box-sizing: border-box; width: 100%; max-width: 520px; margin: 0 auto 1.5rem; background: #fff; border: 1px solid #e4e7ec; border-radius: 10px; padding: 16px 18px; }
        .loan-receipt { font-family: Arial, sans-serif; color: #111; }
        .loan-receipt .receipt-head { display: flex; align-items: center; gap: 12px; border-bottom: 1px dashed #333; padding-bottom: 12px; }
        .loan-receipt .receipt-logo { width: 58px; height: 58px; object-fit: contain; }
        .loan-receipt .receipt-title { flex: 1; text-align: center; }
        .loan-receipt .receipt-title small { display: block; font-size: 12px; letter-spacing: 1px; }
        .loan-receipt .receipt-title strong { display: block; font-size: 20px; margin-top: 3px; }
        .loan-receipt .receipt-row { display: flex; justify-content: space-between; gap: 12px; border-bottom: 1px dotted #bbb; padding: 7px 0; font-size: 13px; }
        .loan-receipt .receipt-row span:first-child { color: #555; }
        .loan-receipt .receipt-row strong { text-align: right; }
        .transaction-label { border-top: 1px dashed #333; margin-top: 14px; padding-top: 10px; text-align: center; page-break-inside: avoid; }
        .transaction-label svg { width: 100%; max-width: 260px; height: 54px; }
        .transaction-label .transaction-code { font-family: monospace; font-size: 13px; font-weight: 700; margin-top: 4px; }
        .receipt-footer { text-align: center; border-top: 1px dashed #333; margin-top: 12px; padding-top: 8px; font-size: 11px; }
        @media print {
            @page { size: 80mm auto; margin: 4mm; }
            body * { visibility: hidden !important; }
            .receipt-screen, .receipt-screen * { visibility: visible !important; }
            .receipt-screen { position: absolute; left: 0; top: 0; width: 72mm; max-width: none; margin: 0; border: 0; border-radius: 0; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
    <div class="receipt-screen loan-receipt" id="receipt">
        <div class="receipt-head">
            <img class="receipt-logo" src="../assets/images/logo.png" alt="Logo">
            <div class="receipt-title">
                <small>STRUK PEMINJAMAN</small>
                <strong><?= h(formatReceiptCode((int)$receipt['receipt_id'])) ?></strong>
            </div>
        </div>
        <div class="receipt-row"><span>Peminjam</span><strong><?= h($receipt['borrower_name'] ?? '—') ?></strong></div>
        <div class="receipt-row"><span>Nama alat</span><strong><?= h($receipt['equipment_name'] ?? '—') ?></strong></div>
        <div class="receipt-row"><span>Jumlah barang</span><strong><?= (int)($receipt[$loanQuantity] ?? 0) ?> unit</strong></div>
        <div class="receipt-row"><span>Tanggal pinjam</span><strong><?= h($receipt[$loanDate] ?? '—') ?></strong></div>
        <div class="receipt-row"><span>Jatuh tempo</span><strong><?= h($receipt[$dueDate] ?? '—') ?></strong></div>
        <div class="receipt-row"><span>Status</span><strong><?= h(ucfirst($receipt[$loanStatus] ?? '—')) ?></strong></div>

        <?php $transactionSvg = code128Svg(formatReceiptCode((int)$receipt['receipt_id'])); ?>
        <div class="transaction-label">
            <?php if ($transactionSvg): ?><div><?= $transactionSvg ?></div><?php endif; ?>
            <div class="transaction-code"><?= h(formatReceiptCode((int)$receipt['receipt_id'])) ?></div>
            <small>Scan kode ini untuk pengembalian</small>
        </div>
        <div class="receipt-footer">
            Simpan struk ini sebagai bukti peminjaman<br>
            Maksimal peminjaman: 3 barang
        </div>
    </div>
    <div class="text-center no-print mb-4">
        <button class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak struk beserta label unit</button>
    </div>
<?php elseif ($receiptCode !== ''): ?><div class="alert alert-warning">Struk <?= h($receiptCode) ?> tidak ditemukan.</div><?php endif; ?>
<?php if ($receipt && isset($_GET['cetak']) && $_GET['cetak'] === '1'): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    window.setTimeout(function () {
        window.print();
    }, 300);
});
</script>
<?php endif; ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-upc-scan me-2"></i>Cari peminjaman dari label/struk unit</div>
    <div class="card-body">
        <form method="get" class="input-group">
            <input class="form-control" name="cari_unit" value="<?= h($unitSearch) ?>" placeholder="Pindai barcode unit atau masukkan ID unik" autofocus>
            <button class="btn btn-primary"><i class="bi bi-search me-1"></i>Cari</button>
        </form>
        <?php if ($unitSearch !== ''): ?>
            <?php if ($unitMatches): ?>
                <div class="table-responsive mt-3">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Unit ditemukan</th><th>Barcode / ID Unik</th><th>Peminjam</th><th>Kode struk</th><th>Alat</th><th>Status</th><th>Aksi</th></tr></thead>
                        <tbody>
                            <?php foreach ($unitMatches as $match): ?>
                                <?php foreach ($match['loans'] as $loan): ?>
                                    <tr>
                                        <td>Unit <?= str_pad((string)(int)$match['unit']['nomor_unit'], 2, '0', STR_PAD_LEFT) ?></td>
                                        <td><code><?= h($match['unit']['barcode_value']) ?></code><br><small class="text-muted"><?= h($match['unit']['id_unik']) ?></small></td>
                                        <td><?= h($loan['borrower_name'] ?? '—') ?></td>
                                        <td><?= h(formatReceiptCode((int)$loan[$loanId])) ?></td>
                                        <td><?= h($loan['equipment_name'] ?? '—') ?></td>
                                        <td><span class="badge text-bg-primary"><?= h($loan[$loanStatus] ?? '—') ?></span></td>
                                        <td><a class="btn btn-sm btn-outline-primary" href="peminjaman.php?struk=<?= h(formatReceiptCode((int)$loan[$loanId])) ?>">Buka struk</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-warning mt-3 mb-0">Label unit tidak ditemukan atau tidak memiliki peminjaman aktif.</div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-semibold">Buat peminjaman baru</div><div class="card-body">
    <form method="post" class="row g-3">
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="create">
        <div class="col-md-6"><label class="form-label">Peminjam</label><select class="form-select" name="id_user" required><option value="">Pilih peminjam</option><?php foreach ($users as $borrower): ?><option value="<?= (int)$borrower['id_user'] ?>" <?= (int)($_GET['user_id'] ?? 0) === (int)$borrower['id_user'] ? 'selected' : '' ?>><?= h($borrower['nama'] ?? $borrower['username'] ?? 'Pengguna #' . $borrower['id_user']) ?><?= isset($borrower['username']) ? ' (' . h($borrower['username']) . ')' : '' ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label">Alat tersedia</label><select id="toolSelector" class="form-select" name="id_alat" required><option value="">Pilih alat</option><?php foreach ($tools as $tool): ?><option value="<?= (int)$tool['id_alat'] ?>" data-photo="<?= h(equipmentPhotoUrl($tool['foto_alat'] ?? null, true)) ?>"><?= h($tool['nama_alat']) ?> — <?= (int)$tool['stok'] ?> tersedia</option><?php endforeach; ?></select><div id="toolPhotoPreview" class="d-none align-items-center gap-2 mt-2"><img id="toolPhotoImage" src="../uploads/alat/placeholder.svg" class="rounded object-fit-cover border" width="56" height="48" alt=""><span class="small text-muted">Foto alat yang dipilih</span></div></div>
        <div class="col-sm-4"><label class="form-label">Jumlah</label><input class="form-control" type="number" name="jumlah" min="1" value="1" required></div>
        <div class="col-sm-4"><label class="form-label">Tanggal pinjam</label><input class="form-control" type="date" name="tgl_pinjam" value="<?= h(date('Y-m-d')) ?>" required></div>
        <div class="col-sm-4"><label class="form-label">Jatuh tempo</label><input class="form-control" type="date" name="tgl_kembali_rencana" value="<?= h(date('Y-m-d', strtotime('+7 days'))) ?>" required></div>
        <div class="col-12"><label class="form-label">Catatan (opsional)</label><input class="form-control" name="catatan" maxlength="255"></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>Simpan & buat struk</button></div>
    </form>
</div></div>
<div class="card border-0 shadow-sm"><div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2"><span class="fw-semibold">Transaksi terbaru</span><a href="laporan_peminjaman.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-file-earmark-arrow-down me-1"></i>Laporan PDF / Excel</a></div><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>Nomor struk</th><th>Peminjam</th><th>Alat</th><th>Jumlah</th><th>Jatuh tempo</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
    <tbody><?php while ($row = mysqli_fetch_assoc($list)): ?>
        <tr>
            <td><a href="peminjaman.php?struk=<?= h(formatReceiptCode((int)$row[$loanId])) ?>"><?= h(formatReceiptCode((int)$row[$loanId])) ?></a></td>
            <td><?= h($row['borrower_name'] ?? '—') ?></td>
            <td><div class="d-flex align-items-center gap-2"><?php if ($equipmentPhoto): ?><img src="<?= h(equipmentPhotoUrl($row['equipment_photo'] ?? null, true)) ?>" alt="" width="42" height="36" class="rounded object-fit-cover border"><?php endif; ?><span><?= h($row['equipment_name'] ?? '—') ?></span></div></td>
            <td><?= (int)$row[$loanQuantity] ?></td>
            <td><?= h($row[$dueDate] ?? '—') ?></td>
            <td><span class="badge text-bg-<?= ($row[$loanStatus] ?? '') === 'dikembalikan' ? 'success' : (($row[$loanStatus] ?? '') === 'ditolak' ? 'danger' : (($row[$loanStatus] ?? '') === 'menunggu' ? 'warning' : 'primary')) ?>"><?= h($row[$loanStatus] ?? '—') ?></span></td>
            <td class="text-end text-nowrap">
                <?php if (strtolower((string)$row[$loanStatus]) === 'menunggu'): ?>
                    <form method="post" class="d-inline">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="approve">
                        <input type="hidden" name="id" value="<?= (int)$row[$loanId] ?>">
                        <button class="btn btn-sm btn-success" title="Setujui"><i class="bi bi-check-lg"></i></button>
                    </form>
                    <form method="post" class="d-inline" onsubmit="return confirm('Tolak pengajuan ini?')">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="reject">
                        <input type="hidden" name="id" value="<?= (int)$row[$loanId] ?>">
                        <button class="btn btn-sm btn-danger" title="Tolak"><i class="bi bi-x-lg"></i></button>
                    </form>
                <?php elseif (strtolower((string)$row[$loanStatus]) === 'disetujui'): ?>
                    <a class="btn btn-sm btn-outline-primary" href="peminjaman.php?struk=<?= h(formatReceiptCode((int)$row[$loanId])) ?>&amp;cetak=1" title="Cetak struk">
                        <i class="bi bi-printer"></i>
                    </a>
                <?php else: ?>—<?php endif; ?>
            </td>
        </tr>
    <?php endwhile; ?></tbody>
</table></div></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selector = document.getElementById('toolSelector');
    const preview = document.getElementById('toolPhotoPreview');
    const image = document.getElementById('toolPhotoImage');
    selector.addEventListener('change', function () {
        const option = selector.options[selector.selectedIndex];
        if (!option.value) {
            preview.classList.add('d-none');
            preview.classList.remove('d-flex');
            return;
        }
        image.src = option.dataset.photo || '../uploads/alat/placeholder.svg';
        preview.classList.remove('d-none');
        preview.classList.add('d-flex');
    });
});
</script>
<?php pageFooter(); ?>
