<?php
function pageHeader(string $title, string $active): void
{
    $user = currentUser();
    $links = [
        ['index', 'index.php', 'speedometer2', 'Dashboard'],
        ['alat', 'alat.php', 'grid', 'Inventaris Lab'],
        ['unit_alat', 'unit_alat.php', 'list-ol', 'Unit per Barang'],
        ['label_alat', 'label_alat.php', 'upc', 'Label & Barcode Aset'],
        ['kategori', 'kategori.php', 'tags', 'Kategori'],
        ['peminjaman', 'peminjaman.php', 'arrow-left-right', 'Peminjaman'],
        ['pengembalian', 'pengembalian.php', 'box-arrow-in-down', 'Pengembalian'],
        ['scan', 'scan.php', 'upc-scan', 'Scan & Transaksi Cepat'],
        ['users', 'users.php', 'people', 'Pengguna / RFID'],
        ['log_aktivitas', 'log_aktivitas.php', 'clock-history', 'Log Aktivitas'],
    ];
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= h($title) ?> - Inventaris Lab</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
        <link rel="icon" type="image/png" href="../assets/images/logo.png">
        <link rel="stylesheet" href="../assets/css/branding.css">
        <style>
            .app-sidebar { position: fixed; top: 0; left: 0; width: 250px; height: 100vh; overflow-y: auto; z-index: 1030; }
            .app-sidebar .nav-link { color: #e0e7ff; }
            .app-content { margin-left: 250px; min-width: 0; }
            @media (max-width: 767.98px) { .app-sidebar { position: static; width: 100%; height: auto; min-height: auto; overflow-y: visible; } .app-content { margin-left: 0; } }
            @media print { .app-sidebar, .no-print, .topbar { display: none !important; } body { background: #fff; } .app-content { margin-left: 0 !important; padding: 0 !important; } }
        </style>
    </head>
    <body>
    <div class="d-md-flex">
        <aside class="app-sidebar bg-dark text-white p-3">
            <a class="text-white text-decoration-none fw-bold fs-5 d-flex align-items-center gap-2 mb-4" href="index.php"><img class="brand-logo brand-logo-sidebar" src="../assets/images/logo.png" alt="Logo Peminjaman Alat Lab Komputer"><span>Inventaris Lab</span></a>
            <nav class="nav nav-pills flex-column gap-1">
                <?php foreach ($links as [$key, $url, $icon, $label]): ?>
                    <?php if (($user['role'] ?? '') !== 'admin' && in_array($key, ['kategori', 'users'], true)) { continue; } ?>
                    <a class="nav-link <?= $active === $key ? 'active' : '' ?>" href="<?= h($url) ?>"><i class="bi bi-<?= h($icon) ?> me-2"></i><?= h($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <div class="border-top border-secondary mt-4 pt-3 small text-white-50">
                Masuk sebagai<br><strong class="text-white"><?= h($user['nama_lengkap'] ?? $user['username'] ?? 'Petugas') ?></strong>
                <a class="d-block text-white-50 mt-2" href="../logout.php"><i class="bi bi-box-arrow-right me-1"></i>Keluar</a>
            </div>
        </aside>
        <main class="app-content flex-grow-1 p-3 p-lg-4">
            <div class="topbar d-flex justify-content-between align-items-center mb-4">
                <h1 class="h4 fw-bold mb-0 d-flex align-items-center gap-2"><img class="brand-logo brand-logo-nav" src="../assets/images/logo.png" alt=""><span><?= h($title) ?></span></h1>
                <span class="badge text-bg-light border">Database: db_peminjaman_alat</span>
            </div>
    <?php
}

function pageFooter(): void
{
    ?>
        </main>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    </body>
    </html>
    <?php
}

function showMessage(): void
{
    if (isset($_GET['pesan'])) {
        echo '<div class="alert alert-success alert-dismissible fade show" role="alert">' . h($_GET['pesan']) . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    if (isset($_GET['error'])) {
        echo '<div class="alert alert-danger" role="alert">' . h($_GET['error']) . '</div>';
    }
}
?>
