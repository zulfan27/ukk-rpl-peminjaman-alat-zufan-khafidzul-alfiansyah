<?php
require_once __DIR__ . '/auth.php';
header('Content-Type: application/json; charset=utf-8');

if (!in_array(currentUser()['role'] ?? '', ['admin', 'petugas'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Akses cetak label tidak diizinkan.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => 'Metode permintaan tidak diizinkan.']);
    exit;
}
try {
    verifyCsrf();
    $rawUnits = json_decode((string)($_POST['units'] ?? ''), true);
    $format = trim((string)($_POST['format'] ?? ''));
    if (!is_array($rawUnits) || !$rawUnits || count($rawUnits) > 100) {
        throw new InvalidArgumentException('Pilih 1 sampai 100 jenis alat.');
    }
    if (strlen($format) > 100 || !preg_match('/\A(?=.*\{CODE\})(?=.*\{UNIT\})[A-Za-z0-9 ._\-\/{}]+\z/', $format)) {
        throw new InvalidArgumentException('Format harus berisi {CODE} dan {UNIT}; karakter yang diperbolehkan adalah huruf, angka, spasi, titik, garis bawah, garis miring, dan tanda hubung.');
    }

    $requested = [];
    foreach ($rawUnits as $entry) {
        if (!is_array($entry)) {
            throw new InvalidArgumentException('Pilihan jumlah label tidak valid.');
        }
        $id = filter_var($entry['id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($entry['quantity'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || $quantity === false || $quantity < 1 || $quantity > 100 || isset($requested[$id])) {
            throw new InvalidArgumentException('Jumlah salinan harus positif dan pilihan alat tidak boleh ganda.');
        }
        $requested[$id] = $quantity;
    }
    if (array_sum($requested) > 250) {
        throw new InvalidArgumentException('Total cetakan maksimal 250 label per proses.');
    }
    ksort($requested, SORT_NUMERIC);

    mysqli_begin_transaction($conn);
    $response = [];
    try {
        foreach ($requested as $id => $quantity) {
            $toolStatement = executeStatement(
                'SELECT id_alat, kode_alat, nama_alat, stok, foto_alat FROM alat WHERE id_alat = ? FOR UPDATE',
                'i',
                [(int)$id]
            );
            $tool = statementRow($toolStatement);
            mysqli_stmt_close($toolStatement);
            if (!$tool) {
                throw new InvalidArgumentException('Salah satu alat yang dipilih tidak lagi tersedia.');
            }

            $borrowedStatement = executeStatement(
                "SELECT COALESCE(SUM(jumlah), 0) AS borrowed FROM peminjaman WHERE id_alat = ? AND status = 'disetujui'",
                'i',
                [(int)$id]
            );
            $borrowed = (int)(statementRow($borrowedStatement)['borrowed'] ?? 0);
            mysqli_stmt_close($borrowedStatement);
            $totalAssets = (int)$tool['stok'] + $borrowed;

            $unitsStatement = executeStatement(
                'SELECT nomor_unit, id_unik, barcode_value FROM inventaris_unit WHERE id_alat = ? ORDER BY nomor_unit',
                'i',
                [(int)$id]
            );
            $units = statementRows($unitsStatement);
            mysqli_stmt_close($unitsStatement);
            if ($quantity > $totalAssets) {
                throw new InvalidArgumentException('Jumlah label ' . $tool['nama_alat'] . ' melebihi total unit aset (' . $totalAssets . ').');
            }

            $nextUnit = $units ? max(array_map(static fn($unit) => (int)$unit['nomor_unit'], $units)) + 1 : 1;
            while (count($units) < $quantity) {
                if ($nextUnit > $totalAssets) {
                    throw new InvalidArgumentException('Tidak ada nomor unit aset yang dapat dialokasikan untuk ' . $tool['nama_alat'] . '.');
                }
                $identifier = assetIdentifier($format, (string)$tool['kode_alat'], $nextUnit);
                $unitBarcode = unitBarcodeCode((int)$id, $nextUnit);
                $suffix = 1;
                while (true) {
                    $dupStmt = executeStatement('SELECT COUNT(*) AS total FROM inventaris_unit WHERE barcode_value = ?', 's', [$unitBarcode]);
                    $dupCount = (int)(statementRow($dupStmt)['total'] ?? 0);
                    mysqli_stmt_close($dupStmt);
                    if ($dupCount === 0) {
                        break;
                    }
                    $unitBarcode = unitBarcodeCode((int)$id, $nextUnit) . '-' . $suffix++;
                }
                if (strlen($identifier) > 160 || strlen($unitBarcode) > 160 || code128Svg($identifier) === null || code128Svg($unitBarcode) === null) {
                    throw new InvalidArgumentException('Format ID menghasilkan barcode yang terlalu panjang atau tidak dapat dipindai untuk ' . $tool['nama_alat'] . '.');
                }
                $insert = executeStatement(
                    'INSERT INTO inventaris_unit (id_alat, nomor_unit, id_unik, barcode_value) VALUES (?, ?, ?, ?)',
                    'iiss',
                    [(int)$id, $nextUnit, $identifier, $unitBarcode]
                );
                mysqli_stmt_close($insert);
                $units[] = [
                    'nomor_unit' => $nextUnit,
                    'id_unik' => $identifier,
                    'barcode_value' => $unitBarcode,
                ];
                $nextUnit++;
            }
            $response[] = [
                'id' => (int)$id,
                'name' => (string)$tool['nama_alat'],
                'code' => (string)$tool['kode_alat'],
                'category' => '',
                'photo' => (string)($tool['foto_alat'] ?? ''),
                'units' => array_slice($units, 0, $quantity),
            ];
        }
        writeActivity('Mencetak label inventaris', array_sum($requested) . ' identitas unit aset');
        mysqli_commit($conn);
    } catch (Throwable $exception) {
        mysqli_rollback($conn);
        throw $exception;
    }
    echo json_encode(['items' => $response], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    echo json_encode(['error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode(['error' => 'Identitas label tidak dapat disimpan: ' . $exception->getMessage()], JSON_UNESCAPED_UNICODE);
}
