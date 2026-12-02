<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

$loanId = firstColumn('peminjaman', ['id_peminjaman', 'id']);
$loanUserId = firstColumn('peminjaman', ['id_user', 'user_id', 'id_peminjam']);
$loanEquipmentId = firstColumn('peminjaman', ['id_alat', 'alat_id']);
$loanQuantity = firstColumn('peminjaman', ['jumlah', 'quantity']);
$loanStatus = firstColumn('peminjaman', ['status', 'status_peminjaman']);
$loanDue = firstColumn('peminjaman', ['tgl_kembali_rencana', 'tanggal_jatuh_tempo', 'tgl_jatuh_tempo', 'tanggal_kembali']);
$equipmentId = firstColumn('alat', ['id_alat', 'id']);
$equipmentName = firstColumn('alat', ['nama_alat', 'nama', 'name']);
$stockColumn = firstColumn('alat', ['stok', 'stock', 'jumlah']);
$equipmentConditionColumn = firstColumn('alat', ['kondisi', 'condition']);
$returnLoanId = firstColumn('pengembalian', ['id_peminjaman', 'peminjaman_id', 'loan_id']);
$returnOfficer = firstColumn('pengembalian', ['id_petugas', 'id_admin', 'officer_id']);
$returnDate = firstColumn('pengembalian', ['tgl_kembali', 'tanggal_kembali', 'returned_at']);
$returnCondition = firstColumn('pengembalian', ['kondisi_kembali', 'kondisi', 'condition']);
$lateColumn = firstColumn('pengembalian', ['hari_terlambat', 'hari_telat', 'late_days']);
$fineColumn = firstColumn('pengembalian', ['denda', 'fine']);
$returnNote = firstColumn('pengembalian', ['catatan', 'keterangan', 'notes']);
$userId = firstColumn('users', ['id_user', 'id']);
$userName = firstColumn('users', ['nama_lengkap', 'nama', 'name']);
if (!$loanId || !$loanUserId || !$loanEquipmentId || !$loanQuantity || !$loanStatus || !$loanDue || !$equipmentId || !$stockColumn || !$returnLoanId || !$returnCondition || !$userId) {
    throw new RuntimeException('Struktur tabel belum mendukung proses pengembalian.');
}

$lookupCode = trim((string)($_POST['lookup_code'] ?? $_GET['kode'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'return') {
    verifyCsrf();
    $lookupCode = trim((string)($_POST['receipt_code'] ?? ''));
    $condition = trim((string)($_POST['kondisi_kembali'] ?? ''));
    $note = trim((string)($_POST['catatan'] ?? ''));
    $id = receiptId($lookupCode);
    if (!$id || !in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        redirectTo('pengembalian.php?error=' . urlencode('Kode struk atau kondisi pengembalian tidak valid.'));
    }

    mysqli_begin_transaction($conn);
    try {
        $loanStatement = executeStatement("SELECT * FROM peminjaman WHERE `$loanId` = ? FOR UPDATE", 'i', [$id]);
        $loan = statementRow($loanStatement);
        mysqli_stmt_close($loanStatement);
        if (!$loan || in_array(strtolower((string)$loan[$loanStatus]), ['dikembalikan', 'ditolak', 'selesai', 'returned'], true)) {
            throw new RuntimeException('Transaksi tidak ditemukan atau sudah diproses.');
        }

        $returnedOn = date('Y-m-d');
        $due = new DateTimeImmutable(substr((string)$loan[$loanDue], 0, 10));
        $returnedDate = new DateTimeImmutable($returnedOn);
        $lateDays = max(0, (int)$due->diff($returnedDate)->format('%r%a'));
        $quantity = (int)$loan[$loanQuantity];
        $returnFields = [];
        $returnValues = [];
        $returnTypes = '';
        $addReturn = static function (?string $field, $value, string $type) use (&$returnFields, &$returnValues, &$returnTypes): void {
            if ($field) {
                $returnFields[] = $field;
                $returnValues[] = $value;
                $returnTypes .= $type;
            }
        };
        $addReturn($returnLoanId, $id, 'i');
        $addReturn($returnOfficer, (int)(currentUser()['id_user'] ?? 0), 'i');
        $addReturn($returnDate, $returnedOn, 's');
        $addReturn($returnCondition, $condition, 's');
        $addReturn($lateColumn, $lateDays, 'i');
        $fine = $lateDays * 2000 * $quantity;
        $addReturn($fineColumn, $fine, 'd');
        $addReturn($returnNote, $note, 's');
        $returnSql = 'INSERT INTO pengembalian (' . implode(', ', array_map(static fn($field) => "`$field`", $returnFields)) . ') VALUES (' . implode(', ', array_fill(0, count($returnFields), '?')) . ')';
        $insert = executeStatement($returnSql, $returnTypes, $returnValues);
        mysqli_stmt_close($insert);

        $stock = executeStatement("UPDATE alat SET `$stockColumn` = `$stockColumn` + ? WHERE `$equipmentId` = ?", 'ii', [$quantity, (int)$loan[$loanEquipmentId]]);
        if (mysqli_stmt_affected_rows($stock) !== 1) {
            mysqli_stmt_close($stock);
            if ($equipmentConditionColumn) {
                $conditionUpdate = executeStatement("UPDATE alat SET `$equipmentConditionColumn` = ? WHERE `$equipmentId` = ?", 'si', [$condition, (int)$loan[$loanEquipmentId]]);
                mysqli_stmt_close($conditionUpdate);
            }
            throw new RuntimeException('Alat terkait tidak ditemukan; perubahan stok dibatalkan.');
        }
        mysqli_stmt_close($stock);
        $status = executeStatement("UPDATE peminjaman SET `$loanStatus` = 'dikembalikan' WHERE `$loanId` = ?", 'i', [$id]);
        mysqli_stmt_close($status);
        writeActivity('Memproses pengembalian', formatReceiptCode($id) . ' - kondisi ' . $condition);
        mysqli_commit($conn);
        redirectTo('pengembalian.php?pesan=' . urlencode('Pengembalian berhasil diproses untuk ' . formatReceiptCode($id) . '.'));
    } catch (Throwable $exception) {
        mysqli_rollback($conn);
        redirectTo('pengembalian.php?error=' . urlencode($exception->getMessage()) . '&kode=' . urlencode($lookupCode));
    }
}

$loan = null;
$receiptIdValue = $lookupCode !== '' ? receiptId($lookupCode) : null;
if ($receiptIdValue) {
    $selectName = $userName ? "u.`$userName`" : "u.`$userId`";
    $lookup = executeStatement("SELECT p.*, p.`$loanId` AS loan_id, $selectName AS borrower_name, a.`" . ($equipmentName ?? $equipmentId) . "` AS equipment_name FROM peminjaman p LEFT JOIN users u ON p.`" . ($loanUserId ?? $loanId) . "` = u.`" . ($userId ?? $loanId) . "` LEFT JOIN alat a ON p.`$loanEquipmentId` = a.`$equipmentId` WHERE p.`$loanId` = ? LIMIT 1", 'i', [$receiptIdValue]);
    $loan = statementRow($lookup);
    mysqli_stmt_close($lookup);
}
$returnHistory = mysqli_query($conn, "SELECT r.*, p.`$loanId` AS loan_id FROM pengembalian r LEFT JOIN peminjaman p ON r.`$returnLoanId` = p.`$loanId` ORDER BY r.`" . (firstColumn('pengembalian', ['tgl_kembali', 'tanggal_kembali', 'returned_at', 'id_pengembalian', 'id']) ?? $returnLoanId) . '` DESC LIMIT 10');

pageHeader('Pengembalian via Scan Struk', 'pengembalian');
showMessage();
?>
<div class="card border-0 shadow-sm mb-4"><div class="card-body">
    <h2 class="h6 fw-semibold"><i class="bi bi-upc-scan me-2"></i>Pindai atau masukkan kode struk</h2>
    <form method="get" class="input-group"><input class="form-control form-control-lg" name="kode" value="<?= h($lookupCode) ?>" placeholder="Contoh: PMJ-00000001" autocomplete="off" autofocus><button class="btn btn-primary"><i class="bi bi-search me-1"></i>Cari transaksi</button></form>
    <div class="form-text">Pemindai USB keyboard-wedge dapat langsung mengetikkan kode, lalu tekan Enter. Kode transaksi juga dapat dimasukkan manual.</div>
</div></div>
<?php if ($lookupCode !== '' && !$receiptIdValue): ?><div class="alert alert-warning">Format kode tidak dikenali. Gunakan format PMJ-00000001 atau ID transaksi.</div>
<?php elseif ($receiptIdValue && !$loan): ?><div class="alert alert-warning">Transaksi <?= h($lookupCode) ?> tidak ditemukan.</div>
<?php elseif ($loan): ?>
    <?php
        $previewLateDays = 0;
        $previewFine = 0;
        if (strtolower((string)$loan[$loanStatus]) !== 'dikembalikan') {
            $previewDue = new DateTimeImmutable(substr((string)$loan[$loanDue], 0, 10));
            $previewToday = new DateTimeImmutable(date('Y-m-d'));
            $previewLateDays = max(0, (int)$previewDue->diff($previewToday)->format('%r%a'));
            $previewFine = $previewLateDays * 2000 * (int)$loan[$loanQuantity];
        }
    ?>
    <?php if (in_array(strtolower((string)$loan[$loanStatus]), ['dikembalikan', 'ditolak', 'selesai', 'returned'], true)): ?>
        <div class="alert alert-info">Transaksi <?= h(formatReceiptCode((int)$loan['loan_id'])) ?> sudah berstatus <?= h($loan[$loanStatus]) ?>.</div>
    <?php else: ?>
        <div class="card border-0 shadow-sm mb-4"><div class="card-body"><h2 class="h5 fw-bold">Verifikasi <?= h(formatReceiptCode((int)$loan['loan_id'])) ?></h2>
            <div class="row g-2 mb-4"><div class="col-md-3"><span class="text-muted">Peminjam</span><div class="fw-semibold"><?= h($loan['borrower_name'] ?? '—') ?></div></div><div class="col-md-3"><span class="text-muted">Alat</span><div class="fw-semibold"><?= h($loan['equipment_name'] ?? '—') ?></div></div><div class="col-md-2"><span class="text-muted">Jumlah</span><div class="fw-semibold"><?= (int)$loan[$loanQuantity] ?></div></div><div class="col-md-4"><span class="text-muted">Jatuh tempo</span><div class="fw-semibold"><?= h($loan[$loanDue]) ?></div></div></div>
            <div class="alert <?= $previewLateDays > 0 ? 'alert-danger' : 'alert-success' ?> py-2">
                <strong>Terlambat:</strong> <?= $previewLateDays ?> hari
                <span class="mx-2">·</span>
                <strong>Denda:</strong> Rp <?= number_format($previewFine, 0, ',', '.') ?>
                <span class="text-muted">(Rp 2.000/hari/unit)</span>
            </div>
            <form method="post" class="row g-3"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="return"><input type="hidden" name="receipt_code" value="<?= h(formatReceiptCode((int)$loan['loan_id'])) ?>">
                <div class="col-md-4"><label class="form-label">Kondisi alat saat kembali</label><select class="form-select" name="kondisi_kembali" required><?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $condition): ?><option value="<?= h($condition) ?>"><?= h(ucfirst($condition)) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-8"><label class="form-label">Catatan pemeriksaan (opsional)</label><input class="form-control" name="catatan" maxlength="255"></div>
                <div class="col-12"><button class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Konfirmasi pengembalian & tambah stok</button></div>
            </form>
        </div></div>
    <?php endif; ?>
<?php endif; ?>
<div class="card border-0 shadow-sm"><div class="card-header bg-white fw-semibold">Riwayat pengembalian terbaru</div><div class="table-responsive"><table class="table table-hover mb-0"><thead class="table-light"><tr><?php foreach (tableColumns('pengembalian') as $column): ?><th><?= h(ucwords(str_replace('_', ' ', $column))) ?></th><?php endforeach; ?><th>Struk</th></tr></thead><tbody>
    <?php if ($returnHistory): while ($row = mysqli_fetch_assoc($returnHistory)): ?><tr><?php foreach (tableColumns('pengembalian') as $column): ?><td><?= h($row[$column] ?? '—') ?></td><?php endforeach; ?><td><?= h(isset($row['loan_id']) ? formatReceiptCode((int)$row['loan_id']) : '—') ?></td></tr><?php endwhile; else: ?><tr><td class="text-center text-muted py-4" colspan="<?= count(tableColumns('pengembalian')) + 1 ?>">Belum ada data pengembalian.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php pageFooter(); ?>
