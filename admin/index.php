<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

$alatId = firstColumn('alat', ['id_alat', 'id']);
$stokColumn = firstColumn('alat', ['stok', 'stock', 'jumlah']);
$pinjamId = firstColumn('peminjaman', ['id_peminjaman', 'id']);
$statusColumn = firstColumn('peminjaman', ['status', 'status_peminjaman']);
$dueColumn = firstColumn('peminjaman', ['tgl_kembali_rencana', 'tanggal_jatuh_tempo', 'tgl_jatuh_tempo', 'tanggal_kembali']);
$equipmentCondition = firstColumn('alat', ['kondisi', 'condition']);
$activeCount = 0;
$lateCount = 0;
if ($statusColumn) {
    $activeStatuses = "'disetujui', 'approved', 'dipinjam', 'aktif', 'borrowed'";
    $statusSql = "LOWER(`$statusColumn`) IN ($activeStatuses)";
    $active = mysqli_query($conn, "SELECT COUNT(*) AS total FROM peminjaman WHERE $statusSql");
    $activeCount = (int)(mysqli_fetch_assoc($active)['total'] ?? 0);
    if ($dueColumn) {
        $late = mysqli_query($conn, "SELECT COUNT(*) AS total FROM peminjaman WHERE $statusSql AND `$dueColumn` < CURDATE()");
        $lateCount = (int)(mysqli_fetch_assoc($late)['total'] ?? 0);
    }
}
$todayReturns = 0;
$returnDate = firstColumn('pengembalian', ['tgl_kembali', 'tanggal_kembali', 'returned_at']);
if ($returnDate) {
    $returns = mysqli_query($conn, "SELECT COUNT(*) AS total FROM pengembalian WHERE DATE(`$returnDate`) = CURDATE()");
    $todayReturns = (int)(mysqli_fetch_assoc($returns)['total'] ?? 0);
}
$totalEquipment = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM alat"))['total'] ?? 0);
$stockCondition = $equipmentCondition ? " WHERE `$equipmentCondition` = 'baik'" : '';
$totalStock = $stokColumn ? (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(`$stokColumn`), 0) AS total FROM alat$stockCondition"))['total'] ?? 0) : 0;
$totalUsers = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM users"))['total'] ?? 0);
$statusSummary = [];
if ($statusColumn) {
    $statusResult = mysqli_query($conn, "SELECT `$statusColumn` AS status, COUNT(*) AS total FROM peminjaman GROUP BY `$statusColumn` ORDER BY total DESC");
    while ($row = mysqli_fetch_assoc($statusResult)) {
        $statusSummary[] = $row;
    }
}
$logOrder = firstColumn('log_aktivitas', ['waktu', 'created_at', 'tanggal', 'id_log', 'id']);
$logs = $logOrder ? mysqli_query($conn, "SELECT * FROM log_aktivitas ORDER BY `$logOrder` DESC LIMIT 8") : mysqli_query($conn, 'SELECT * FROM log_aktivitas LIMIT 8');
$logColumns = tableColumns('log_aktivitas');

pageHeader('Dashboard', 'index');
showMessage();
?>
<div class="row g-3 mb-4">
    <?php foreach ([
        ['Jenis alat', $totalEquipment, 'box-seam', 'primary'],
        ['Total stok tersedia', $totalStock, 'boxes', 'success'],
        ['Peminjaman aktif', $activeCount, 'arrow-left-right', 'warning'],
        ['Terlambat / kembali hari ini', $lateCount . ' / ' . $todayReturns, 'clock-history', 'danger'],
    ] as [$label, $value, $icon, $color]): ?>
        <div class="col-sm-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><div class="text-muted small"><?= h($label) ?></div><div class="fs-3 fw-bold"><?= h($value) ?></div></div><i class="bi bi-<?= h($icon) ?> fs-2 text-<?= h($color) ?>"></i></div></div></div>
    <?php endforeach; ?>
</div>
<div class="row g-3">
    <div class="col-lg-5"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-semibold">Ringkasan status peminjaman</div><div class="card-body">
        <?php if ($statusSummary): foreach ($statusSummary as $status): ?>
            <?php $width = min(100, (int)$status['total'] * 100 / max(1, array_sum(array_column($statusSummary, 'total')))); ?>
            <div class="d-flex justify-content-between mb-1"><span><?= h(ucfirst((string)$status['status'])) ?></span><strong><?= (int)$status['total'] ?></strong></div><div class="progress mb-3" role="progressbar" aria-valuenow="<?= (int)$width ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:<?= (int)$width ?>%"></div></div>
        <?php endforeach; else: ?><p class="text-muted mb-0">Belum ada data transaksi.</p><?php endif; ?>
        <div class="border-top pt-3 mt-3 text-muted small"><?= $totalUsers ?> pengguna terdaftar</div>
    </div></div></div>
    <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-header bg-white fw-semibold">Aktivitas terbaru</div><div class="table-responsive"><table class="table table-hover mb-0"><thead class="table-light"><tr><?php foreach ($logColumns as $column): ?><th><?= h(ucwords(str_replace('_', ' ', $column))) ?></th><?php endforeach; ?></tr></thead><tbody>
        <?php if ($logs && mysqli_num_rows($logs)): while ($log = mysqli_fetch_assoc($logs)): ?><tr><?php foreach ($log as $value): ?><td><?= h($value ?? '—') ?></td><?php endforeach; ?></tr><?php endwhile; else: ?><tr><td class="text-center text-muted py-4" colspan="<?= max(1, count($logColumns)) ?>">Belum ada aktivitas.</td></tr><?php endif; ?>
    </tbody></table></div><div class="card-footer bg-white text-end"><a href="log_aktivitas.php" class="small text-decoration-none">Lihat semua aktivitas <i class="bi bi-arrow-right"></i></a></div></div></div>
</div>
<?php pageFooter(); ?>
