<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

$input = trim((string)($_GET['rfid'] ?? ''));
$code = trim((string)($_GET['struk'] ?? ''));
$rfidColumn = firstColumn('users', ['rfid_uid', 'uid_rfid', 'kode_rfid']);
$idColumn = firstColumn('users', ['id_user', 'id']);
$nameColumn = firstColumn('users', ['nama_lengkap', 'nama', 'name']);
$statusColumn = firstColumn('users', ['status', 'aktif']);
$usernameColumn = firstColumn('users', ['username', 'email', 'no_telp']);
$user = null;
$searchError = '';
if ($input !== '') {
    if ($rfidColumn) {
        $statement = executeStatement("SELECT * FROM users WHERE `$rfidColumn` = ? LIMIT 1", 's', [$input]);
        $user = statementRow($statement);
        mysqli_stmt_close($statement);
        if (!$user) {
            $searchError = 'UID RFID tidak terdaftar.';
        }
    } else {
        $searchError = 'Kolom UID RFID belum tersedia. Jalankan database/rfid_migration.sql untuk mengaktifkan pencarian RFID. Pencarian manual tetap dapat digunakan.';
    }
}
$manualQuery = trim((string)($_GET['q'] ?? ''));
$manualUsers = [];
if ($manualQuery !== '') {
    $searchable = array_filter([$nameColumn, $usernameColumn, firstColumn('users', ['no_telp'])]);
    $where = implode(' OR ', array_map(static fn($field) => "`$field` LIKE ?", $searchable));
    $params = array_fill(0, count($searchable), '%' . $manualQuery . '%');
    $statement = executeStatement("SELECT * FROM users WHERE ($where)" . ($statusColumn ? " AND (`$statusColumn` = 'aktif' OR `$statusColumn` = 1)" : '') . ' ORDER BY ' . ($nameColumn ? "`$nameColumn`" : "`$idColumn`") . ' LIMIT 20', str_repeat('s', count($params)), $params);
    $manualUsers = statementRows($statement);
    mysqli_stmt_close($statement);
}
$receiptLoan = null;
$parsedReceiptId = $code !== '' ? receiptId($code) : null;
if ($parsedReceiptId) {
    $loanId = firstColumn('peminjaman', ['id_peminjaman', 'id']);
    $loanStatus = firstColumn('peminjaman', ['status', 'status_peminjaman']);
    $loanDue = firstColumn('peminjaman', ['tgl_kembali_rencana', 'tanggal_jatuh_tempo', 'tgl_jatuh_tempo', 'tanggal_kembali']);
    $loanEquipmentId = firstColumn('peminjaman', ['id_alat', 'alat_id']);
    $loanUserId = firstColumn('peminjaman', ['id_user', 'user_id', 'id_peminjam']);
    $loanQuantity = firstColumn('peminjaman', ['jumlah', 'quantity']);
    $equipmentId = firstColumn('alat', ['id_alat', 'id']);
    $equipmentName = firstColumn('alat', ['nama_alat', 'nama', 'name']);
    $statement = executeStatement("SELECT p.*, u.`" . ($nameColumn ?? $idColumn) . "` AS borrower_name, a.`" . ($equipmentName ?? $equipmentId) . "` AS equipment_name FROM peminjaman p LEFT JOIN users u ON p.`$loanUserId` = u.`$idColumn` LEFT JOIN alat a ON p.`$loanEquipmentId` = a.`$equipmentId` WHERE p.`$loanId` = ? LIMIT 1", 'i', [$parsedReceiptId]);
    $receiptLoan = statementRow($statement);
    mysqli_stmt_close($statement);
}

pageHeader('Scan & Transaksi Cepat', 'scan');
showMessage();
?>
<div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
        <h2 class="h5 fw-semibold"><i class="bi bi-person-badge me-2 text-primary"></i>Identifikasi kartu RFID</h2>
        <form method="get"><label class="form-label" for="rfid">UID kartu / kata kunci pengguna</label><div class="input-group"><input id="rfid" class="form-control" name="rfid" value="<?= h($input) ?>" placeholder="Scan UID RFID, tekan Enter" autocomplete="off" autofocus><button class="btn btn-primary"><i class="bi bi-search"></i></button></div></form>
        <?php if ($searchError): ?><div class="alert alert-warning mt-3 mb-0"><?= h($searchError) ?></div><?php endif; ?>
        <?php if ($user): ?><div class="alert alert-success mt-3 mb-0"><strong><?= h($user[$nameColumn] ?? 'Pengguna') ?></strong> — <?= h($user[$usernameColumn] ?? 'UID cocok') ?><div class="mt-2"><a class="btn btn-sm btn-success" href="peminjaman.php?user_id=<?= (int)$user[$idColumn] ?>">Buat peminjaman untuk pengguna ini</a></div></div><?php endif; ?>
        <?php if (!$rfidColumn): ?><p class="form-text mt-2">Pencarian pengguna alternatif tersedia di bawah.</p><?php endif; ?>
    </div></div></div>
    <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
        <h2 class="h5 fw-semibold"><i class="bi bi-receipt me-2 text-success"></i>Baca struk peminjaman</h2>
        <form method="get" action="scan.php"><label class="form-label" for="struk">Kode struk / nomor transaksi</label><div class="input-group"><input id="struk" class="form-control" name="struk" value="<?= h($code) ?>" placeholder="Scan kode PMJ-00000001, tekan Enter" autocomplete="off"><button class="btn btn-success"><i class="bi bi-search"></i></button></div></form>
        <?php if ($code !== '' && !$parsedReceiptId): ?><div class="alert alert-warning mt-3 mb-0">Format kode struk tidak dikenali.</div>
        <?php elseif ($parsedReceiptId && !$receiptLoan): ?><div class="alert alert-warning mt-3 mb-0">Struk <?= h($code) ?> tidak ditemukan.</div>
        <?php elseif ($receiptLoan): ?><div class="alert alert-info mt-3 mb-0"><strong><?= h(formatReceiptCode($parsedReceiptId)) ?></strong> · <?= h($receiptLoan['borrower_name'] ?? '—') ?> · <?= h($receiptLoan['equipment_name'] ?? '—') ?><div class="mt-2"><a class="btn btn-sm btn-primary" href="pengembalian.php?kode=<?= h(formatReceiptCode($parsedReceiptId)) ?>">Verifikasi / proses pengembalian</a></div></div><?php endif; ?>
    </div></div></div>
</div>
<div class="card border-0 shadow-sm"><div class="card-header bg-white fw-semibold">Pencarian manual pengguna</div><div class="card-body">
    <form method="get" class="row g-2 mb-3"><div class="col"><input class="form-control" name="q" value="<?= h($manualQuery) ?>" placeholder="Nama, username, atau nomor telepon"></div><div class="col-auto"><button class="btn btn-outline-primary">Cari</button></div></form>
    <?php if ($manualQuery !== ''): ?><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Nama</th><th>Username</th><th>Role</th><th>Aksi</th></tr></thead><tbody>
        <?php foreach ($manualUsers as $person): ?><tr><td><?= h($person[$nameColumn] ?? '—') ?></td><td><?= h($person[$usernameColumn] ?? '—') ?></td><td><?= h($person[firstColumn('users', ['role', 'peran'])] ?? '—') ?></td><td><a class="btn btn-sm btn-outline-primary" href="peminjaman.php?user_id=<?= (int)$person[$idColumn] ?>">Pilih peminjam</a></td></tr><?php endforeach; ?>
        <?php if (!$manualUsers): ?><tr><td colspan="4" class="text-muted text-center">Pengguna tidak ditemukan.</td></tr><?php endif; ?>
    </tbody></table></div><?php endif; ?>
</div></div>
<?php pageFooter(); ?>
