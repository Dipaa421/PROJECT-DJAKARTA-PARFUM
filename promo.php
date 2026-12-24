<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';
$rows = $pdo->query(dpProductSelect($pdo) . ' WHERE ' . DP_ACTIVE_SQL . ' AND ' . shopPromoSqlCond($pdo, 'p') . ' ORDER BY p.promo_persen DESC, p.id DESC')->fetchAll();
$vouchers = [];
try { $vouchers = $pdo->query("SELECT * FROM vouchers WHERE aktif = 1 AND deleted_at IS NULL AND (mulai_at IS NULL OR mulai_at <= NOW()) AND (berakhir_at IS NULL OR berakhir_at >= NOW()) ORDER BY id DESC LIMIT 6")->fetchAll(); } catch (Throwable $e) {}
$fav = dpFavIds($pdo);
dpPageStart($pdo, ['title' => 'Promo', 'active' => 'promo']);
?>
<section class="dp-pagehead"><div class="dp-pagehead-art" style="background-image:url('<?= e(dpImageUrl('dp-promo-banner.jpg')) ?>')"></div><div class="dp-wrap"><h1>Promo</h1><p>Diskon pilihan dan voucher yang sedang berlaku.</p></div></section>
<div class="dp-wrap dp-section">
  <?php if ($vouchers): ?><h2>Voucher</h2><div class="dp-info" style="margin-bottom:30px"><?php foreach ($vouchers as $v): ?>
    <div><h3><?= e($v['nama']) ?></h3><p><b style="font-family:monospace;font-size:1.1rem"><?= e($v['kode']) ?></b></p><p><?= e($v['jenis'] === 'persen' ? (float)$v['nilai'] . '% diskon' : 'Potongan ' . formatRupiah($v['nilai'])) ?><?= (float)$v['min_transaksi'] > 0 ? ' · min. belanja ' . e(formatRupiah($v['min_transaksi'])) : '' ?></p>
    <p class="dp-card-meta">Berlaku s.d. <?= e(dpDateId((string)$v['berakhir_at'])) ?><?= !empty($v['is_demo']) ? ' · <span class="dp-pill demo">DEMO</span>' : '' ?></p></div><?php endforeach; ?></div><?php endif; ?>
  <h2>Produk Promo</h2>
  <?php if (!$rows): ?><div class="dp-empty">Belum ada produk promo saat ini.<br><a class="dp-btn dp-btn-dark" style="margin-top:12px" href="katalog.php">Lihat Katalog</a></div>
  <?php else: ?><div class="dp-grid"><?php foreach ($rows as $p) echo dpProductCard($pdo, $p, '', $fav); ?></div><?php endif; ?>
</div>
<?php dpPageEnd($pdo); ?>
