<?php
/**
 * Pusat Notifikasi pelanggan (inbox). Data dimuat lewat ../notif_action.php (login + CSRF + prepared statement);
 * halaman ini hanya kerangka, sehingga pelanggan hanya pernah melihat notifikasinya sendiri.
 */
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?role=user');
    exit;
}
$base = '../'; $activeNav = 'notifikasi';
$tabs = ['' => 'Semua'] + SHOP_NOTIF_KATEGORI;
?><!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notifikasi — Djakarta Parfum</title>
<?php require '../includes/head_icons.php'; ?>
<link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="../assets/vendor/bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
<link href="../assets/tokens.css" rel="stylesheet">
<style>body{background:#f2f0eb;font-family:'Segoe UI',system-ui,-apple-system,Arial,sans-serif}</style>
</head>
<body>
<?php include '../includes/navbar.php'; ?>

<main class="notif-page hc-notif" id="notifPage">
    <h1>Notifikasi</h1>
    <p class="lead-s">Pembaruan pesanan, pembayaran, promo, informasi toko, dan menu dari Djakarta Parfum.</p>

    <div class="notif-bar">
        <div class="notif-tabs" role="tablist" aria-label="Kategori notifikasi">
            <?php foreach ($tabs as $k => $label): ?>
                <button type="button" class="notif-tab<?= $k === '' ? ' active' : '' ?>" data-k="<?= e($k) ?>" role="tab"><?= e($label) ?><span class="n d-none">0</span></button>
            <?php endforeach; ?>
        </div>
        <div class="notif-actions">
            <label class="notif-filter"><input type="checkbox" id="notifUnreadOnly"> Belum dibaca saja</label>
            <button type="button" class="notif-btn" id="notifPageReadAll"><i class="bi bi-check2-all"></i> Tandai semua dibaca</button>
            <button type="button" class="notif-btn danger" id="notifClearAll" disabled><i class="bi bi-trash3"></i> Hapus semua</button>
        </div>
    </div>

    <div class="notif-card">
        <div id="notifPageList" aria-live="polite"><div class="notif-loading" role="status"><span class="notif-spin"></span><span>Memuat notifikasi…</span></div></div>
        <button type="button" class="notif-more d-none" id="notifMore">Muat lebih banyak</button>
    </div>
    <noscript><p class="mt-3">Aktifkan JavaScript untuk melihat notifikasi.</p></noscript>
</main>

<?php include '../footer.php'; ?>
<script src="../assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
</body></html>
