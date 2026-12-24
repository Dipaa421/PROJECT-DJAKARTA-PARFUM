<?php
/**
 * Teks berjalan (kanan -> kiri) berisi event promo, ditampilkan tepat di bawah navbar
 * pada beranda & katalog. Otomatis berisi produk yang sedang promo; disembunyikan bila tidak ada promo.
 * Prasyarat: $pdo, includes/functions.php. Opsional: $base ('' atau '../').
 */
$pmBase = $base ?? '';
$pmItems = [];
// Pengumuman dari admin (Admin > Tampilan Beranda) tampil lebih dulu; kosong/nonaktif => tidak ditampilkan.
require_once __DIR__ . '/site_settings.php';
$pmAnnounce = siteAnnouncement($pdo);
if ($pmAnnounce !== '') {
    $pmItems[] = '<span class="pm-item pm-announce"><span>' . e($pmAnnounce) . '</span><span class="pm-sep">✦</span></span>';
}
try {
    $pmRows = $pdo->query("SELECT p.* FROM products p
                           WHERE " . shopPromoSqlCond($pdo, 'p') . " ORDER BY p.promo_persen DESC, p.nama LIMIT 12")->fetchAll();
    foreach ($pmRows as $r) {
        $pmItems[] = '<a class="pm-item" href="' . e($pmBase) . 'katalog.php?q=' . urlencode($r['nama']) . '"><span class="pm-pct">-' . e(shopPromoPercentText($r)) . '%</span>'
            . '<span>Promo <b>' . e($r['nama']) . '</b> — hanya ' . e(formatRupiah(shopFinalPrice($r))) . '</span><span class="pm-sep">✦</span></a>';
    }
} catch (Throwable $e) { error_log('Marquee promo: ' . $e->getMessage()); }
if ($pmItems):
    while (count($pmItems) < 6) $pmItems = array_merge($pmItems, $pmItems); // isi cukup lebar agar tidak ada celah
    $pmHtml = implode('', $pmItems);
    $pmDur  = max(24, (int)round(mb_strlen(strip_tags($pmHtml)) * 0.22));
?>
<div class="promo-marquee" role="region" aria-label="Pengumuman dan promo" style="--pm-dur: <?= $pmDur ?>s">
    <div class="pm-track">
        <div class="pm-group"><?= $pmHtml ?></div>
        <div class="pm-group" aria-hidden="true"><?= $pmHtml ?></div>
    </div>
</div>
<?php endif; ?>
