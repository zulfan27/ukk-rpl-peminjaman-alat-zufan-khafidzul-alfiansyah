<?php
require_once __DIR__ . '/admin/app.php';

$user = refreshSessionUser();
$isStaff = $user && in_array($user['role'] ?? '', ['admin', 'petugas'], true);
$search = trim((string)($_GET['q'] ?? ''));
$category = filter_var($_GET['kategori'] ?? 0, FILTER_VALIDATE_INT);
$category = $category === false || $category < 0 ? 0 : $category;
$condition = trim((string)($_GET['kondisi'] ?? ''));
$availability = trim((string)($_GET['stok'] ?? ''));
$categories = statementRows(executeStatement('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori'));
$items = equipmentCatalog($search, $category, $condition, $availability, !$isStaff);
$photoColumn = firstColumn('alat', ['foto_alat']);
$nameColumn = firstColumn('alat', ['nama_alat', 'nama', 'name']);
$codeColumn = firstColumn('alat', ['kode_alat', 'kode', 'code']);
$stockColumn = firstColumn('alat', ['stok', 'stock', 'jumlah']);
$conditionColumn = firstColumn('alat', ['kondisi', 'condition']);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#176ee8">
    <meta name="mobile-web-app-capable" content="yes">
    <title>Inventaris Alat - Peminjaman Alat</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="apple-touch-icon" href="assets/images/logo.png">
    <link rel="manifest" href="manifest.json">
    <link rel="stylesheet" href="assets/css/branding.css">
    <style>body{background:#f4f6f9}.equipment-card{transition:transform .15s,box-shadow .15s}.equipment-card:hover{transform:translateY(-3px);box-shadow:0 1rem 2rem rgba(20,40,80,.12)!important}.equipment-photo{height:205px;object-fit:cover}.hero{background:linear-gradient(120deg,#102440,#176b87);color:white}</style>
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top"><div class="container">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="inventaris.php"><img class="brand-logo brand-logo-nav" src="assets/images/logo.png" alt="Logo Peminjaman Alat Lab Komputer"><span>Inventaris Lab</span></a>
    <div class="d-flex gap-2"><?php if ($isStaff): ?><a href="admin/index.php" class="btn btn-outline-primary btn-sm">Panel petugas</a><?php elseif (($user['role'] ?? '') === 'peminjam'): ?><a href="peminjaman_saya.php" class="btn btn-primary btn-sm">Peminjaman saya</a><?php endif; ?><?php if ($user): ?><a href="logout.php" class="btn btn-light btn-sm">Keluar</a><?php else: ?><a href="register.php" class="btn btn-outline-primary btn-sm">Daftar</a><a href="login.php" class="btn btn-primary btn-sm">Masuk</a><?php endif; ?></div>
</div></nav>
<main class="container py-4 py-lg-5">
    <section class="hero rounded-4 p-4 p-lg-5 mb-4"><div class="row align-items-center g-3"><div class="col-lg-8"><div class="text-uppercase small opacity-75 mb-2">Katalog peralatan sekolah</div><h1 class="display-6 fw-bold">Inventaris alat & barang</h1><p class="mb-0 opacity-75">Temukan alat berdasarkan kategori, kondisi, dan ketersediaan stok.</p></div><div class="col-lg-4 text-lg-end"><span class="badge rounded-pill bg-white text-primary fs-6"><?= count($items) ?> alat ditemukan</span></div></div></section>
    <form method="get" class="card border-0 shadow-sm p-3 p-lg-4 mb-4"><div class="row g-2">
        <div class="col-md-4"><label class="form-label small fw-semibold" for="search">Pencarian</label><input id="search" class="form-control" name="q" value="<?= h($search) ?>" placeholder="Nama atau kode alat"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold" for="category">Kategori</label><select id="category" class="form-select" name="kategori"><option value="0">Semua kategori</option><?php foreach ($categories as $itemCategory): ?><option value="<?= (int)$itemCategory['id_kategori'] ?>" <?= $category === (int)$itemCategory['id_kategori'] ? 'selected' : '' ?>><?= h($itemCategory['nama_kategori']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><label class="form-label small fw-semibold" for="condition">Kondisi</label><select id="condition" class="form-select" name="kondisi"><option value="">Semua kondisi</option><?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $conditionOption): ?><option value="<?= h($conditionOption) ?>" <?= $condition === $conditionOption ? 'selected' : '' ?>><?= h(ucfirst($conditionOption)) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><label class="form-label small fw-semibold" for="availability">Ketersediaan</label><select id="availability" class="form-select" name="stok"><option value="">Semua stok</option><option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>Tersedia</option><option value="empty" <?= $availability === 'empty' ? 'selected' : '' ?>>Habis</option></select></div>
        <div class="col-md-1 d-grid align-items-end"><button class="btn btn-primary" aria-label="Cari"><i class="bi bi-search"></i></button></div>
    </div></form>
    <?php if (!$photoColumn): ?><div class="alert alert-warning">Kolom foto belum dimigrasikan. Jalankan <code>database/foto_alat_migration.sql</code> untuk mengaktifkan penyimpanan foto.</div><?php endif; ?>
    <div class="row g-3 g-lg-4">
        <?php foreach ($items as $item): ?>
            <?php $stock = (int)$item[$stockColumn]; $itemCondition = (string)($item[$conditionColumn] ?? 'baik'); ?>
            <div class="col-sm-6 col-lg-4 col-xl-3"><article class="card equipment-card border-0 shadow-sm h-100 overflow-hidden">
                <a href="detail_alat.php?id=<?= (int)$item['id_alat'] ?>" aria-label="Detail <?= h($item[$nameColumn]) ?>"><img src="<?= h(equipmentPhotoUrl($item[$photoColumn] ?? null)) ?>" class="card-img-top equipment-photo" alt="Foto <?= h($item[$nameColumn]) ?>"></a>
                <div class="card-body d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start gap-2"><h2 class="h6 fw-bold mb-1"><?= h($item[$nameColumn]) ?></h2><span class="badge <?= $stock > 0 ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $stock > 0 ? 'Tersedia' : 'Habis' ?></span></div>
                    <div class="small text-muted mb-2"><?= h($item['nama_kategori']) ?> <span class="mx-1">·</span> <?= h($item[$codeColumn]) ?></div>
                    <div class="d-flex gap-2 flex-wrap mb-3"><span class="badge text-bg-light border"><?= $stock ?> unit</span><span class="badge <?= $itemCondition === 'baik' ? 'text-bg-success' : ($itemCondition === 'rusak ringan' ? 'text-bg-warning' : 'text-bg-danger') ?>"><?= h(ucfirst($itemCondition)) ?></span></div>
                    <div class="mt-auto d-flex justify-content-between align-items-center"><small class="text-muted">Barcode Code 39: <?= h($item[$codeColumn]) ?></small><a class="btn btn-sm btn-outline-primary" href="detail_alat.php?id=<?= (int)$item['id_alat'] ?>">Detail <i class="bi bi-arrow-right"></i></a></div>
                </div>
            </article></div>
        <?php endforeach; ?>
        <?php if (!$items): ?><div class="col-12"><div class="card border-0 shadow-sm py-5 text-center text-muted"><i class="bi bi-search fs-2"></i><p class="mt-2 mb-0">Tidak ada alat yang cocok dengan filter.</p></div></div><?php endif; ?>
    </div>
</main>
</body>
</html>
