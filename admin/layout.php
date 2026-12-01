<?php
function pageHeader(string $title, string $active): void
{
    $user = currentUser();
    $links = [
        ['index', 'index.php', 'speedometer2', 'Dashboard'],
        ['alat', 'alat.php', 'grid', 'Inventaris Lab'],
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
        <style>
            body { background: #f4f6f9; }
            .app-sidebar { width: 250px; min-height: 100vh; }
            .app-sidebar .nav-link { color: #cbd5e1; }
            .app-sidebar .nav-link.active, .app-sidebar .nav-link:hover { background: #263449; color: #fff; }
            @media (max-width: 767.98px) { .app-sidebar { width: 100%; min-height: auto; } }
            @media print { .app-sidebar, .no-print, .topbar { display: none !important; } body { background: #fff; } .app-content { padding: 0 !important; } }
        </style>
    </head>
    <body>
    <div class="d-md-flex">
        <aside class="app-sidebar bg-dark text-white p-3">
            <a class="text-white text-decoration-none fw-bold fs-5 d-block mb-4" href="index.php"><i class="bi bi-tools me-2"></i>Inventaris Lab</a>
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
                <h1 class="h4 fw-bold mb-0"><?= h($title) ?></h1>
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
