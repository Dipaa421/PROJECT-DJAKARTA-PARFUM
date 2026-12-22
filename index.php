<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';

$store = dpStore($pdo);
$sel = dpProductSelect($pdo);
$base = "WHERE p.is_active = 1 AND p.tersedia = 1 AND p.deleted_at IS NULL";
$fav = dpFavIds($pdo);
$list = function (string $cond, int $n = 4) use ($pdo, $sel, $base) {
    return $pdo->query("$sel $base $cond ORDER BY p.id DESC LIMIT " . (int)$n)->fetchAll();
};
$best = $list('AND p.is_best_seller = 1');
$new  = $list('AND p.is_new_arrival = 1');
$rec  = $list('AND p.is_recommended = 1');
$cats = dpCategories($pdo);
$brands = array_filter(dpBrands($pdo), fn($b) => (int)$b['jml'] > 0);
$scents = dpScentFamilies($pdo);
$catImg = ['pria' => 'dp-poster-koleksi-pria.jpg', 'wanita' => 'dp-poster-koleksi-wanita.jpg'];

dpPageStart($pdo, ['title' => 'Beranda', 'active' => 'beranda']);
?>
<section class="dp-hero"><div class="dp-wrap">
  <div>
    <h1>Djakarta<br>Parfum</h1>
    <p>More Than a Fragrance,<br>It’s a Lifestyle.</p>
    <a class="dp-btn dp-btn-gold" href="katalog.php">Belanja Sekarang →</a>
  </div>
  <div class="dp-hero-art"><img src="<?= e(dpImageUrl('dp-hero-djp.jpg')) ?>" alt="Botol parfum Djakarta Parfum" width="520" height="450" fetchpriority="high"></div>
</div></section>
<section class="dp-benefits"><div class="dp-wrap">
  <div class="dp-benefit"><?= dpSvg('truck') ?><div><b>Pesan Antar &amp; Pickup</b>Area &amp; ongkir sesuai pengaturan toko</div></div>
  <div class="dp-benefit"><?= dpSvg('shield') ?><div><b>Pembayaran Aman</b>Pilih metode saat checkout</div></div>
  <div class="dp-benefit"><?= dpSvg('chat') ?><div><b>Layanan Responsif</b><?= e($store['jam']) ?></div></div>
  <div class="dp-benefit"><?= dpSvg('store') ?><div><b>Tester di Toko</b>Coba aroma sebelum membeli</div></div>
</div></section>

<section class="dp-section"><div class="dp-wrap">
  <div class="dp-title"><h2>Kategori Kami</h2></div>
  <div class="dp-cats">
  <?php foreach ($cats as $c): $slug = $c['slug'] ?: dpSlug($c['nama']); $img = dpSafeFile($c['gambar']) ?: 'dp-tile-unisex.jpg'; ?>
    <a class="dp-cat" href="katalog.php?kategori=<?= (int)$c['id'] ?>"><img loading="lazy" src="<?= e(dpImageUrl($img)) ?>" alt=""><span><?= e($c['nama']) ?></span></a>
  <?php endforeach; ?>
  </div>
</div></section>

<section class="dp-section" style="padding-top:0"><div class="dp-wrap dp-formats">
  <div class="dp-format"><img src="<?= e(dpImageUrl('dp-poster-velixir.jpg')) ?>" alt="" loading="lazy"><div><h3>Parfum Refill</h3><p>Wangi favoritmu, lebih hemat.</p><a class="dp-btn dp-btn-gold" href="katalog.php?format=refill">Lihat Detail</a></div></div>
  <div class="dp-format"><img src="<?= e(dpImageUrl('dp-poster-mykonos.jpg')) ?>" alt="" loading="lazy"><div><h3>Parfum Botol</h3><p>Berbagai merek pilihan.</p><a class="dp-btn dp-btn-gold" href="katalog.php?format=botol">Lihat Koleksi</a></div></div>
</div></section>

<?php
$block = function (string $title, array $rows, string $href) use ($pdo, $fav) {
    if (!$rows) return;
    echo '<section class="dp-section" style="padding-top:20px"><div class="dp-wrap"><div class="dp-sechead"><h2>' . e($title) . '</h2><a href="' . e($href) . '">Lihat Semua →</a></div><div class="dp-grid">';
    foreach ($rows as $p) echo dpProductCard($pdo, $p, '', $fav);
    echo '</div></div></section>';
};
$block('Best Seller', $best, 'katalog.php?label=best');
$block('New Arrival', $new, 'katalog.php?label=new');
$block('Rekomendasi', $rec, 'katalog.php?label=rec');
if (!$best && !$new && !$rec): ?>
<section class="dp-section"><div class="dp-wrap"><div class="dp-empty">Produk unggulan akan tampil di sini setelah admin menandai Best Seller, New Arrival, atau Rekomendasi.</div></div></section>
<?php endif; ?>

<?php if ($brands): ?>
<section class="dp-section"><div class="dp-wrap"><div class="dp-title"><h2>Brand Pilihan</h2></div>
  <div class="dp-chips"><?php foreach ($brands as $b): ?><a class="dp-chip" href="brand.php?slug=<?= e($b['slug']) ?>"><?= e($b['nama']) ?> <small style="color:#6F665A">(<?= (int)$b['jml'] ?>)</small></a><?php endforeach; ?></div>
</div></section>
<?php endif; ?>

<section class="dp-section" style="padding-top:0"><div class="dp-wrap"><div class="dp-title"><h2>Koleksi Aroma</h2></div>
  <div class="dp-chips"><?php foreach ($scents as $s): ?><a class="dp-chip" href="katalog.php?aroma[]=<?= (int)$s['id'] ?>"><?= e($s['nama']) ?></a><?php endforeach; ?></div>
</div></section>

<section class="dp-section" style="padding-top:0"><div class="dp-wrap"><div class="dp-title"><h2>Koleksi Brand</h2></div>
  <div class="dp-banners">
    <a class="dp-banner" href="brand.php?slug=mykonos"><img loading="lazy" src="<?= e(dpImageUrl('dp-poster-mykonos.jpg')) ?>" alt="Koleksi Mykonos"><span>Koleksi Mykonos</span></a>
    <a class="dp-banner" href="brand.php?slug=velixir"><img loading="lazy" src="<?= e(dpImageUrl('dp-poster-velixir.jpg')) ?>" alt="Koleksi Velixir"><span>Koleksi Velixir</span></a>
    <a class="dp-banner" href="katalog.php?kategori=<?= (int)($cats[1]['id'] ?? 0) ?>"><img loading="lazy" src="<?= e(dpImageUrl('dp-poster-koleksi-wanita.jpg')) ?>" alt="Koleksi wanita"><span>Koleksi Wanita</span></a>
  </div>
</div></section>

<section class="dp-section" style="padding-top:0"><div class="dp-wrap"><div class="dp-info">
  <div><h3>Tester di Toko</h3><p>Coba aroma langsung di toko sebelum memutuskan, bila tester tersedia pada produk.</p></div>
  <div><h3>Jam Operasional</h3><p><?= e($store['jam']) ?></p></div>
  <div><h3>Pengiriman Lokal</h3><p><?= $store['area'] ? e($store['area']) : 'Tersedia pesan antar di area sekitar toko; area &amp; biaya diatur toko saat checkout.' ?></p></div>
</div></div></section>
<?php dpPageEnd($pdo); ?>
