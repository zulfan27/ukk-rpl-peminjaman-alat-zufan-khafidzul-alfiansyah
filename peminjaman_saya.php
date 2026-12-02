<?php
require_once __DIR__ . '/admin/app.php';

$user = refreshSessionUser();
if (!$user || ($user['role'] ?? '') !== 'peminjam') {
    redirectTo('login.php');
}

$loanId = firstColumn('peminjaman', ['id_peminjaman', 'id']);
$loanUser = firstColumn('peminjaman', ['id_user', 'user_id', 'id_peminjam']);
$loanTool = firstColumn('peminjaman', ['id_alat', 'alat_id']);
$loanQty = firstColumn('peminjaman', ['jumlah', 'quantity']);
$loanRequested = firstColumn('peminjaman', ['tgl_pengajuan', 'created_at', 'tanggal_pengajuan']);
$loanDate = firstColumn('peminjaman', ['tgl_pinjam', 'tanggal_pinjam', 'borrowed_at']);
$loanDue = firstColumn('peminjaman', ['tgl_kembali_rencana', 'tanggal_jatuh_tempo', 'tgl_jatuh_tempo', 'tanggal_kembali']);
$loanStatus = firstColumn('peminjaman', ['status', 'status_peminjaman']);
$loanNote = firstColumn('peminjaman', ['catatan', 'keterangan', 'notes']);
$toolId = firstColumn('alat', ['id_alat', 'id']);
$toolName = firstColumn('alat', ['nama_alat', 'nama', 'name']);
$toolStock = firstColumn('alat', ['stok', 'stock', 'jumlah']);
$toolCondition = firstColumn('alat', ['kondisi', 'condition']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $tool = (int)($_POST['id_alat'] ?? 0);
    $quantity = filter_var($_POST['jumlah'] ?? null, FILTER_VALIDATE_INT);
    $borrowed = trim((string)($_POST['tgl_pinjam'] ?? ''));
    $due = trim((string)($_POST['tgl_kembali_rencana'] ?? ''));
    $note = trim((string)($_POST['catatan'] ?? ''));
    if ($tool < 1 || $quantity === false || $quantity < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $borrowed) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) || $due < $borrowed) {
        redirectTo('peminjaman_saya.php?error=' . urlencode('Lengkapi data pengajuan dengan benar.'));
    }

    mysqli_begin_transaction($conn);
    try {
        $active = executeStatement("SELECT COALESCE(SUM(`$loanQty`),0) AS total FROM peminjaman WHERE `$loanUser` = ? AND LOWER(`$loanStatus`) IN ('menunggu','disetujui','dipinjam','aktif')", 'i', [(int)$user['id_user']]);
        $activeCount = (int)(statementRow($active)['total'] ?? 0);
        mysqli_stmt_close($active);
        if ($activeCount + $quantity > 3) {
            throw new RuntimeException('Batas peminjaman adalah 3 barang aktif. Anda saat ini memiliki ' . $activeCount . ' barang dalam pengajuan atau peminjaman.');
        }

        $toolQuery = executeStatement("SELECT `$toolStock` AS stok" . ($toolCondition ? ", `$toolCondition` AS kondisi" : '') . " FROM alat WHERE `$toolId` = ? FOR UPDATE", 'i', [$tool]);
        $toolRow = statementRow($toolQuery);
        mysqli_stmt_close($toolQuery);
        if (!$toolRow || (int)$toolRow['stok'] < $quantity) {
            throw new RuntimeException('Stok alat tidak mencukupi.');
        }
        if (($toolRow['kondisi'] ?? 'baik') !== 'baik') {
            throw new RuntimeException('Alat dengan kondisi tidak baik tidak dapat diajukan.');
        }

        $fields = [$loanUser, $loanTool, $loanQty, $loanRequested, $loanDate, $loanDue, $loanStatus, $loanNote];
        $fields = array_values(array_filter($fields));
        $values = [(int)$user['id_user'], $tool, $quantity, date('Y-m-d H:i:s'), $borrowed, $due, 'menunggu', $note];
        $types = 'iiiissss';
        $fieldSql = implode(', ', array_map(static fn($field) => "`$field`", $fields));
        $insert = executeStatement("INSERT INTO peminjaman ($fieldSql) VALUES (" . implode(', ', array_fill(0, count($fields), '?')) . ')', $types, $values);
        mysqli_stmt_close($insert);
        mysqli_commit($conn);
        redirectTo('peminjaman_saya.php?pesan=' . urlencode('Pengajuan peminjaman berhasil dikirim dan menunggu persetujuan petugas.'));
    } catch (Throwable $exception) {
        mysqli_rollback($conn);
        redirectTo('peminjaman_saya.php?error=' . urlencode($exception->getMessage()));
    }
}

$tools = statementRows(executeStatement("SELECT `$toolId` AS id_alat, `$toolName` AS nama_alat, `$toolStock` AS stok FROM alat WHERE `$toolStock` > 0" . ($toolCondition ? " AND `$toolCondition` = 'baik'" : '') . " ORDER BY `$toolName`"));
$list = executeStatement(
    "SELECT p.*, a.`$toolName` AS nama_alat FROM peminjaman p LEFT JOIN alat a ON p.`$loanTool` = a.`$toolId` WHERE p.`$loanUser` = ? ORDER BY p.`$loanId` DESC",
    'i',
    [(int)$user['id_user']]
);
$history = statementRows($list);
mysqli_stmt_close($list);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#176ee8">
    <meta name="mobile-web-app-capable" content="yes">
    <title>Peminjaman Saya - Inventaris Lab</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="apple-touch-icon" href="assets/images/logo.png">
    <link rel="manifest" href="manifest.json">
    <link rel="stylesheet" href="assets/css/branding.css">
</head>
<body class="bg-light">
<nav class="navbar bg-white border-bottom sticky-top"><div class="container">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="inventaris.php"><img class="brand-logo brand-logo-nav" src="assets/images/logo.png" alt="">Inventaris Lab</a>
    <div class="d-flex gap-2"><a href="inventaris.php" class="btn btn-outline-primary btn-sm">Katalog</a><a href="logout.php" class="btn btn-light btn-sm">Keluar</a></div>
</div></nav>
<main class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4"><div><div class="text-muted small">Peminjam</div><h1 class="h4 fw-bold mb-0"><?= h($user['nama_lengkap'] ?? $user['username']) ?></h1></div><span class="badge text-bg-primary">Maksimal 3 peminjaman aktif</span></div>
    <?php if (isset($_GET['pesan'])): ?><div class="alert alert-success"><?= h($_GET['pesan']) ?></div><?php endif; ?>
    <?php if (isset($_GET['error'])): ?><div class="alert alert-danger"><?= h($_GET['error']) ?></div><?php endif; ?>
    <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-semibold">Ajukan peminjaman</div><div class="card-body">
        <form method="post" class="row g-3">
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <div class="col-md-6"><label class="form-label">Alat</label><select class="form-select" name="id_alat" required><option value="">Pilih alat</option><?php foreach ($tools as $tool): ?><option value="<?= (int)$tool['id_alat'] ?>"><?= h($tool['nama_alat']) ?> (<?= (int)$tool['stok'] ?> tersedia)</option><?php endforeach; ?></select></div>
            <div class="col-md-2"><label class="form-label">Jumlah</label><input class="form-control" type="number" name="jumlah" min="1" value="1" required></div>
            <div class="col-md-2"><label class="form-label">Tanggal pinjam</label><input class="form-control" type="date" name="tgl_pinjam" value="<?= h(date('Y-m-d')) ?>" required></div>
            <div class="col-md-2"><label class="form-label">Jatuh tempo</label><input class="form-control" type="date" name="tgl_kembali_rencana" value="<?= h(date('Y-m-d', strtotime('+7 days'))) ?>" required></div>
            <div class="col-12"><label class="form-label">Keperluan / catatan</label><input class="form-control" name="catatan" maxlength="255"></div>
            <div class="col-12"><button class="btn btn-primary"><i class="bi bi-send me-1"></i>Kirim pengajuan</button></div>
        </form>
    </div></div>
    <div class="card border-0 shadow-sm"><div class="card-header bg-white fw-semibold">Riwayat peminjaman saya</div><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Kode</th><th>Alat</th><th>Jumlah</th><th>Jatuh tempo</th><th>Status</th><th>Struk</th></tr></thead><tbody>
        <?php foreach ($history as $row): ?><tr>
            <td><?= h(formatReceiptCode((int)$row[$loanId])) ?></td>
            <td><?= h($row['nama_alat'] ?? '—') ?></td>
            <td><?= (int)$row[$loanQty] ?></td>
            <td><?= h($row[$loanDue]) ?></td>
            <td><span class="badge <?= ($row[$loanStatus] === 'disetujui') ? 'text-bg-success' : (($row[$loanStatus] === 'ditolak') ? 'text-bg-danger' : (($row[$loanStatus] === 'dikembalikan') ? 'text-bg-secondary' : 'text-bg-warning')) ?>"><?= h(ucfirst($row[$loanStatus])) ?></span></td>
            <td><button type="button" class="btn btn-sm btn-outline-primary" onclick='printLoanReceipt(<?= json_encode(formatReceiptCode((int)$row[$loanId])) ?>, <?= json_encode((string)$row['nama_alat']) ?>, <?= (int)$row[$loanQty] ?>, <?= json_encode((string)$row[$loanDue]) ?>, <?= json_encode((string)$row[$loanStatus]) ?>)'><i class="bi bi-printer"></i> Cetak</button></td>
        </tr><?php endforeach; ?>
        <?php if (!$history): ?><tr><td colspan="6" class="text-center text-muted py-4">Belum ada pengajuan peminjaman.</td></tr><?php endif; ?>
    </tbody></table></div></div>
</main>
<script>
function printLoanReceipt(code, tool, quantity, due, status) {
    const win = window.open('', '_blank', 'width=480,height=640');
    win.document.write('<html><head><title>Struk ' + code + '</title><style>body{font-family:Arial,sans-serif;padding:24px}h1{font-size:20px;border-bottom:1px dashed #333;padding-bottom:10px}.row{display:flex;justify-content:space-between;margin:10px 0}.footer{text-align:center;border-top:1px dashed #333;margin-top:20px;padding-top:12px;font-size:12px}@media print{button{display:none}}</style></head><body>');
    win.document.write('<h1>BUKTI PEMINJAMAN ALAT</h1><div class="row"><strong>Kode</strong><span>' + code + '</span></div><div class="row"><strong>Peminjam</strong><span><?= h($user['nama_lengkap'] ?? $user['username']) ?></span></div><div class="row"><strong>Alat</strong><span>' + tool + '</span></div><div class="row"><strong>Jumlah</strong><span>' + quantity + ' barang</span></div><div class="row"><strong>Batas kembali</strong><span>' + due + '</span></div><div class="row"><strong>Status</strong><span>' + status + '</span></div><div class="footer">Inventaris Lab - Simpan struk ini<br>Batas maksimal peminjaman: 3 barang</div>');
    win.document.write('<button onclick="window.print()">Cetak Struk</button></body></html>');
    win.document.close();
}
</script>
</body>
</html>
