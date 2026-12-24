<?php
ob_start(); // buffer output agar halaman bisa redirect (PRG) setelah memproses POST
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_setup.php';
require_once __DIR__ . '/../includes/admin_icons.php';
require_once __DIR__ . '/../includes/admin_ui.php';
require_once __DIR__ . '/../includes/rbac.php';

// Halaman admin tidak boleh di-cache (mencegah tombol Back setelah logout).
adminSendNoCacheHeaders();

// Middleware: sesi admin aktif + izin modul (GET=view, POST=edit) diperiksa di SERVER pada setiap request.
$activePage = $activePage ?? 'dashboard';
rbacGuardPage($activePage);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array($activePage, ['produk', 'promo', 'kategori'], true)) {
    register_shutdown_function('adminSyncPromotions', $pdo);   // jalan setelah proses simpan selesai (termasuk redirect)
}

$pageTitle = $pageTitle ?? 'Dashboard';
adminEnsureDatabase($pdo);
$adminName = $_SESSION['admin_username'] ?? 'Administrator';
$adminInitials = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $adminName), 0, 2));
$pendingBadge = (int)$pdo->query("SELECT COUNT(*) FROM v_orders WHERE status='Menunggu'")->fetchColumn();
$flashItems = adminTakeFlash();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#191d22">
    <title><?=e($pageTitle)?> | Djakarta Parfum Admin</title>
    <?php require __DIR__ . '/../includes/head_icons.php'; ?>
    <link href="../assets/vendor/fonts/fonts.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/tokens.css?v=2">
    <link rel="stylesheet" href="assets/admin.css?v=11">
    <script>
    /* Terapkan mode collapse sidebar sebelum render pertama. */
    (function(){try{if(window.innerWidth>820&&localStorage.getItem('djakartaparfum-admin-sidebar-collapsed')==='1'){document.documentElement.classList.add('pre-collapsed');}}catch(e){}})();
    </script>
</head>
<body>
<div class="app" id="app">
<script>if(document.documentElement.classList.contains('pre-collapsed')){document.getElementById('app').classList.add('nav-collapsed');}</script>
<?php require __DIR__ . '/_sidebar.php'; ?>
<div class="main">
    <header class="topbar">
        <div class="topbar-left">
            <button class="menu-toggle" id="menuToggle" type="button" aria-label="Buka menu" aria-expanded="false"><span></span><span></span><span></span></button>
            <form class="searchbox" method="get" action="produk.php" role="search">
                <?=adminIcon('search')?>
                <input type="search" name="q" placeholder="Cari produk..." aria-label="Cari produk">
            </form>
        </div>
        <div class="topbar-right">
            <div class="anotif" id="anotif">
                <button class="icon-button" type="button" id="anotifBtn" aria-haspopup="true" aria-expanded="false" aria-label="Notifikasi pesanan" title="Notifikasi pesanan"><?=adminIcon('bell')?><span class="notification-dot" id="anotifDot" hidden>0</span></button>
                <div class="anotif-panel" id="anotifPanel" hidden>
                    <div class="anotif-head"><strong>Pesanan Baru</strong><button type="button" id="anotifRead">Tandai dibaca</button></div>
                    <div id="anotifList"><div class="anotif-empty">Memuat...</div></div>
                    <a class="anotif-foot" href="pesanan.php?status=Menunggu" data-nav><?=$pendingBadge?> pesanan menunggu diproses →</a>
                </div>
            </div>
            <div class="admin-chip">
                <div class="avatar"><?=e($adminInitials ?: 'AD')?></div>
                <div class="admin-meta"><strong><?=e($adminName)?></strong><span><?=e(RBAC_ROLES[rbacCurrent()['role'] ?? ''][0] ?? 'Administrator')?></span></div>
            </div>
        </div>
    </header>
    <main class="content page-content" id="pageContent">
    <?php if ($flashItems): ?><div data-flash="<?=e(json_encode($flashItems, JSON_UNESCAPED_UNICODE))?>" hidden></div><?php endif; ?>
