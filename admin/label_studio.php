<?php

function loadLabelToolsData(): array
{
    global $conn;
    $idColumn = firstColumn('alat', ['id_alat', 'id']);
    $nameColumn = firstColumn('alat', ['nama_alat', 'nama', 'name']);
    $stockColumn = firstColumn('alat', ['stok', 'stock', 'jumlah']);
    $conditionColumn = firstColumn('alat', ['kondisi', 'condition']);
    $codeColumn = firstColumn('alat', ['kode_alat', 'kode', 'code']);
    $barcodeColumn = firstColumn('alat', ['barcode']);
    $categoryIdColumn = firstColumn('alat', ['id_kategori', 'kategori_id']);
    $photoColumn = firstColumn('alat', ['foto_alat']);
    if (!$idColumn || !$nameColumn || !$stockColumn || !$categoryIdColumn || !$codeColumn) {
        throw new RuntimeException('Struktur tabel alat belum mendukung cetak label inventaris.');
    }

    $borrowedColumn = firstColumn('peminjaman', ['jumlah', 'quantity']);
    $loanToolColumn = firstColumn('peminjaman', ['id_alat', 'alat_id']);
    $loanStatusColumn = firstColumn('peminjaman', ['status', 'status_peminjaman']);
    $capacityByTool = [];
    if ($borrowedColumn && $loanToolColumn && $loanStatusColumn) {
        $borrowedStatement = mysqli_query(
            $conn,
            "SELECT `$loanToolColumn` AS id_alat, COALESCE(SUM(CASE WHEN LOWER(`$loanStatusColumn`) IN ('disetujui', 'dipinjam', 'aktif', 'borrowed') THEN `$borrowedColumn` ELSE 0 END), 0) AS borrowed FROM peminjaman GROUP BY `$loanToolColumn`"
        );
        if (!$borrowedStatement) {
            throw new RuntimeException('Tidak dapat menghitung unit alat yang sedang dipinjam: ' . mysqli_error($conn));
        }
        while ($row = mysqli_fetch_assoc($borrowedStatement)) {
            $capacityByTool[(int)$row['id_alat']] = (int)$row['borrowed'];
        }
    }

    $conditionColumnCheck = mysqli_query($conn, "SHOW COLUMNS FROM inventaris_unit LIKE 'kondisi'");
    $hasUnitCondition = $conditionColumnCheck && mysqli_num_rows($conditionColumnCheck) > 0;
    $unitConditionSelect = $hasUnitCondition ? 'u.kondisi' : "'baik' AS kondisi";
    $statusColumnCheck = mysqli_query($conn, "SHOW COLUMNS FROM inventaris_unit LIKE 'status'");
    $hasUnitStatus = $statusColumnCheck && mysqli_num_rows($statusColumnCheck) > 0;
    $loanColumnCheck = mysqli_query($conn, "SHOW COLUMNS FROM inventaris_unit LIKE 'id_peminjaman'");
    $hasUnitLoan = $loanColumnCheck && mysqli_num_rows($loanColumnCheck) > 0;
    $unitStatusSelect = $hasUnitStatus ? "COALESCE(u.status, 'tersedia') AS status" : "'tersedia' AS status";
    $unitLoanSelect = $hasUnitLoan ? 'u.id_peminjaman' : 'NULL AS id_peminjaman';
    $unitStatement = mysqli_query(
        $conn,
        'SELECT u.id_unit, u.id_alat, u.nomor_unit, u.id_unik, u.barcode_value, u.created_at, ' . $unitConditionSelect .
        ', ' . $unitStatusSelect . ', ' . $unitLoanSelect .
        ', a.`' . $nameColumn . '` AS nama_alat, a.`' . $codeColumn . '` AS kode_alat FROM inventaris_unit u INNER JOIN alat a ON u.id_alat = a.`' . $idColumn . '` ORDER BY a.`' . $nameColumn . '`, u.nomor_unit'
    );
    if (!$unitStatement) {
        throw new RuntimeException('Tabel inventaris_unit belum tersedia. Jalankan database/inventaris_unit_migration.sql terlebih dahulu: ' . mysqli_error($conn));
    }
    $unitsByTool = [];
    $allUnits = [];
    while ($row = mysqli_fetch_assoc($unitStatement)) {
        $allUnits[] = $row;
        $unitsByTool[(int)$row['id_alat']][] = [
            'id_unit' => (int)$row['id_unit'],
            'number' => (int)$row['nomor_unit'],
            'id' => (string)$row['id_unik'],
            'barcode' => (string)$row['barcode_value'],
            'created_at' => (string)$row['created_at'],
            'condition' => (string)($row['kondisi'] ?? 'baik'),
            'status' => (string)($row['status'] ?? 'tersedia'),
            'loan_id' => $row['id_peminjaman'] !== null ? (int)$row['id_peminjaman'] : null,
        ];
    }

    $catalogForLabels = equipmentCatalog();
    $labelTools = [];
    foreach ($catalogForLabels as $tool) {
        $id = (int)$tool[$idColumn];
        $savedUnits = $unitsByTool[$id] ?? [];
        $borrowedCount = (int)($capacityByTool[$id] ?? 0);
        $explicitBorrowed = 0;
        foreach ($savedUnits as $su) {
            if (($su['status'] ?? 'tersedia') === 'dipinjam' || ($su['loan_id'] ?? null) !== null) {
                $explicitBorrowed++;
            }
        }
        $remainingToMark = max(0, $borrowedCount - $explicitBorrowed);
        foreach ($savedUnits as $idx => $su) {
            if ($remainingToMark <= 0) {
                break;
            }
            if (($su['status'] ?? 'tersedia') !== 'dipinjam' && ($su['loan_id'] ?? null) === null) {
                $savedUnits[$idx]['status'] = 'dipinjam';
                $remainingToMark--;
            }
        }
        $capacity = (int)$tool[$stockColumn] + $borrowedCount;
        $capacity = max($capacity, count($savedUnits));
        $labelTools[] = [
            'id' => $id,
            'name' => (string)$tool[$nameColumn],
            'code' => (string)$tool[$codeColumn],
            'tool_barcode' => (string)(($barcodeColumn && !empty($tool[$barcodeColumn])) ? $tool[$barcodeColumn] : $tool[$codeColumn]),
            'category' => (string)$tool['nama_kategori'],
            'stock' => (int)$tool[$stockColumn],
            'borrowed' => $borrowedCount,
            'condition' => (string)($tool[$conditionColumn] ?? 'baik'),
            'photo' => (string)($tool[$photoColumn] ?? ''),
            'capacity' => $capacity,
            'units' => $savedUnits,
        ];
    }

    return [
        'tools' => $labelTools,
        'units' => $allUnits,
    ];
}

function renderLabelStudioBody(array $labelTools): void
{
    $totalUnitCapacity = array_sum(array_map(static fn(array $tool): int => (int)$tool['capacity'], $labelTools));
    $swatches = [
        ['#176ee8', 'Biru Utama'],
        ['#102a50', 'Biru Tua'],
        ['#0284c7', 'Biru Cerah'],
        ['#198754', 'Hijau'],
        ['#dc3545', 'Merah'],
    ];
    ?>
    <div class="row g-4 label-controls">
        <section class="col-lg-7">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h3 class="h6 fw-bold text-uppercase mb-1">Pilih Alat &amp; Jumlah Salinan Stiker</h3>
                    <div class="small text-muted">Jumlah tidak boleh melampaui unit aset yang tercatat.</div>
                </div>
                <div class="btn-group btn-group-sm">
                    <button type="button" id="selectAllUnits" class="btn btn-outline-primary">Pilih Semua</button>
                    <button type="button" id="selectAllStockUnits" class="btn btn-outline-primary" title="Pilih seluruh unit stok semua alat">Semua Unit (<?= (int)$totalUnitCapacity ?>)</button>
                    <button type="button" id="clearAllUnits" class="btn btn-outline-secondary">Batalkan</button>
                </div>
            </div>
            <div class="row g-2" id="assetUnitOptions">
                <?php foreach ($labelTools as $tool): ?>
                    <?php $registered = count($tool['units']); ?>
                    <div class="col-md-6">
                        <label class="asset-option border rounded-3 p-2 h-100 d-flex gap-2 align-items-center">
                            <input class="form-check-input mt-0 asset-select" type="checkbox" value="<?= (int)$tool['id'] ?>" aria-label="Pilih <?= h($tool['name']) ?>" <?= $tool['capacity'] > 0 ? '' : 'disabled' ?>>
                            <span class="flex-grow-1 overflow-hidden">
                                <strong class="d-block text-truncate"><?= h($tool['name']) ?></strong>
                                <small class="text-muted d-block text-truncate"><?= h($tool['code']) ?> · <?= $registered ?>/<?= (int)$tool['capacity'] ?> unit</small>
                            </span>
                            <input class="form-control form-control-sm asset-quantity text-center" type="number" min="1" max="<?= (int)$tool['capacity'] ?>" value="<?= $tool['capacity'] > 0 ? ($registered > 0 ? $registered : 1) : 0 ?>" data-id="<?= (int)$tool['id'] ?>" style="width:66px" aria-label="Jumlah label <?= h($tool['name']) ?>" <?= $tool['capacity'] > 0 ? '' : 'disabled' ?>>
                        </label>
                    </div>
                <?php endforeach; ?>
                <?php if (!$labelTools): ?>
                    <div class="col-12"><div class="alert alert-light border mb-0 text-muted">Belum ada data alat pada inventaris.</div></div>
                <?php endif; ?>
            </div>
        </section>
        <section class="col-lg-5">
            <h3 class="h6 fw-bold mb-2">Pengaturan Label</h3>
            <label class="form-label small fw-semibold mb-1 d-block">Jenis Barcode yang Dicetak</label>
            <div class="btn-group btn-group-sm w-100 mb-3" role="group" aria-label="Jenis barcode label">
                <input type="radio" class="btn-check label-mode-radio" name="labelMode" id="modeBoth" value="both" checked>
                <label class="btn btn-outline-primary" for="modeBoth">2 Barcode (Alat + Unit)</label>
                <input type="radio" class="btn-check label-mode-radio" name="labelMode" id="modeTool" value="tool">
                <label class="btn btn-outline-primary" for="modeTool">Barcode Alat</label>
                <input type="radio" class="btn-check label-mode-radio" name="labelMode" id="modeUnit" value="unit">
                <label class="btn btn-outline-primary" for="modeUnit">Barcode Unit</label>
            </div>
            <label class="form-label small mb-1" for="assetIdFormat">Format ID Unik (Barcode Unit)</label>
            <input id="assetIdFormat" class="form-control form-control-sm mb-1" maxlength="100" value="SMKPKP01/{YEAR}/{CODE}/{UNIT}">
            <div class="form-text mb-2">Token: <code>{CODE}</code>, <code>{YEAR}</code>, <code>{UNIT}</code>.</div>
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" id="autoUnitNumber" checked>
                <label class="form-check-label small" for="autoUnitNumber">Generate Nomor Urut Unit Otomatis (01, 02...)</label>
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="showVisualBarcode" checked>
                <label class="form-check-label small" for="showVisualBarcode">Tampilkan Visual Batang Barcode (Code-128)</label>
            </div>
            <div class="mb-3">
                <label class="form-label small mb-1 d-block" for="assetLogoColor">Warna Panel Logo:</label>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <?php foreach ($swatches as [$hex, $swatchName]): ?>
                        <button type="button" class="logo-color-swatch <?= $hex === '#176ee8' ? 'active' : '' ?>" data-color="<?= h($hex) ?>" style="background:<?= h($hex) ?>" title="<?= h($swatchName) ?>" aria-label="<?= h($swatchName) ?>"></button>
                    <?php endforeach; ?>
                    <input id="assetLogoColor" class="form-control form-control-color form-control-sm" type="color" value="#176ee8" title="Pilih warna panel logo kustom">
                </div>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-4"><label class="form-label small mb-1" for="assetLabelWidth">Lebar (mm)</label><input id="assetLabelWidth" class="form-control form-control-sm" type="number" min="85" max="95" value="92"></div>
                <div class="col-4"><label class="form-label small mb-1" for="assetLabelHeight">Tinggi (mm)</label><input id="assetLabelHeight" class="form-control form-control-sm" type="number" min="35" max="46" value="42"></div>
                <div class="col-4"><label class="form-label small mb-1" for="assetLabelGap">Jarak (mm)</label><input id="assetLabelGap" class="form-control form-control-sm" type="number" min="1" max="8" value="4"></div>
            </div>
            <div class="alert alert-primary bg-primary-subtle border-primary-subtle text-primary-emphasis small mb-0">
                <i class="bi bi-shield-check me-1"></i>Setiap nomor unit dan barcode disimpan permanen dengan indeks unik di database.
            </div>
            <div id="labelStatus" class="small mt-2" role="status" aria-live="polite"></div>
        </section>
    </div>
    <hr class="my-4 label-controls">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 label-controls">
        <div>
            <h3 class="h6 fw-bold mb-1">Live Preview Stiker Aset <span id="labelSummary" class="fw-normal text-muted">(0 label · Grid A4 2 Kolom)</span></h3>
        </div>
        <div class="d-flex gap-2">
            <button type="button" id="previewPrint" class="btn btn-outline-primary"><i class="bi bi-eye me-1"></i>Preview Cetak</button>
            <button type="button" id="printAssetLabels" class="btn btn-primary"><i class="bi bi-printer me-1"></i><span id="printButtonText">Print Label Aset</span></button>
        </div>
    </div>
    <div id="assetLabelSheet" class="asset-label-sheet" aria-live="polite"></div>
    <?php
}

function renderLabelStudioStylesAndScript(array $labelTools, array $requestedLabelIds, int $requestedLabelQuantity, bool $isModal = false, bool $selectAllByDefault = false, string $requestedMode = ''): void
{
    $settingsJson = json_encode($labelTools, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ?>
    <style>
    .asset-option { background:#fff; cursor:pointer; transition:border-color .15s,background .15s,box-shadow .15s; }
    .asset-option:hover { border-color:#93c5fd!important; }
    .asset-option:has(.asset-select:checked) { border-color:#176ee8!important; background:#eff6ff; box-shadow:0 0 0 1px rgba(23,110,232,.2); }
    .logo-color-swatch { width:24px; height:24px; border-radius:50%; border:2px solid #fff; box-shadow:0 0 0 1px #cbd5e1; cursor:pointer; padding:0; transition:transform .15s,box-shadow .15s; }
    .logo-color-swatch:hover { transform:scale(1.1); }
    .logo-color-swatch.active { box-shadow:0 0 0 2px #102a50; transform:scale(1.1); }
    .asset-label-sheet { --sticker-width:92mm; --sticker-height:42mm; --sticker-gap:4mm; display:grid; grid-template-columns:repeat(2,minmax(0,var(--sticker-width))); justify-content:center; gap:var(--sticker-gap); background:#eef4ff; border-radius:.75rem; padding:8mm; min-height:48mm; }
    .asset-sticker { box-sizing:border-box; width:var(--sticker-width); height:var(--sticker-height); display:grid; grid-template-columns:22mm 1fr; grid-template-rows:10mm 1fr; overflow:hidden; border:.35mm solid #176ee8; border-radius:1.6mm; color:#102a50; background:#fff; break-inside:avoid; page-break-inside:avoid; box-shadow:0 2px 6px rgba(16,42,80,.08); }
    .asset-sticker.sticker-tool { border-color:#102a50; }
    .asset-sticker-logo { grid-row:1/3; display:flex; align-items:center; justify-content:center; padding:2mm; background:var(--logo-color,#176ee8); color:#fff; border-right:.3mm solid #102a50; }
    .asset-sticker-logo-badge { width:17mm; height:17mm; display:flex; align-items:center; justify-content:center; background:#fff; border-radius:2.2mm; padding:1.2mm; box-shadow:0 .4mm 1mm rgba(16,42,80,.25); }
    .asset-sticker-logo-badge img { width:100%; height:100%; object-fit:contain; }
    .asset-sticker-title { display:flex; align-items:center; justify-content:space-between; gap:1.5mm; padding:1mm 3mm; overflow:hidden; background:#102a50; color:#fff; font-size:3.2mm; line-height:1.1; font-weight:800; letter-spacing:.03em; text-transform:uppercase; }
    .asset-sticker-title-name { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .asset-sticker-kind { flex:0 0 auto; padding:.4mm 1.5mm; border-radius:.8mm; background:rgba(255,255,255,.18); color:#e0f2fe; font-size:1.95mm; font-weight:700; letter-spacing:.04em; white-space:nowrap; }
    .asset-sticker.sticker-tool .asset-sticker-kind { background:#176ee8; color:#fff; }
    .asset-sticker-identity { display:grid; grid-template-columns:minmax(0,1fr) auto; align-items:center; gap:2mm; padding:1.5mm 2.5mm; overflow:hidden; background:#fff; }
    .asset-sticker-meta { min-width:0; display:flex; flex-direction:column; justify-content:center; gap:.8mm; }
    .asset-sticker-id { overflow:hidden; color:#102a50; font-family:Arial,sans-serif; font-size:2.45mm; line-height:1.15; font-weight:700; white-space:nowrap; text-overflow:ellipsis; }
    .asset-sticker-human { color:#475569; font-family:Consolas,monospace; font-size:2mm; line-height:1.1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .asset-sticker-barcode { width:28mm; height:15mm; display:flex; align-items:center; justify-content:flex-end; }
    .asset-sticker-barcode svg { width:100%; height:100%; }
    .asset-sticker-identity.no-barcode { grid-template-columns:1fr; }
    .asset-sticker-identity.no-barcode .asset-sticker-barcode { display:none; }
    @media (max-width: 991.98px) {
        .asset-label-sheet { grid-template-columns:1fr; justify-items:center; overflow-x:auto; }
    }
    @media screen and (max-width: 767.98px) {
        .asset-label-sheet { padding:10px; gap:10px; }
        .asset-sticker { width:100%; max-width:340px; height:auto; min-height:126px; grid-template-columns:72px 1fr; grid-template-rows:34px 1fr; border-width:1.5px; border-radius:6px; }
        .asset-sticker-logo { padding:6px; border-right-width:1px; }
        .asset-sticker-logo-badge { width:54px; height:54px; padding:4px; border-radius:8px; }
        .asset-sticker-title { padding:4px 8px; font-size:11px; }
        .asset-sticker-kind { font-size:8px; padding:2px 5px; border-radius:3px; }
        .asset-sticker-identity { grid-template-columns:1fr; gap:6px; padding:6px 8px; }
        .asset-sticker-meta { gap:2px; }
        .asset-sticker-id { font-size:11px; white-space:normal; word-break:break-all; }
        .asset-sticker-human { font-size:10px; }
        .asset-sticker-barcode { width:100%; max-width:190px; height:38px; justify-content:flex-start; }
    }
    @media print {
        @page { size:A4 portrait; margin:8mm; }
        html,body { width:194mm!important; margin:0!important; padding:0!important; background:#fff!important; }
        <?php if ($isModal): ?>
        body * { visibility:hidden!important; }
        #assetLabelModal,#assetLabelModal * { visibility:visible!important; }
        body > .modal-backdrop { display:none!important; }
        #assetLabelModal { display:block!important; position:static!important; width:194mm!important; height:auto!important; max-height:none!important; overflow:visible!important; padding:0!important; background:transparent!important; }
        #assetLabelModal .modal-dialog { width:194mm!important; max-width:194mm!important; margin:0!important; transform:none!important; }
        #assetLabelModal .modal-content,#assetLabelModal .modal-body { display:block!important; width:194mm!important; padding:0!important; border:0!important; border-radius:0!important; box-shadow:none!important; }
        #assetLabelModal .modal-header,#assetLabelModal .label-controls { display:none!important; }
        <?php else: ?>
        .label-controls, .no-print, .card-header { display:none!important; }
        .card { border:0!important; box-shadow:none!important; background:transparent!important; }
        .card-body { padding:0!important; }
        <?php endif; ?>
        #assetLabelSheet { width:194mm!important; min-height:0!important; padding:0!important; margin:0!important; background:#fff!important; grid-template-columns:repeat(2,var(--sticker-width))!important; justify-content:center!important; gap:var(--sticker-gap)!important; border-radius:0!important; }
        .asset-sticker { width:var(--sticker-width)!important; height:var(--sticker-height)!important; border-radius:0!important; box-shadow:none!important; print-color-adjust:exact!important; -webkit-print-color-adjust:exact!important; }
    }
    </style>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const tools = <?= $settingsJson ?: '[]' ?>;
        const byId = new Map(tools.map(function (tool) { return [String(tool.id), tool]; }));
        const isModalMode = <?= $isModal ? 'true' : 'false' ?>;
        const selectAllByDefault = <?= $selectAllByDefault ? 'true' : 'false' ?>;
        const modalElement = document.getElementById('assetLabelModal');
        const modal = modalElement ? new bootstrap.Modal(modalElement) : null;
        const sheet = document.getElementById('assetLabelSheet');
        const summary = document.getElementById('labelSummary');
        const status = document.getElementById('labelStatus');
        const formatInput = document.getElementById('assetIdFormat');
        const modeRadios = Array.from(document.querySelectorAll('.label-mode-radio'));
        const requestedMode = <?= json_encode($requestedMode) ?>;
        const autoUnitCheckbox = document.getElementById('autoUnitNumber');
        const showBarcodeCheckbox = document.getElementById('showVisualBarcode');
        const colorInput = document.getElementById('assetLogoColor');
        const swatches = Array.from(document.querySelectorAll('.logo-color-swatch'));
        const widthInput = document.getElementById('assetLabelWidth');
        const heightInput = document.getElementById('assetLabelHeight');
        const gapInput = document.getElementById('assetLabelGap');
        const printButton = document.getElementById('printAssetLabels');
        const printButtonText = document.getElementById('printButtonText');
        const inputs = Array.from(document.querySelectorAll('.asset-quantity'));
        const checks = Array.from(document.querySelectorAll('.asset-select'));
        const initiallySelected = <?= json_encode($requestedLabelIds) ?>;
        const initialQuantity = <?= (int)$requestedLabelQuantity ?>;
        const patternText = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112';
        const patterns = patternText.split(' ');
        const storageKey = 'asset-label-settings-v2';
        const savedSettings = JSON.parse(localStorage.getItem(storageKey) || '{}');
        if (typeof savedSettings.format === 'string') formatInput.value = savedSettings.format;
        if (/^#[0-9a-f]{6}$/i.test(savedSettings.color || '')) colorInput.value = savedSettings.color;
        if (typeof savedSettings.autoUnit === 'boolean') autoUnitCheckbox.checked = savedSettings.autoUnit;
        if (typeof savedSettings.showBarcode === 'boolean') showBarcodeCheckbox.checked = savedSettings.showBarcode;
        if (['both', 'tool', 'unit'].includes(requestedMode)) {
            modeRadios.forEach(function (radio) { radio.checked = radio.value === requestedMode; });
        } else if (['both', 'tool', 'unit'].includes(savedSettings.mode || '')) {
            modeRadios.forEach(function (radio) { radio.checked = radio.value === savedSettings.mode; });
        }
        if (savedSettings.width) widthInput.value = savedSettings.width;
        if (savedSettings.height) heightInput.value = savedSettings.height;
        if (savedSettings.gap) gapInput.value = savedSettings.gap;

        function syncSwatchHighlight() {
            const current = colorInput.value.toLowerCase();
            swatches.forEach(function (swatch) {
                swatch.classList.toggle('active', swatch.dataset.color.toLowerCase() === current);
            });
        }
        syncSwatchHighlight();

        function escapeHtml(value) {
            return String(value).replace(/[&<>"']/g, function (character) {
                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[character];
            });
        }

        function makeBarcode(value) {
            if (!value || /[^\x20-\x7e]/.test(value) || value.length > 160) return '';
            const codes = [104];
            let checksum = 104;
            for (let index = 0; index < value.length; index += 1) {
                const code = value.charCodeAt(index) - 32;
                codes.push(code);
                checksum += code * (index + 1);
            }
            codes.push(checksum % 103, 106);
            const module = 1.5;
            const quiet = 10;
            let total = 0;
            codes.forEach(function (code) {
                for (const width of patterns[code]) total += Number(width);
            });
            const svgWidth = quiet * 2 + total * module;
            let cursor = quiet;
            let bars = '';
            codes.forEach(function (code) {
                Array.from(patterns[code]).forEach(function (width, index) {
                    const barWidth = Number(width) * module;
                    if (index % 2 === 0) bars += '<rect x="' + cursor + '" y="1" width="' + barWidth + '" height="54"/>';
                    cursor += barWidth;
                });
            });
            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + svgWidth + ' 56" role="img" aria-label="Barcode Code 128 ' + escapeHtml(value) + '" preserveAspectRatio="none"><rect width="100%" height="100%" fill="#fff"/><g fill="#111">' + bars + '</g></svg>';
        }

        function currentSelections() {
            return checks.filter(function (checkbox) { return checkbox.checked; }).map(function (checkbox) {
                const quantityInput = inputs.find(function (input) { return input.dataset.id === checkbox.value; });
                return {tool:byId.get(checkbox.value), quantity:Number(quantityInput.value), input:quantityInput};
            });
        }

        function formatIdentifier(code, unit) {
            const unitText = autoUnitCheckbox.checked ? String(unit).padStart(2, '0') : String(unit);
            return formatInput.value.replaceAll('{CODE}', code).replaceAll('{YEAR}', String(new Date().getFullYear())).replaceAll('{UNIT}', unitText);
        }

        function formatUnitBarcode(toolId, unit) {
            return '899' + String(toolId).padStart(4, '0') + String(unit).padStart(6, '0');
        }

        function currentMode() {
            const checked = modeRadios.find(function (radio) { return radio.checked; });
            return checked ? checked.value : 'both';
        }

        function buildStickerHtml(toolName, kindBadge, primaryText, secondaryText, barcodeValue, showBarcode, extraClass) {
            const barcodeSvg = showBarcode ? makeBarcode(barcodeValue) : '';
            if (showBarcode && !barcodeSvg) {
                return null;
            }
            return (
                '<article class="asset-sticker' + (extraClass ? ' ' + extraClass : '') + '" style="--logo-color:' + escapeHtml(colorInput.value) + '">' +
                    '<div class="asset-sticker-logo"><div class="asset-sticker-logo-badge"><img src="../assets/images/logo.png" alt="Logo Peminjaman Alat Lab Komputer"></div></div>' +
                    '<div class="asset-sticker-title"><span class="asset-sticker-title-name">' + escapeHtml(toolName) + '</span><span class="asset-sticker-kind">' + escapeHtml(kindBadge) + '</span></div>' +
                    '<div class="asset-sticker-identity' + (showBarcode ? '' : ' no-barcode') + '">' +
                        '<div class="asset-sticker-meta">' +
                            '<div class="asset-sticker-id" title="' + escapeHtml(primaryText) + '">' + escapeHtml(primaryText) + '</div>' +
                            '<div class="asset-sticker-human" title="' + escapeHtml(secondaryText) + '">' + escapeHtml(secondaryText) + '</div>' +
                        '</div>' +
                        (showBarcode ? '<div class="asset-sticker-barcode">' + barcodeSvg + '</div>' : '') +
                    '</div>' +
                '</article>'
            );
        }

        function updatePreview(dataByTool) {
            const selected = currentSelections();
            const stickers = [];
            let expectedTotal = 0;
            const mode = currentMode();
            const needsUnitFormat = mode === 'unit' || mode === 'both';
            const format = formatInput.value;
            const formatValid = !needsUnitFormat || (format.length <= 100 && format.includes('{CODE}') && format.includes('{UNIT}') && /^[A-Za-z0-9 ._\/{}-]+$/.test(format));
            if (!formatValid) status.textContent = 'Format wajib memuat {CODE} dan {UNIT}, maksimal 100 karakter, tanpa simbol barcode yang tidak didukung.';
            else status.textContent = '';

            const showBarcode = showBarcodeCheckbox.checked;
            let hasError = false;
            selected.forEach(function (selection) {
                const tool = selection.tool;
                if (!tool || !Number.isInteger(selection.quantity) || selection.quantity < 1 || selection.quantity > tool.capacity || !formatValid) return;
                const units = (dataByTool && dataByTool[String(tool.id)]) || tool.units || [];
                const toolBarcode = tool.tool_barcode || tool.code;
                for (let index = 0; index < selection.quantity; index += 1) {
                    if (mode === 'tool' || mode === 'both') {
                        expectedTotal += 1;
                        const toolSticker = buildStickerHtml(
                            tool.name,
                            'BARCODE ALAT',
                            'KODE: ' + tool.code,
                            'BARCODE ALAT: ' + toolBarcode,
                            toolBarcode,
                            showBarcode,
                            'sticker-tool'
                        );
                        if (toolSticker === null) {
                            status.textContent = 'Barcode alat untuk ' + tool.name + ' berisi karakter yang tidak didukung Code-128.';
                            hasError = true;
                            return;
                        }
                        stickers.push(toolSticker);
                    }
                    if (mode === 'unit' || mode === 'both') {
                        expectedTotal += 1;
                        const existing = units[index];
                        const unitNumber = existing ? Number(existing.number || existing.nomor_unit) : index >= units.length ? (units.length ? Math.max.apply(null, units.map(function (unit) { return Number(unit.number || unit.nomor_unit); })) + (index - units.length) + 1 : index + 1) : index + 1;
                        const identity = existing ? (existing.id || existing.id_unik) : formatIdentifier(tool.code, unitNumber);
                        const barcode = existing ? (existing.barcode || existing.barcode_value) : formatUnitBarcode(tool.id, unitNumber);
                        const unitBadge = 'UNIT #' + String(unitNumber).padStart(2, '0');
                        const unitSticker = buildStickerHtml(
                            tool.name,
                            unitBadge,
                            identity,
                            'BARCODE: ' + barcode,
                            barcode,
                            showBarcode,
                            ''
                        );
                        if (unitSticker === null) {
                            status.textContent = 'ID barcode unit untuk ' + tool.name + ' berisi karakter yang tidak didukung Code-128.';
                            hasError = true;
                            return;
                        }
                        stickers.push(unitSticker);
                    }
                }
            });
            sheet.style.setProperty('--sticker-width', Number(widthInput.value) + 'mm');
            sheet.style.setProperty('--sticker-height', Number(heightInput.value) + 'mm');
            sheet.style.setProperty('--sticker-gap', Number(gapInput.value) + 'mm');
            sheet.innerHTML = stickers.length ? stickers.join('') : '<div class="text-muted small py-4 text-center" style="grid-column:1/-1">Pilih minimal satu alat di atas untuk menampilkan preview stiker aset.</div>';
            summary.textContent = selected.length ? '(' + stickers.length + ' label · Grid A4 2 Kolom · ' + widthInput.value + ' × ' + heightInput.value + ' mm)' : '(0 label · Grid A4 2 Kolom)';
            printButtonText.textContent = stickers.length > 0 ? 'Print ' + stickers.length + ' Label Aset' : 'Print Label Aset';
            printButton.disabled = hasError || stickers.length === 0 || stickers.length !== expectedTotal || !formatValid;
        }

        function persistSettings() {
            const settings = {
                mode: currentMode(),
                format: formatInput.value,
                color: colorInput.value,
                autoUnit: autoUnitCheckbox.checked,
                showBarcode: showBarcodeCheckbox.checked,
                width: widthInput.value,
                height: heightInput.value,
                gap: gapInput.value
            };
            localStorage.setItem(storageKey, JSON.stringify(settings));
        }

        function applySelections(selectedIds) {
            const selected = new Set((selectedIds || []).map(String));
            checks.forEach(function (checkbox) { checkbox.checked = selected.has(checkbox.value); });
            if (selected.size && initialQuantity > 1) {
                inputs.forEach(function (input) {
                    if (selected.has(input.dataset.id)) {
                        input.value = Math.min(initialQuantity, Number(input.max));
                    }
                });
            }
            if (modal) {
                modal.show();
            }
            updatePreview();
        }

        const openButton = document.getElementById('openLabelPanel');
        if (openButton) {
            openButton.addEventListener('click', function () { applySelections([]); });
        }
        document.querySelectorAll('.open-one-label').forEach(function (button) {
            button.addEventListener('click', function () { applySelections([button.dataset.id]); });
        });
        document.querySelectorAll('.open-mass-label').forEach(function (button) {
            button.addEventListener('click', function () { applySelections(button.dataset.ids.split(',')); });
        });
        checks.forEach(function (checkbox) { checkbox.addEventListener('change', function () { updatePreview(); }); });
        inputs.forEach(function (input) {
            input.addEventListener('input', function () {
                const tool = byId.get(input.dataset.id);
                const amount = Number(input.value);
                if (tool && amount > tool.capacity) input.setCustomValidity('Maksimal unit aset: ' + tool.capacity + '.');
                else input.setCustomValidity('');
                input.reportValidity();
                updatePreview();
            });
        });
        swatches.forEach(function (swatch) {
            swatch.addEventListener('click', function () {
                colorInput.value = swatch.dataset.color;
                syncSwatchHighlight();
                persistSettings();
                updatePreview();
            });
        });
        [formatInput, autoUnitCheckbox, showBarcodeCheckbox, colorInput, widthInput, heightInput, gapInput].concat(modeRadios).forEach(function (input) {
            input.addEventListener('input', function () { syncSwatchHighlight(); persistSettings(); updatePreview(); });
            input.addEventListener('change', function () { syncSwatchHighlight(); persistSettings(); updatePreview(); });
        });
        document.getElementById('selectAllUnits').addEventListener('click', function () {
            checks.forEach(function (checkbox) { checkbox.checked = !checkbox.disabled; });
            updatePreview();
        });
        document.getElementById('selectAllStockUnits').addEventListener('click', function () {
            checks.forEach(function (checkbox) { checkbox.checked = !checkbox.disabled; });
            inputs.forEach(function (input) {
                if (!input.disabled && Number(input.max) > 0) input.value = input.max;
            });
            updatePreview();
        });
        document.getElementById('clearAllUnits').addEventListener('click', function () {
            checks.forEach(function (checkbox) { checkbox.checked = false; });
            updatePreview();
        });
        document.getElementById('previewPrint').addEventListener('click', function () {
            updatePreview();
            sheet.scrollIntoView({behavior:'smooth', block:'start'});
        });
        printButton.addEventListener('click', async function () {
            const selected = currentSelections();
            const mode = currentMode();
            const payload = selected.map(function (entry) { return {id:entry.tool.id, quantity:entry.quantity}; });
            if (!payload.length) return;
            if (mode === 'tool') {
                status.className = 'small mt-2 text-success';
                status.textContent = 'Siap mencetak label Barcode Alat. Pastikan skala cetak 100%.';
                window.print();
                return;
            }
            if (!formatInput.value.includes('{CODE}') || !formatInput.value.includes('{UNIT}')) return;
            printButton.disabled = true;
            status.className = 'small mt-2 text-primary';
            status.textContent = 'Menyimpan identitas barcode aset ke database...';
            try {
                const body = new FormData();
                body.append('csrf_token', <?= json_encode(csrfToken()) ?>);
                body.append('units', JSON.stringify(payload));
                body.append('format', formatInput.value);
                const response = await fetch('label_units.php', {method:'POST', body:body, credentials:'same-origin'});
                const result = await response.json();
                if (!response.ok) throw new Error(result.error || 'Identitas label tidak dapat disimpan.');
                const savedUnits = {};
                result.items.forEach(function (item) { savedUnits[String(item.id)] = item.units; });
                updatePreview(savedUnits);
                if (!printButton.disabled) {
                    status.className = 'small mt-2 text-success';
                    status.textContent = 'Identitas unit unik tersimpan. Pilih printer dan pastikan skala cetak 100%.';
                    window.print();
                }
            } catch (error) {
                status.className = 'small mt-2 text-danger';
                status.textContent = error.message || 'Terjadi kesalahan saat menyimpan identitas label.';
            } finally {
                printButton.disabled = false;
            }
        });

        if (initiallySelected.length) {
            applySelections(initiallySelected);
        } else if (!isModalMode && selectAllByDefault) {
            checks.forEach(function (checkbox) { checkbox.checked = !checkbox.disabled; });
            updatePreview();
        } else if (!isModalMode) {
            updatePreview();
        }
    });
    </script>
    <?php
}
