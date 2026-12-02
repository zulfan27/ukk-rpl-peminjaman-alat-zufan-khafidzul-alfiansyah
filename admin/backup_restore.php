<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

if ((currentUser()['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Hanya admin yang dapat mengelola backup dan restore database.');
}

function dbConnectionConfig(): array
{
    require __DIR__ . '/../koneksi.php';
    return [
        'host' => (string)$host,
        'user' => (string)$user,
        'pass' => (string)$pass,
        'db' => (string)$db,
    ];
}

function findMysqlBinary(string $binary): ?string
{
    $candidates = [
        'C:\\xampp\\mysql\\bin\\' . $binary . '.exe',
        'C:\\xampp\\mysql\\bin\\' . $binary,
        $binary,
    ];
    foreach ($candidates as $candidate) {
        if ($candidate === $binary || is_file($candidate)) {
            return $candidate;
        }
    }
    return null;
}

function runMysqlDump(string $host, string $user, string $pass, string $db, string $outputPath): void
{
    $mysqldump = findMysqlBinary('mysqldump');
    if (!$mysqldump) {
        throw new RuntimeException('Program mysqldump tidak ditemukan.');
    }

    $args = [
        $mysqldump,
        '--host=' . $host,
        '--user=' . $user,
        '--routines',
        '--triggers',
        '--single-transaction',
        '--result-file=' . $outputPath,
        $db,
    ];
    $env = $pass !== '' ? ['MYSQL_PWD' => $pass] : null;
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($args, $descriptors, $pipes, null, $env);
    if (!is_resource($process)) {
        throw new RuntimeException('Gagal menjalankan proses mysqldump.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    if ($exitCode !== 0 || !is_file($outputPath) || filesize($outputPath) === 0) {
        $detail = trim((string)($stderr ?: $stdout));
        throw new RuntimeException('Backup database gagal' . ($detail !== '' ? ': ' . $detail : '.'));
    }
}

function runMysqlRestore(string $host, string $user, string $pass, string $db, string $sqlPath): void
{
    $mysql = findMysqlBinary('mysql');
    if (!$mysql) {
        throw new RuntimeException('Program mysql client tidak ditemukan.');
    }
    if (!is_file($sqlPath) || !is_readable($sqlPath)) {
        throw new RuntimeException('File SQL tidak dapat dibaca.');
    }

    $args = [
        $mysql,
        '--host=' . $host,
        '--user=' . $user,
        '--default-character-set=utf8mb4',
        $db,
    ];
    $env = $pass !== '' ? ['MYSQL_PWD' => $pass] : null;
    $descriptors = [
        0 => ['file', $sqlPath, 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($args, $descriptors, $pipes, null, $env);
    if (!is_resource($process)) {
        throw new RuntimeException('Gagal menjalankan proses restore mysql.');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    if ($exitCode !== 0) {
        $detail = trim((string)($stderr ?: $stdout));
        throw new RuntimeException('Restore database gagal' . ($detail !== '' ? ': ' . $detail : '.'));
    }
}

$dbConfig = dbConnectionConfig();
$backupFile = __DIR__ . '/../database/db_peminjaman_alat_backup.sql';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'backup_save' || $action === 'backup_download') {
        try {
            $targetDir = dirname($backupFile);
            if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                throw new RuntimeException('Folder database tidak dapat disiapkan.');
            }
            $tmpFile = tempnam(sys_get_temp_dir(), 'dbbak_');
            if ($tmpFile === false) {
                throw new RuntimeException('Gagal membuat berkas sementara backup.');
            }
            try {
                runMysqlDump($dbConfig['host'], $dbConfig['user'], $dbConfig['pass'], $dbConfig['db'], $tmpFile);
                if (!copy($tmpFile, $backupFile)) {
                    throw new RuntimeException('Gagal menyimpan file backup ke folder database.');
                }
                writeActivity('Backup database', 'File: database/db_peminjaman_alat_backup.sql');
                if ($action === 'backup_download') {
                    $downloadName = 'db_peminjaman_alat_' . date('Y-m-d_His') . '.sql';
                    header('Content-Type: application/sql; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
                    header('Content-Length: ' . filesize($tmpFile));
                    readfile($tmpFile);
                    @unlink($tmpFile);
                    exit;
                }
            } finally {
                if (is_file($tmpFile)) {
                    @unlink($tmpFile);
                }
            }
            redirectTo('backup_restore.php?pesan=' . urlencode('Backup database berhasil disimpan ke database/db_peminjaman_alat_backup.sql.'));
        } catch (Throwable $exception) {
            redirectTo('backup_restore.php?error=' . urlencode($exception->getMessage()));
        }
    }

    if ($action === 'restore_upload') {
        $upload = $_FILES['sql_file'] ?? [];
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            redirectTo('backup_restore.php?error=' . urlencode('Pilih file backup .sql yang valid untuk direstore.'));
        }
        $originalName = (string)($upload['name'] ?? '');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext !== 'sql' || empty($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name']) || (int)($upload['size'] ?? 0) < 1 || (int)($upload['size'] ?? 0) > 10 * 1024 * 1024) {
            redirectTo('backup_restore.php?error=' . urlencode('File harus berekstensi .sql dengan ukuran maksimal 10 MB.'));
        }
        try {
            runMysqlRestore($dbConfig['host'], $dbConfig['user'], $dbConfig['pass'], $dbConfig['db'], $upload['tmp_name']);
            writeActivity('Restore database', 'File unggahan: ' . basename($originalName));
            redirectTo('backup_restore.php?pesan=' . urlencode('Database berhasil direstore dari file ' . basename($originalName) . '.'));
        } catch (Throwable $exception) {
            redirectTo('backup_restore.php?error=' . urlencode($exception->getMessage()));
        }
    }

    if ($action === 'restore_local') {
        try {
            if (!is_file($backupFile)) {
                throw new RuntimeException('File backup lokal database/db_peminjaman_alat_backup.sql belum tersedia.');
            }
            runMysqlRestore($dbConfig['host'], $dbConfig['user'], $dbConfig['pass'], $dbConfig['db'], $backupFile);
            writeActivity('Restore database', 'Dari file lokal database/db_peminjaman_alat_backup.sql');
            redirectTo('backup_restore.php?pesan=' . urlencode('Database berhasil direstore dari backup lokal.'));
        } catch (Throwable $exception) {
            redirectTo('backup_restore.php?error=' . urlencode($exception->getMessage()));
        }
    }
}

$tableCount = 0;
$viewCount = 0;
$tablesResult = mysqli_query($conn, 'SHOW FULL TABLES');
if ($tablesResult) {
    while ($row = mysqli_fetch_row($tablesResult)) {
        if (($row[1] ?? '') === 'VIEW') {
            $viewCount++;
        } else {
            $tableCount++;
        }
    }
}
$escapedDb = mysqli_real_escape_string($conn, $dbConfig['db']);
$functionCount = (int)(mysqli_num_rows(mysqli_query($conn, "SHOW FUNCTION STATUS WHERE Db = '$escapedDb'")) ?: 0);
$procedureCount = (int)(mysqli_num_rows(mysqli_query($conn, "SHOW PROCEDURE STATUS WHERE Db = '$escapedDb'")) ?: 0);
$triggerCount = (int)(mysqli_num_rows(mysqli_query($conn, 'SHOW TRIGGERS')) ?: 0);

$hasBackup = is_file($backupFile);
$backupSize = $hasBackup ? filesize($backupFile) : 0;
$backupModified = $hasBackup ? date('d M Y H:i:s', filemtime($backupFile)) : 'Belum tersedia';

pageHeader('Backup & Restore Database', 'backup_restore');
showMessage();
?>
<div class="row g-3 mb-4">
    <?php foreach ([
        ['Tabel', $tableCount, 'table', 'primary'],
        ['View', $viewCount, 'eye', 'info'],
        ['Function & SP', $functionCount . ' / ' . $procedureCount, 'gear', 'success'],
        ['Trigger', $triggerCount, 'lightning-charge', 'warning'],
    ] as [$label, $value, $icon, $color]): ?>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small"><?= h($label) ?></div>
                        <div class="fs-3 fw-bold"><?= h($value) ?></div>
                    </div>
                    <i class="bi bi-<?= h($icon) ?> fs-2 text-<?= h($color) ?>"></i>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="bi bi-cloud-download me-2 text-primary"></i>Backup Database (.sql)
            </div>
            <div class="card-body">
                <p class="text-muted small">Mengekspor seluruh struktur dan isi database <code><?= h($dbConfig['db']) ?></code> termasuk <strong>tabel, view, function, stored procedure, dan trigger</strong>.</p>
                <div class="border rounded-3 bg-light p-3 mb-3 small">
                    <div><strong>File Backup Server:</strong> <code>database/db_peminjaman_alat_backup.sql</code></div>
                    <div><strong>Ukuran:</strong> <?= $hasBackup ? number_format($backupSize / 1024, 1) . ' KB' : '—' ?></div>
                    <div><strong>Terakhir diperbarui:</strong> <?= h($backupModified) ?></div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="backup_download">
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-download me-1"></i>Backup &amp; Download .SQL
                        </button>
                    </form>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="backup_save">
                        <button class="btn btn-outline-primary" type="submit">
                            <i class="bi bi-hdd me-1"></i>Simpan ke Server
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="bi bi-cloud-upload me-2 text-warning"></i>Restore Database (.sql)
            </div>
            <div class="card-body">
                <p class="text-muted small">Mengembalikan struktur dan data database <code><?= h($dbConfig['db']) ?></code> dari file <code>.sql</code> hasil backup. Pastikan file berasal dari sumber tepercaya.</p>
                <form method="post" enctype="multipart/form-data" class="mb-3" onsubmit="return confirm('Yakin ingin merestore database dari file ini? Data saat ini akan ditimpa sesuai isi SQL.')">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="action" value="restore_upload">
                    <label class="form-label small fw-semibold" for="sqlFile">Unggah file backup (.sql)</label>
                    <div class="input-group">
                        <input class="form-control" type="file" id="sqlFile" name="sql_file" accept=".sql" required>
                        <button class="btn btn-warning" type="submit"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button>
                    </div>
                    <div class="form-text">Maksimal 10 MB. Mendukung routine &amp; trigger hasil mysqldump.</div>
                </form>

                <?php if ($hasBackup): ?>
                    <form method="post" class="border-top pt-3" onsubmit="return confirm('Restore database dari file backup lokal database/db_peminjaman_alat_backup.sql?')">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="restore_local">
                        <button class="btn btn-outline-secondary btn-sm" type="submit">
                            <i class="bi bi-arrow-repeat me-1"></i>Restore dari Backup Server Terakhir
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php pageFooter(); ?>
