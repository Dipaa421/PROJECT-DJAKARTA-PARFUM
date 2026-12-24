<?php
/** Navigasi tab modul Pembayaran (dipakai pembayaran.php, metode_pembayaran.php, refund.php). */
function payTabsHtml(string $active): string
{
    $tabs = ['transaksi' => ['Transaksi', 'pembayaran.php'], 'riwayat' => ['Riwayat Perubahan', 'pembayaran.php?tab=riwayat'], 'rekon' => ['Rekonsiliasi', 'pembayaran.php?tab=rekon'],
             'metode' => ['Metode Pembayaran', 'metode_pembayaran.php'], 'refund' => ['Refund', 'refund.php'], 'qris' => ['QRIS', 'pembayaran.php?tab=qris']];
    $out = '<div class="chips" style="margin-bottom:14px">';
    foreach ($tabs as $k => [$l, $href]) $out .= '<a class="chip-link ' . ($k === $active ? 'active' : '') . '" href="' . e($href) . '" data-nav>' . e($l) . '</a>';
    return $out . '</div>';
}

function payStatusBadge(string $s): string
{
    return '<span class="order-status ' . adminPaymentStatusClass($s) . '">' . e($s) . '</span>';
}

/** Peringatan bila migration Backend Update belum terpasang. */
function payMigrationBanner(PDO $pdo): string
{
    if (backendSchemaReady($pdo)) return '';
    return '<div class="ops-banner warn" role="status"><strong>Migration belum lengkap.</strong> Jalankan <code>migrations/20261112_backend_update.sql</code> pada database db_parfum (lihat docs/INSTALASI-XAMPP.md), lalu muat ulang halaman.</div>';
}
