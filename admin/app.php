<?php
require_once __DIR__ . '/../koneksi.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function h($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function tableColumns(string $table): array
{
    static $cache = [];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        throw new RuntimeException('Nama tabel tidak valid.');
    }
    if (!isset($cache[$table])) {
        global $conn;
        $result = mysqli_query($conn, "SHOW COLUMNS FROM `$table`");
        if (!$result) {
            throw new RuntimeException('Tidak dapat membaca struktur tabel ' . $table . ': ' . mysqli_error($conn));
        }
        $cache[$table] = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $cache[$table][] = $row['Field'];
        }
    }
    return $cache[$table];
}

function columnMaxLength(string $table, ?string $column): ?int
{
    static $limits = [];
    if (!$column || !in_array($column, tableColumns($table), true)) {
        return null;
    }
    if (!array_key_exists($table . '.' . $column, $limits)) {
        global $conn;
        $result = mysqli_query($conn, "SHOW COLUMNS FROM `$table`");
        if (!$result) {
            throw new RuntimeException('Tidak dapat membaca batas kolom ' . $table . '.' . $column . ': ' . mysqli_error($conn));
        }
        $limits[$table . '.' . $column] = null;
        while ($row = mysqli_fetch_assoc($result)) {
            if ($row['Field'] === $column && preg_match('/^(?:var)?char\((\d+)\)/i', $row['Type'], $match)) {
                $limits[$table . '.' . $column] = (int)$match[1];
                break;
            }
        }
    }
    return $limits[$table . '.' . $column];
}

function fitsColumn(string $table, ?string $column, string $value): bool
{
    $limit = columnMaxLength($table, $column);
    if ($limit === null) {
        return true;
    }
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    return $length <= $limit;
}

function equipmentCatalog(string $search = '', int $category = 0, string $condition = '', string $availability = '', bool $availableOnly = false): array
{
    $idColumn = firstColumn('alat', ['id_alat', 'id']);
    $nameColumn = firstColumn('alat', ['nama_alat', 'nama', 'name']);
    $codeColumn = firstColumn('alat', ['kode_alat', 'kode', 'code']);
    $categoryColumn = firstColumn('alat', ['id_kategori', 'kategori_id']);
    $stockColumn = firstColumn('alat', ['stok', 'stock', 'jumlah']);
    $conditionColumn = firstColumn('alat', ['kondisi', 'condition']);
    if (!$idColumn || !$nameColumn || !$categoryColumn || !$stockColumn) {
        throw new RuntimeException('Struktur tabel alat belum mendukung daftar inventaris.');
    }

    $filters = [];
    $values = [];
    $types = '';
    if ($search !== '') {
        $fields = array_values(array_filter([$nameColumn, $codeColumn]));
        $filters[] = '(' . implode(' OR ', array_map(static fn($field) => "`a`.`$field` LIKE ?", $fields)) . ')';
        foreach ($fields as $_) {
            $values[] = '%' . $search . '%';
            $types .= 's';
        }
    }
    if ($category > 0) {
        $filters[] = "a.`$categoryColumn` = ?";
        $values[] = $category;
        $types .= 'i';
    }
    if ($condition !== '' && $conditionColumn && in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        $filters[] = "a.`$conditionColumn` = ?";
        $values[] = $condition;
        $types .= 's';
    }
    if ($availability === 'available' || $availableOnly) {
        $filters[] = "a.`$stockColumn` > 0";
        if ($availableOnly && $conditionColumn) {
            $filters[] = "a.`$conditionColumn` = 'baik'";
        }
    } elseif ($availability === 'empty') {
        $filters[] = "a.`$stockColumn` <= 0";
    }

    $sql = "SELECT a.*, k.nama_kategori FROM alat a INNER JOIN kategori k ON a.`$categoryColumn` = k.id_kategori";
    if ($filters) {
        $sql .= ' WHERE ' . implode(' AND ', $filters);
    }
    $sql .= " ORDER BY a.`$nameColumn`";
    $statement = executeStatement($sql, $types, $values);
    $rows = statementRows($statement);
    mysqli_stmt_close($statement);
    return $rows;
}

function photoFileName(?string $fileName): string
{
    if (!$fileName || basename($fileName) !== $fileName || !preg_match('/\A[a-f0-9]{32}\.(?:jpe?g|png|webp)\z/i', $fileName)) {
        return 'placeholder.svg';
    }
    $path = __DIR__ . '/../uploads/alat/' . $fileName;
    return is_file($path) ? $fileName : 'placeholder.svg';
}

function equipmentPhotoUrl(?string $fileName, bool $fromAdmin = false): string
{
    $prefix = $fromAdmin ? '../uploads/alat/' : 'uploads/alat/';
    return $prefix . rawurlencode(photoFileName($fileName));
}

function assignLoanUnits(int $loanId, int $toolId, int $quantity): void
{
    global $conn;
    $columns = mysqli_query($conn, "SHOW COLUMNS FROM inventaris_unit");
    $available = [];
    while ($columns && $row = mysqli_fetch_assoc($columns)) {
        $available[] = $row['Field'];
    }
    if (!in_array('status', $available, true) || !in_array('id_peminjaman', $available, true)) {
        return;
    }
    $units = mysqli_query($conn, "SELECT id_unit FROM inventaris_unit WHERE id_alat = " . (int)$toolId . " AND status = 'tersedia' ORDER BY nomor_unit LIMIT " . (int)$quantity);
    while ($units && $unit = mysqli_fetch_assoc($units)) {
        $update = executeStatement("UPDATE inventaris_unit SET status = 'dipinjam', id_peminjaman = ? WHERE id_unit = ?", 'ii', [$loanId, (int)$unit['id_unit']]);
        mysqli_stmt_close($update);
    }
}

function releaseLoanUnits(int $loanId): void
{
    global $conn;
    $columns = mysqli_query($conn, "SHOW COLUMNS FROM inventaris_unit");
    $available = [];
    while ($columns && $row = mysqli_fetch_assoc($columns)) {
        $available[] = $row['Field'];
    }
    if (in_array('status', $available, true) && in_array('id_peminjaman', $available, true)) {
        executeStatement("UPDATE inventaris_unit SET status = 'tersedia', id_peminjaman = NULL WHERE id_peminjaman = ?", 'i', [$loanId]);
    }
}

function uploadEquipmentPhoto(array $upload): ?string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload foto gagal. Pastikan ukuran maksimal 2 MB dan unggah ulang.');
    }
    if (!isset($upload['tmp_name'], $upload['size']) || (int)$upload['size'] < 1 || (int)$upload['size'] > 2 * 1024 * 1024 || !is_uploaded_file($upload['tmp_name'])) {
        throw new RuntimeException('Foto tidak valid atau ukurannya melebihi 2 MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($upload['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Format foto harus JPG, JPEG, PNG, atau WEBP.');
    }
    $image = getimagesize($upload['tmp_name']);
    if (!$image || ($image['mime'] ?? '') !== $mime || $image[0] > 10000 || $image[1] > 10000 || $image[0] * $image[1] > 40000000) {
        throw new RuntimeException('Isi file bukan gambar yang valid.');
    }
    $directory = __DIR__ . '/../uploads/alat';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder upload foto tidak dapat disiapkan.');
    }
    $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($upload['tmp_name'], $directory . DIRECTORY_SEPARATOR . $fileName)) {
        throw new RuntimeException('Foto tidak dapat disimpan ke folder uploads/alat.');
    }
    return $fileName;
}

function deleteEquipmentPhoto(?string $fileName): void
{
    if (!$fileName || photoFileName($fileName) !== $fileName) {
        return;
    }
    $path = __DIR__ . '/../uploads/alat/' . $fileName;
    if (is_file($path) && !unlink($path)) {
        throw new RuntimeException('Foto lama tidak dapat dihapus: ' . $fileName);
    }
}

function assetIdentifier(string $format, string $code, int $unit): string
{
    $formattedUnit = str_pad((string)$unit, 2, '0', STR_PAD_LEFT);
    return strtr($format, [
        '{CODE}' => $code,
        '{YEAR}' => date('Y'),
        '{UNIT}' => $formattedUnit,
    ]);
}

function unitBarcodeCode(int $toolId, int $unit): string
{
    return '899' . str_pad((string)$toolId, 4, '0', STR_PAD_LEFT) . str_pad((string)$unit, 6, '0', STR_PAD_LEFT);
}

function code128Svg(string $value): ?string
{
    static $patterns = [
        '212222','222122','222221','121223','121322','131222','122213','122312','132212',
        '221213','221312','231212','112232','122132','122231','113222','123122','123221',
        '223211','221132','221231','213212','223112','312131','311222','321122','321221',
        '312212','322112','322211','212123','212321','232121','111323','131123','131321',
        '112313','132113','132311','211313','231113','231311','112133','112331','132131',
        '113123','113321','133121','313121','211331','231131','213113','213311','213131',
        '311123','311321','331121','312113','312311','332111','314111','221411','431111',
        '111224','111422','121124','121421','141122','141221','112214','112412','122114',
        '122411','142112','142211','241211','221114','413111','241112','134111','111242',
        '121142','121241','114212','124112','124211','411212','421112','421211','212141',
        '214121','412121','111143','111341','131141','114113','114311','411113','411311',
        '113141','114131','311141','411131','211412','211214','211232','2331112',
    ];
    if ($value === '' || strlen($value) > 160 || preg_match('/[^\x20-\x7E]/', $value)) {
        return null;
    }

    $codes = [104];
    $checksum = 104;
    for ($index = 0, $length = strlen($value); $index < $length; $index++) {
        $code = ord($value[$index]) - 32;
        $codes[] = $code;
        $checksum += $code * ($index + 1);
    }
    $codes[] = $checksum % 103;
    $codes[] = 106;
    $module = 1.5;
    $quiet = 10;
    $units = 0;
    foreach ($codes as $code) {
        foreach (str_split($patterns[$code]) as $width) {
            $units += (int)$width;
        }
    }
    $width = $quiet * 2 + $units * $module;
    $position = $quiet;
    $bars = '';
    foreach ($codes as $code) {
        $pattern = $patterns[$code];
        foreach (str_split($pattern) as $index => $widthUnits) {
            $barWidth = (int)$widthUnits * $module;
            if ($index % 2 === 0) {
                $bars .= '<rect x="' . $position . '" y="1" width="' . $barWidth . '" height="54"/>';
            }
            $position += $barWidth;
        }
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' 56" role="img" aria-label="Barcode Code 128 ' . h($value) . '" preserveAspectRatio="none"><rect width="100%" height="100%" fill="#fff"/><g fill="#111">' . $bars . '</g></svg>';
}

function shortText(string $text, int $width): string
{
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($text, 0, $width, '…', 'UTF-8');
    }
    return strlen($text) > $width ? substr($text, 0, $width - 3) . '...' : $text;
}

function code39Svg(string $value): ?string
{
    static $patterns = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn', 'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw',
        'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn',
        'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn',
        'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww',
        'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn',
        'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn', 'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw',
        'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '$' => 'nwnwnwnnn',
        '/' => 'nwnwnnnwn', '+' => 'nwnnnwnwn', '%' => 'nnnwnwnwn', '*' => 'nwnnwnwnn',
    ];
    $value = strtoupper($value);
    if ($value === '' || !isset($patterns['*']) || preg_match('/[^A-Z0-9 .\-$\/+%]/', $value)) {
        return null;
    }
    $encoded = '*' . $value . '*';
    $module = 1.0;
    $wide = 2.4;
    $gap = 1.0;
    $quiet = 10.0;
    $width = $quiet * 2;
    foreach (str_split($encoded) as $character) {
        foreach (str_split($patterns[$character]) as $element) {
            $width += $element === 'w' ? $wide : $module;
        }
        $width += $gap;
    }
    $x = $quiet;
    $bars = '';
    foreach (str_split($encoded) as $character) {
        foreach (str_split($patterns[$character]) as $index => $element) {
            $elementWidth = $element === 'w' ? $wide : $module;
            if ($index % 2 === 0) {
                $bars .= '<rect x="' . $x . '" y="1" width="' . $elementWidth . '" height="46"/>';
            }
            $x += $elementWidth;
        }
        $x += $gap;
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' 48" role="img" aria-label="Barcode Code 39 ' . h($value) . '" preserveAspectRatio="none"><rect width="100%" height="100%" fill="#fff"/><g fill="#111">' . $bars . '</g></svg>';
}

function firstColumn(string $table, array $choices): ?string
{
    $columns = tableColumns($table);
    foreach ($choices as $choice) {
        if (in_array($choice, $columns, true)) {
            return $choice;
        }
    }
    return null;
}

function executeStatement(string $sql, string $types = '', array $values = []): mysqli_stmt
{
    global $conn;
    $statement = mysqli_prepare($conn, $sql);
    if (!$statement) {
        throw new RuntimeException('Query tidak dapat disiapkan: ' . mysqli_error($conn));
    }
    if ($types !== '') {
        $references = [];
        foreach ($values as $index => &$value) {
            $references[$index] = &$value;
        }
        mysqli_stmt_bind_param($statement, $types, ...$references);
    }
    if (!mysqli_stmt_execute($statement)) {
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        throw new RuntimeException('Query gagal dijalankan: ' . $error);
    }
    return $statement;
}

function statementRows(mysqli_stmt $statement): array
{
    $result = mysqli_stmt_get_result($statement);
    if (!$result) {
        return [];
    }
    return mysqli_fetch_all($result, MYSQLI_ASSOC);
}

function statementRow(mysqli_stmt $statement): ?array
{
    $rows = statementRows($statement);
    return $rows[0] ?? null;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
        http_response_code(419);
        exit('Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.');
    }
}

function redirectTo(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function refreshSessionUser(): ?array
{
    $sessionUser = currentUser();
    if (!$sessionUser) {
        return null;
    }
    $idColumn = firstColumn('users', ['id_user', 'id']);
    $roleColumn = firstColumn('users', ['role', 'peran']);
    $statusColumn = firstColumn('users', ['status', 'aktif']);
    $nameColumn = firstColumn('users', ['nama_lengkap', 'nama', 'name']);
    $usernameColumn = firstColumn('users', ['username', 'email', 'no_telp']);
    if (!$idColumn || !$roleColumn) {
        throw new RuntimeException('Struktur tabel users belum mendukung validasi sesi.');
    }
    $select = ["`$roleColumn` AS role"];
    if ($statusColumn) {
        $select[] = "`$statusColumn` AS account_status";
    }
    if ($nameColumn) {
        $select[] = "`$nameColumn` AS nama_lengkap";
    }
    if ($usernameColumn) {
        $select[] = "`$usernameColumn` AS username";
    }
    $statement = executeStatement('SELECT ' . implode(', ', $select) . " FROM users WHERE `$idColumn` = ? LIMIT 1", 'i', [(int)($sessionUser['id_user'] ?? 0)]);
    $account = statementRow($statement);
    mysqli_stmt_close($statement);
    $active = !$statusColumn || in_array(strtolower((string)($account['account_status'] ?? '')), ['aktif', 'active', '1'], true);
    if (!$account || !$active) {
        unset($_SESSION['user']);
        return null;
    }
    unset($account['account_status']);
    $_SESSION['user'] = array_merge($sessionUser, $account);
    return $_SESSION['user'];
}

function writeActivity(string $activity, string $details = ''): void
{
    global $conn;
    $columns = tableColumns('log_aktivitas');
    $userColumn = firstColumn('log_aktivitas', ['id_user', 'user_id']);
    $activityColumn = firstColumn('log_aktivitas', ['aktivitas', 'activity', 'aksi']);
    $detailsColumn = firstColumn('log_aktivitas', ['keterangan', 'deskripsi', 'details']);
    if (!$activityColumn) {
        throw new RuntimeException('Kolom aktivitas tidak ditemukan pada tabel log_aktivitas.');
    }
    $fields = [];
    $values = [];
    $types = '';
    if ($userColumn && in_array($userColumn, $columns, true)) {
        $fields[] = $userColumn;
        $values[] = (int)(currentUser()['id_user'] ?? 0) ?: null;
        $types .= 'i';
    }
    $fields[] = $activityColumn;
    $values[] = $activity;
    $types .= 's';
    if ($detailsColumn) {
        $fields[] = $detailsColumn;
        $values[] = $details;
        $types .= 's';
    }
    $fieldSql = implode(', ', array_map(static fn($field) => "`$field`", $fields));
    $placeholders = implode(', ', array_fill(0, count($fields), '?'));
    $statement = executeStatement("INSERT INTO log_aktivitas ($fieldSql) VALUES ($placeholders)", $types, $values);
    mysqli_stmt_close($statement);
}

function formatReceiptCode(int $id): string
{
    return 'PMJ-' . str_pad((string)$id, 8, '0', STR_PAD_LEFT);
}

function receiptId(string $code): ?int
{
    $normalized = strtoupper(trim($code));
    if (preg_match('/^PMJ-?(\d{1,12})$/', $normalized, $matches)) {
        return (int)$matches[1];
    }
    if (ctype_digit($normalized)) {
        return (int)$normalized;
    }
    return null;
}
