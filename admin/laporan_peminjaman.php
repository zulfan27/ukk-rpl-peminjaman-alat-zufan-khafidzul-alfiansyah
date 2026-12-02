<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$fromDate = trim((string)($_GET['dari'] ?? ''));
$toDate = trim((string)($_GET['sampai'] ?? ''));
$export = trim((string)($_GET['export'] ?? ''));

$allowedStatuses = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = '';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $toDate = '';
}

$conditions = [];
$params = [];
$types = '';

if ($search !== '') {
    $parsedId = receiptId($search);
    if ($parsedId !== null) {
        $conditions[] = '(id_peminjaman = ? OR peminjam LIKE ? OR nama_alat LIKE ? OR nama_kategori LIKE ?)';
        $params[] = $parsedId;
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'isss';
    } else {
        $conditions[] = '(peminjam LIKE ? OR nama_alat LIKE ? OR nama_kategori LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'sss';
    }
}
if ($statusFilter !== '') {
    $conditions[] = 'status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}
if ($fromDate !== '') {
    $conditions[] = 'tgl_pinjam >= ?';
    $params[] = $fromDate;
    $types .= 's';
}
if ($toDate !== '') {
    $conditions[] = 'tgl_pinjam <= ?';
    $params[] = $toDate;
    $types .= 's';
}

$sql = 'SELECT id_peminjaman, peminjam, nama_alat, nama_kategori, jumlah, tgl_pinjam, tgl_kembali_rencana, tgl_kembali, COALESCE(denda, 0) AS denda, status FROM v_laporan_peminjaman';
if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY tgl_pinjam DESC, id_peminjaman DESC';

$statement = executeStatement($sql, $types, $params);
$rows = statementRows($statement);
mysqli_stmt_close($statement);

$totalTransactions = count($rows);
$totalUnits = 0;
$totalFine = 0.0;
$activeCount = 0;
$returnedCount = 0;
foreach ($rows as $row) {
    $totalUnits += (int)$row['jumlah'];
    $totalFine += (float)$row['denda'];
    if (in_array((string)$row['status'], ['menunggu', 'disetujui'], true)) {
        $activeCount++;
    } elseif ((string)$row['status'] === 'dikembalikan') {
        $returnedCount++;
    }
}

$filterSummaryParts = [];
if ($statusFilter !== '') {
    $filterSummaryParts[] = 'Status: ' . ucfirst($statusFilter);
}
if ($fromDate !== '' || $toDate !== '') {
    $filterSummaryParts[] = 'Periode: ' . ($fromDate ?: 'awal') . ' s.d. ' . ($toDate ?: 'sekarang');
}
if ($search !== '') {
    $filterSummaryParts[] = 'Kata kunci: ' . $search;
}
$filterSummary = $filterSummaryParts ? implode(' | ', $filterSummaryParts) : 'Semua riwayat peminjaman';

function xmlEsc(string $value): string
{
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function xlsxColName(int $index): string
{
    $name = '';
    while ($index >= 0) {
        $name = chr(65 + ($index % 26)) . $name;
        $index = intdiv($index, 26) - 1;
    }
    return $name;
}

function exportBorrowingReportXlsx(array $rows, string $filterSummary, int $totalUnits, float $totalFine): void
{
    if (!class_exists('ZipArchive')) {
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="laporan_riwayat_peminjaman_' . date('Y-m-d') . '.xls"');
        echo "\xEF\xBB\xBF<table border='1'><tr><th>No</th><th>No. Struk</th><th>Peminjam</th><th>Nama Alat</th><th>Kategori</th><th>Jumlah</th><th>Tgl Pinjam</th><th>Jatuh Tempo</th><th>Tgl Kembali</th><th>Denda</th><th>Status</th></tr>";
        foreach ($rows as $i => $r) {
            echo '<tr><td>' . ($i + 1) . '</td><td>' . h(formatReceiptCode((int)$r['id_peminjaman'])) . '</td><td>' . h($r['peminjam']) . '</td><td>' . h($r['nama_alat']) . '</td><td>' . h($r['nama_kategori']) . '</td><td>' . (int)$r['jumlah'] . '</td><td>' . h($r['tgl_pinjam']) . '</td><td>' . h($r['tgl_kembali_rencana']) . '</td><td>' . h($r['tgl_kembali'] ?: '-') . '</td><td>' . (float)$r['denda'] . '</td><td>' . h(ucfirst((string)$r['status'])) . '</td></tr>';
        }
        echo '</table>';
        exit;
    }

    $cellStr = static function (int $col, int $rowNum, string $val, int $style): string {
        $ref = xlsxColName($col) . $rowNum;
        return '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t>' . xmlEsc($val) . '</t></is></c>';
    };
    $cellNum = static function (int $col, int $rowNum, float|int $val, int $style): string {
        $ref = xlsxColName($col) . $rowNum;
        return '<c r="' . $ref . '" s="' . $style . '"><v>' . $val . '</v></c>';
    };

    $sheetRows = [];
    $sheetRows[] = '<row r="1" ht="24" customHeight="1">' . $cellStr(0, 1, 'LAPORAN RIWAYAT PEMINJAMAN ALAT LAB KOMPUTER', 1) . '</row>';
    $sheetRows[] = '<row r="2" ht="18" customHeight="1">' . $cellStr(0, 2, 'SMK PGRI 2 Ponorogo | Filter: ' . $filterSummary . ' | Dicetak: ' . date('d-m-Y H:i'), 0) . '</row>';
    $sheetRows[] = '<row r="3"></row>';

    $headers = ['No', 'No. Struk', 'Peminjam', 'Nama Alat', 'Kategori', 'Jumlah', 'Tgl Pinjam', 'Jatuh Tempo', 'Tgl Kembali', 'Denda (Rp)', 'Status'];
    $headerCells = '';
    foreach ($headers as $col => $title) {
        $headerCells .= $cellStr($col, 4, $title, 2);
    }
    $sheetRows[] = '<row r="4" ht="22" customHeight="1">' . $headerCells . '</row>';

    $rowNum = 5;
    foreach ($rows as $index => $row) {
        $cells = ''
            . $cellNum(0, $rowNum, $index + 1, 3)
            . $cellStr(1, $rowNum, formatReceiptCode((int)$row['id_peminjaman']), 3)
            . $cellStr(2, $rowNum, (string)$row['peminjam'], 3)
            . $cellStr(3, $rowNum, (string)$row['nama_alat'], 3)
            . $cellStr(4, $rowNum, (string)$row['nama_kategori'], 3)
            . $cellNum(5, $rowNum, (int)$row['jumlah'], 3)
            . $cellStr(6, $rowNum, (string)$row['tgl_pinjam'], 3)
            . $cellStr(7, $rowNum, (string)$row['tgl_kembali_rencana'], 3)
            . $cellStr(8, $rowNum, (string)($row['tgl_kembali'] ?: '-'), 3)
            . $cellNum(9, $rowNum, (float)$row['denda'], 4)
            . $cellStr(10, $rowNum, ucfirst((string)$row['status']), 3);
        $sheetRows[] = '<row r="' . $rowNum . '" ht="19" customHeight="1">' . $cells . '</row>';
        $rowNum++;
    }

    $totalCells = ''
        . $cellStr(0, $rowNum, '', 5)
        . $cellStr(1, $rowNum, 'TOTAL', 5)
        . $cellStr(2, $rowNum, count($rows) . ' transaksi', 5)
        . $cellStr(3, $rowNum, '', 5)
        . $cellStr(4, $rowNum, '', 5)
        . $cellNum(5, $rowNum, $totalUnits, 5)
        . $cellStr(6, $rowNum, '', 5)
        . $cellStr(7, $rowNum, '', 5)
        . $cellStr(8, $rowNum, '', 5)
        . $cellNum(9, $rowNum, $totalFine, 6)
        . $cellStr(10, $rowNum, '', 5);
    $sheetRows[] = '<row r="' . $rowNum . '" ht="21" customHeight="1">' . $totalCells . '</row>';

    $widths = [6, 16, 22, 22, 14, 10, 14, 14, 14, 16, 15];
    $colsXml = '<cols>';
    foreach ($widths as $idx => $w) {
        $c = $idx + 1;
        $colsXml .= '<col min="' . $c . '" max="' . $c . '" width="' . $w . '" customWidth="1"/>';
    }
    $colsXml .= '</cols>';

    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . $colsXml
        . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
        . '<mergeCells count="2"><mergeCell ref="A1:K1"/><mergeCell ref="A2:K2"/></mergeCells>'
        . '</worksheet>';

    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0"/></numFmts>'
        . '<fonts count="3">'
        . '<font><sz val="10"/><name val="Calibri"/><color rgb="FF172554"/></font>'
        . '<font><b/><sz val="13"/><name val="Calibri"/><color rgb="FF102A50"/></font>'
        . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
        . '</fonts>'
        . '<fills count="4">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF102A50"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="7">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        . '</cellXfs>'
        . '</styleSheet>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Laporan Peminjaman" sheetId="1" r:id="rId1"/></sheets>'
        . '</workbook>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Gagal membuat file Excel (.xlsx).');
    }
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rels);
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
    $zip->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="laporan_riwayat_peminjaman_' . date('Y-m-d') . '.xlsx"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}

function pdfTextEscape(string $text): string
{
    $converted = function_exists('iconv') ? @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) : $text;
    if ($converted === false) {
        $converted = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
    }
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
}

function pdfFit(string $text, int $maxChars): string
{
    $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($text, 'UTF-8') > $maxChars ? mb_substr($text, 0, max(1, $maxChars - 3), 'UTF-8') . '...' : $text;
    }
    return strlen($text) > $maxChars ? substr($text, 0, max(1, $maxChars - 3)) . '...' : $text;
}

function exportBorrowingReportPdf(array $rows, string $filterSummary, int $totalUnits, float $totalFine): void
{
    $pageWidth = 841.89;
    $pageHeight = 595.28;
    $margin = 30.0;
    $columns = [
        ['No', 28, 4, 'L'],
        ['No. Struk', 78, 14, 'L'],
        ['Peminjam', 105, 19, 'L'],
        ['Nama Alat', 115, 21, 'L'],
        ['Kategori', 70, 12, 'L'],
        ['Jml', 32, 5, 'C'],
        ['Tgl Pinjam', 68, 11, 'L'],
        ['Jatuh Tempo', 70, 11, 'L'],
        ['Tgl Kembali', 68, 11, 'L'],
        ['Denda', 74, 13, 'R'],
        ['Status', 81, 14, 'L'],
    ];

    $pagesData = [];
    $rowsPerPageFirst = 18;
    $rowsPerPageNext = 20;
    $totalRows = count($rows);

    if ($totalRows === 0) {
        $pagesData[] = [];
    } else {
        $offset = 0;
        $first = array_slice($rows, 0, $rowsPerPageFirst);
        $pagesData[] = $first;
        $offset += count($first);
        while ($offset < $totalRows) {
            $chunk = array_slice($rows, $offset, $rowsPerPageNext);
            $pagesData[] = $chunk;
            $offset += count($chunk);
        }
    }

    $pageCount = count($pagesData);
    $contentStreams = [];
    $runningNo = 1;

    foreach ($pagesData as $pageIndex => $pageRows) {
        $stream = [];
        $y = $pageHeight - $margin;

        // Top Banner
        $bannerH = 44.0;
        $stream[] = sprintf('0.063 0.165 0.314 rg %.2f %.2f %.2f %.2f re f', $margin, $y - $bannerH, $pageWidth - 2 * $margin, $bannerH);
        $stream[] = sprintf('BT /F2 14 Tf 1 1 1 rg %.2f %.2f Td (%s) Tj ET', $margin + 12, $y - 19, pdfTextEscape('LAPORAN RIWAYAT PEMINJAMAN ALAT LAB KOMPUTER'));
        $stream[] = sprintf('BT /F1 8.5 Tf 0.85 0.92 1 rg %.2f %.2f Td (%s) Tj ET', $margin + 12, $y - 34, pdfTextEscape('SMK PGRI 2 Ponorogo | Dicetak: ' . date('d-m-Y H:i') . ' | Filter: ' . pdfFit($filterSummary, 72)));
        $y -= ($bannerH + 10);

        if ($pageIndex === 0) {
            $summaryText = 'Total Transaksi: ' . count($rows) . '   |   Total Unit Dipinjam: ' . $totalUnits . '   |   Total Denda: Rp ' . number_format($totalFine, 0, ',', '.');
            $stream[] = sprintf('0.937 0.965 1 rg %.2f %.2f %.2f 20 re f', $margin, $y - 20, $pageWidth - 2 * $margin);
            $stream[] = sprintf('BT /F2 9 Tf 0.063 0.165 0.314 rg %.2f %.2f Td (%s) Tj ET', $margin + 8, $y - 13.5, pdfTextEscape($summaryText));
            $y -= 28;
        }

        // Table Header
        $headerH = 22.0;
        $x = $margin;
        $stream[] = sprintf('0.090 0.431 0.910 rg %.2f %.2f %.2f %.2f re f', $margin, $y - $headerH, $pageWidth - 2 * $margin, $headerH);
        foreach ($columns as [$label, $width]) {
            $stream[] = sprintf('BT /F2 8.5 Tf 1 1 1 rg %.2f %.2f Td (%s) Tj ET', $x + 4, $y - 14.5, pdfTextEscape($label));
            $x += $width;
        }
        $y -= $headerH;

        $rowH = 20.0;
        if (!$pageRows) {
            $stream[] = sprintf('0.98 0.98 0.99 rg %.2f %.2f %.2f 24 re f', $margin, $y - 24, $pageWidth - 2 * $margin);
            $stream[] = sprintf('0.80 0.84 0.90 RG 0.5 w %.2f %.2f %.2f 24 re S', $margin, $y - 24, $pageWidth - 2 * $margin);
            $stream[] = sprintf('BT /F1 9 Tf 0.35 0.40 0.48 rg %.2f %.2f Td (%s) Tj ET', $margin + 12, $y - 15.5, pdfTextEscape('Tidak ada riwayat peminjaman untuk filter yang dipilih.'));
            $y -= 24;
        } else {
            foreach ($pageRows as $rIdx => $r) {
                if ($rIdx % 2 === 1) {
                    $stream[] = sprintf('0.969 0.980 0.996 rg %.2f %.2f %.2f %.2f re f', $margin, $y - $rowH, $pageWidth - 2 * $margin, $rowH);
                }
                $stream[] = sprintf('0.83 0.87 0.92 RG 0.4 w %.2f %.2f %.2f %.2f re S', $margin, $y - $rowH, $pageWidth - 2 * $margin, $rowH);

                $vals = [
                    (string)$runningNo++,
                    formatReceiptCode((int)$r['id_peminjaman']),
                    (string)$r['peminjam'],
                    (string)$r['nama_alat'],
                    (string)$r['nama_kategori'],
                    (string)(int)$r['jumlah'],
                    (string)$r['tgl_pinjam'],
                    (string)$r['tgl_kembali_rencana'],
                    (string)($r['tgl_kembali'] ?: '-'),
                    'Rp ' . number_format((float)$r['denda'], 0, ',', '.'),
                    ucfirst((string)$r['status']),
                ];

                $x = $margin;
                foreach ($columns as $cIdx => [, $width, $maxChars]) {
                    $cellText = pdfFit($vals[$cIdx], $maxChars);
                    $stream[] = sprintf('BT /F1 8 Tf 0.09 0.14 0.25 rg %.2f %.2f Td (%s) Tj ET', $x + 4, $y - 13, pdfTextEscape($cellText));
                    $x += $width;
                }
                $y -= $rowH;
            }
        }

        // Total row on last page
        if ($pageIndex === $pageCount - 1 && $rows) {
            $stream[] = sprintf('0.886 0.910 0.941 rg %.2f %.2f %.2f %.2f re f', $margin, $y - $rowH, $pageWidth - 2 * $margin, $rowH);
            $stream[] = sprintf('0.70 0.76 0.84 RG 0.6 w %.2f %.2f %.2f %.2f re S', $margin, $y - $rowH, $pageWidth - 2 * $margin, $rowH);
            $stream[] = sprintf('BT /F2 8.5 Tf 0.063 0.165 0.314 rg %.2f %.2f Td (%s) Tj ET', $margin + 32, $y - 13, pdfTextEscape('TOTAL (' . count($rows) . ' transaksi)'));
            $jmlX = $margin + 28 + 78 + 105 + 115 + 70;
            $stream[] = sprintf('BT /F2 8.5 Tf 0.063 0.165 0.314 rg %.2f %.2f Td (%s) Tj ET', $jmlX + 4, $y - 13, pdfTextEscape((string)$totalUnits));
            $dendaX = $jmlX + 32 + 68 + 70 + 68;
            $stream[] = sprintf('BT /F2 8.5 Tf 0.063 0.165 0.314 rg %.2f %.2f Td (%s) Tj ET', $dendaX + 4, $y - 13, pdfTextEscape('Rp ' . number_format($totalFine, 0, ',', '.')));
        }

        // Page Footer
        $stream[] = sprintf('BT /F1 8 Tf 0.45 0.50 0.58 rg %.2f 18 Td (%s) Tj ET', $margin, pdfTextEscape('Inventaris Lab Komputer - Laporan Riwayat Peminjaman'));
        $stream[] = sprintf('BT /F1 8 Tf 0.45 0.50 0.58 rg %.2f 18 Td (%s) Tj ET', $pageWidth - $margin - 62, pdfTextEscape('Halaman ' . ($pageIndex + 1) . ' / ' . $pageCount));

        $contentStreams[] = implode("\n", $stream);
    }

    // Build minimal PDF objects
    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

    $pageObjIds = [];
    $nextId = 5;
    foreach ($contentStreams as $content) {
        $contentId = $nextId++;
        $pageId = $nextId++;
        $objects[$contentId] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        $objects[$pageId] = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
            $pageWidth,
            $pageHeight,
            $contentId
        );
        $pageObjIds[] = $pageId;
    }

    $kids = implode(' ', array_map(static fn(int $id): string => $id . ' 0 R', $pageObjIds));
    $objects[2] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . count($pageObjIds) . ' >>';
    ksort($objects, SORT_NUMERIC);

    $pdf = "%PDF-1.4\n";
    $offsets = [0 => 0];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $maxObj = max(array_keys($objects));
    $pdf .= "xref\n0 " . ($maxObj + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= $maxObj; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
    }
    $pdf .= "trailer\n<< /Size " . ($maxObj + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefPos . "\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="laporan_riwayat_peminjaman_' . date('Y-m-d') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

if ($export === 'excel') {
    writeActivity('Mengunduh laporan peminjaman Excel', $filterSummary);
    exportBorrowingReportXlsx($rows, $filterSummary, $totalUnits, $totalFine);
}
if ($export === 'pdf') {
    writeActivity('Mengunduh laporan peminjaman PDF', $filterSummary);
    exportBorrowingReportPdf($rows, $filterSummary, $totalUnits, $totalFine);
}

$exportQuery = array_filter([
    'q' => $search,
    'status' => $statusFilter,
    'dari' => $fromDate,
    'sampai' => $toDate,
], static fn($v) => $v !== '');
$excelUrl = 'laporan_peminjaman.php?' . http_build_query(array_merge($exportQuery, ['export' => 'excel']));
$pdfUrl = 'laporan_peminjaman.php?' . http_build_query(array_merge($exportQuery, ['export' => 'pdf']));

pageHeader('Laporan Riwayat Peminjaman', 'laporan_peminjaman');
showMessage();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <p class="text-muted mb-0">Filter riwayat peminjaman dan unduh laporan dalam format <strong>PDF</strong> atau <strong>Excel (.xlsx)</strong>.</p>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= h($pdfUrl) ?>" class="btn btn-danger"><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF</a>
        <a href="<?= h($excelUrl) ?>" class="btn btn-success"><i class="bi bi-file-earmark-excel me-1"></i>Download Excel (.xlsx)</a>
        <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
    </div>
</div>

<form class="card card-body border-0 shadow-sm mb-3 no-print" method="get">
    <div class="row g-2">
        <div class="col-lg-4">
            <label class="form-label small fw-semibold mb-1" for="q">Pencarian</label>
            <input id="q" class="form-control" name="q" value="<?= h($search) ?>" placeholder="No. struk, nama peminjam, alat, atau kategori">
        </div>
        <div class="col-md-4 col-lg-2">
            <label class="form-label small fw-semibold mb-1" for="status">Status</label>
            <select id="status" class="form-select" name="status">
                <option value="">Semua status</option>
                <?php foreach ($allowedStatuses as $statusOption): ?>
                    <option value="<?= h($statusOption) ?>" <?= $statusFilter === $statusOption ? 'selected' : '' ?>><?= h(ucfirst($statusOption)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4 col-lg-2">
            <label class="form-label small fw-semibold mb-1" for="dari">Dari tanggal pinjam</label>
            <input id="dari" class="form-control" type="date" name="dari" value="<?= h($fromDate) ?>">
        </div>
        <div class="col-md-4 col-lg-2">
            <label class="form-label small fw-semibold mb-1" for="sampai">Sampai tanggal</label>
            <input id="sampai" class="form-control" type="date" name="sampai" value="<?= h($toDate) ?>">
        </div>
        <div class="col-lg-2 d-flex align-items-end gap-2">
            <button class="btn btn-primary flex-grow-1"><i class="bi bi-search me-1"></i>Filter</button>
            <?php if ($exportQuery): ?>
                <a href="laporan_peminjaman.php" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="row g-3 mb-4">
    <?php foreach ([
        ['Total transaksi', $totalTransactions, 'receipt', 'primary'],
        ['Total unit dipinjam', $totalUnits, 'boxes', 'info'],
        ['Menunggu / aktif', $activeCount, 'hourglass-split', 'warning'],
        ['Dikembalikan / denda', $returnedCount . ' / Rp ' . number_format($totalFine, 0, ',', '.'), 'cash-coin', 'success'],
    ] as [$label, $value, $icon, $color]): ?>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small"><?= h($label) ?></div>
                        <div class="fs-4 fw-bold"><?= h($value) ?></div>
                    </div>
                    <i class="bi bi-<?= h($icon) ?> fs-2 text-<?= h($color) ?>"></i>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h6 fw-bold mb-0"><i class="bi bi-journal-text me-2 text-primary"></i>Laporan Riwayat Peminjaman Alat Lab</h2>
            <div class="small text-muted"><?= h($filterSummary) ?></div>
        </div>
        <span class="badge text-bg-light border"><?= $totalTransactions ?> data</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>No</th>
                    <th>No. Struk</th>
                    <th>Peminjam</th>
                    <th>Nama Alat</th>
                    <th>Kategori</th>
                    <th>Jumlah</th>
                    <th>Tgl Pinjam</th>
                    <th>Jatuh Tempo</th>
                    <th>Tgl Kembali</th>
                    <th>Denda</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $index => $row): ?>
                    <?php
                    $status = (string)$row['status'];
                    $badge = $status === 'dikembalikan' ? 'success' : ($status === 'ditolak' ? 'danger' : ($status === 'menunggu' ? 'warning' : 'primary'));
                    ?>
                    <tr>
                        <td><?= $index + 1 ?></td>
                        <td><a class="fw-semibold text-decoration-none" href="peminjaman.php?struk=<?= h(formatReceiptCode((int)$row['id_peminjaman'])) ?>"><?= h(formatReceiptCode((int)$row['id_peminjaman'])) ?></a></td>
                        <td class="fw-semibold"><?= h($row['peminjam']) ?></td>
                        <td><?= h($row['nama_alat']) ?></td>
                        <td><span class="badge text-bg-light border"><?= h($row['nama_kategori']) ?></span></td>
                        <td><?= (int)$row['jumlah'] ?></td>
                        <td><?= h($row['tgl_pinjam']) ?></td>
                        <td><?= h($row['tgl_kembali_rencana']) ?></td>
                        <td><?= h($row['tgl_kembali'] ?: '—') ?></td>
                        <td><?= (float)$row['denda'] > 0 ? 'Rp ' . number_format((float)$row['denda'], 0, ',', '.') : 'Rp 0' ?></td>
                        <td><span class="badge text-bg-<?= h($badge) ?>"><?= h(ucfirst($status)) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="11" class="text-center text-muted py-4">Tidak ada data peminjaman yang cocok dengan filter.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
            <?php if ($rows): ?>
                <tfoot class="table-light">
                    <tr>
                        <th colspan="5" class="text-end">Total</th>
                        <th><?= $totalUnits ?></th>
                        <th colspan="3"></th>
                        <th colspan="2">Rp <?= number_format($totalFine, 0, ',', '.') ?></th>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php pageFooter(); ?>
