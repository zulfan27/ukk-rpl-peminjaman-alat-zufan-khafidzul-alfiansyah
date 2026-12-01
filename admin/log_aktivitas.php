<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

$columns = tableColumns('log_aktivitas');
$activityColumn = firstColumn('log_aktivitas', ['aktivitas', 'activity', 'aksi']);
$detailsColumn = firstColumn('log_aktivitas', ['keterangan', 'deskripsi', 'details']);
$timeColumn = firstColumn('log_aktivitas', ['waktu', 'created_at', 'tanggal']);
$search = trim((string)($_GET['q'] ?? ''));
$from = trim((string)($_GET['dari'] ?? ''));
$to = trim((string)($_GET['sampai'] ?? ''));
$conditions = [];
$params = [];
$types = '';
if ($search !== '') {
    $searchable = array_filter([$activityColumn, $detailsColumn]);
    if ($searchable) {
        $conditions[] = '(' . implode(' OR ', array_map(static fn($field) => "`$field` LIKE ?", $searchable)) . ')';
        foreach ($searchable as $_) {
            $params[] = '%' . $search . '%';
            $types .= 's';
        }
    }
}
if ($timeColumn && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $conditions[] = "DATE(`$timeColumn`) >= ?";
    $params[] = $from;
    $types .= 's';
}
if ($timeColumn && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $conditions[] = "DATE(`$timeColumn`) <= ?";
    $params[] = $to;
    $types .= 's';
}
$sql = 'SELECT * FROM log_aktivitas';
if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$orderColumn = $timeColumn ?? firstColumn('log_aktivitas', ['id_log', 'id']);
$sql .= $orderColumn ? " ORDER BY `$orderColumn` DESC" : '';
$sql .= ' LIMIT 300';
$statement = executeStatement($sql, $types, $params);
$logs = statementRows($statement);
mysqli_stmt_close($statement);

pageHeader('Log Aktivitas', 'log_aktivitas');
showMessage();
?>
<form class="card card-body border-0 shadow-sm mb-3" method="get"><div class="row g-2">
    <div class="col-lg-5"><input class="form-control" name="q" value="<?= h($search) ?>" placeholder="Cari aktivitas atau keterangan"></div>
    <div class="col-sm-5 col-lg-3"><input class="form-control" type="date" name="dari" value="<?= h($from) ?>" aria-label="Tanggal mulai"></div>
    <div class="col-sm-5 col-lg-3"><input class="form-control" type="date" name="sampai" value="<?= h($to) ?>" aria-label="Tanggal akhir"></div>
    <div class="col-sm-2 col-lg-1 d-grid"><button class="btn btn-outline-primary"><i class="bi bi-search"></i></button></div>
</div></form>
<div class="card border-0 shadow-sm"><div class="card-header bg-white text-muted small">Menampilkan maksimal 300 catatan terbaru</div><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><?php foreach ($columns as $column): ?><th><?= h(ucwords(str_replace('_', ' ', $column))) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($logs as $log): ?><tr><?php foreach ($columns as $column): ?><td><?= h($log[$column] ?? '—') ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    <?php if (!$logs): ?><tr><td colspan="<?= count($columns) ?>" class="text-center text-muted py-4">Tidak ada aktivitas pada filter tersebut.</td></tr><?php endif; ?>
    </tbody>
</table></div></div>
<?php pageFooter(); ?>
