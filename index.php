<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';

$store = dpStore($pdo);
$sel = dpProductSelect($pdo);
$act = 'WHERE ' . DP_ACTIVE_SQL;
$fav = dpFavIds($pdo);
$list = function (string $cond, int $n = 4, string $order = 'p.id DESC') use ($pdo, $sel, $act) {
    return $pdo->query("$sel $act $cond ORDER BY $order LIMIT " . (int)$n)->fetchAll();
};
$audSql = fn($a) => "AND EXISTS (SELECT 1 FROM product_audiences pa WHERE pa.product_id = p.id AND pa.audience = '$a')";
$best = $list('AND p.is_best_seller = 1');
$new  = $list('AND p.is_new_arrival = 1');
$pria = $list($audSql('pria'), 4, 'p.is_best_seller DESC, p.id DESC');
$wanita = $list($audSql('wanita'), 4, 'p.is_best_seller DESC, p.id DESC');
$refill = $list("AND p.format_jual = 'refill'");
$botol = $list("AND p.format_jual = 'botol' AND c.nama NOT IN ('Gift Set')");
$promo = $list('AND ' . shopPromoSqlCond($pdo, 'p'), 4, 'p.promo_persen DESC');
$cats = dpCategoriesWithCount($pdo);
$aromas = dpScentsWithCount($pdo);
$brands = dpBrandsWithCount($pdo);
$testi = dpTestimonials($pdo, 12);
$block = function (string $id, string $title, array $rows, string $href, string $sub = '') use ($pdo, $fav) {
    echo '<section class="dp-section" id="' . $id . '" style="padding-top:26px"><div class="dp-wrap"><div class="dp-sechead"><div><h2>' . e($title) . '</h2>' . ($sub ? '<p class="dp-card-meta" style="margin:2px 0 0">' . e($sub) . '</p>' : '') . '</div><a href="' . e($href) . '">Lihat Semua →</a></div>';
    if (!$rows) echo '<div class="dp-empty">Belum ada produk pada bagian ini.</div>';
    else { echo '<div class="dp-grid">'; foreach ($rows as $p) echo dpProductCard($pdo, $p, '', $fav); echo '</div>'; }
    echo '</div></section>';
};
dpPageStart($pdo, ['title' => 'Beranda', 'active' => 'beranda']);
?>
<!-- 1. Hero -->
<section class="dp-slider" aria-label="Banner utama">
  <div class="dp-slide" style="background-image:url('<?= e(dpImageUrl('dp-hero-1.jpg')) ?>')"><div class="dp-wrap">
    <h1>Djakarta Parfum</h1><p>More Than a Fragrance, It’s a Lifestyle.</p><div><a class="dp-btn dp-btn-gold" href="katalog.php">Belanja Sekarang →</a></div></div></div>
  <div class="dp-slide" style="background-image:url('<?= e(dpImageUrl('dp-hero-2.jpg')) ?>')"><div class="dp-wrap">
    <h1>Temukan Aroma Favoritmu</h1><p>Refill hemat atau botol pilihan — mulai dari 10 ml.</p><div><a class="dp-btn dp-btn-gold" href="aroma.php">Jelajahi Koleksi Aroma</a></div></div></div>
  <div class="dp-dots"><button type="button" aria-label="Slide 1"></button><button type="button" aria-label="Slide 2"></button></div>
</section>
<!-- 2. Keunggulan -->
<section class="dp-benefits"><div class="dp-wrap">
  <div class="dp-benefit"><?= dpSvg('truck') ?><div><b>Antar &amp; Pickup</b>Pilih pengiriman atau ambil di toko</div></div>
  <div class="dp-benefit"><?= dpSvg('shield') ?><div><b>Pembayaran Aman</b>QRIS, transfer, e-wallet, COD</div></div>
  <div class="dp-benefit"><?= dpSvg('chat') ?><div><b>Layanan Responsif</b><?= e($store['jam']) ?></div></div>
  <div class="dp-benefit"><?= dpSvg('store') ?><div><b>Tester di Toko</b>Coba aroma sebelum membeli</div></div>
</div></section>
<!-- 3. Kategori -->
<section class="dp-section" id="kategori"><div class="dp-wrap">
  <div class="dp-title"><h2>Kategori Kami</h2></div>
  <div class="dp-cats"><?php foreach ($cats as $c): ?>
    <a class="dp-cat" href="katalog.php?kategori=<?= (int)$c['id'] ?>" title="<?= e($c['deskripsi']) ?>"><img loading="lazy" src="<?= e(dpImageUrl($c['gambar'])) ?>" alt="Kategori <?= e($c['nama']) ?>"><span><?= e($c['nama']) ?><small><?= (int)$c['jml'] ?> produk</small></span></a>
  <?php endforeach; ?></div>
</div></section>
<!-- 4. Koleksi aroma -->
<section class="dp-section" id="aroma" style="padding-top:10px"><div class="dp-wrap">
  <div class="dp-title"><h2>Koleksi Aroma</h2><p>Pilih berdasarkan karakter wangi yang kamu suka.</p></div>
  <div class="dp-aromas"><?php foreach (array_slice($aromas, 0, 8) as $a): ?>
    <a class="dp-aroma" href="katalog.php?aroma[]=<?= (int)$a['id'] ?>"><img loading="lazy" src="<?= e(dpImageUrl($a['gambar'])) ?>" alt="Aroma <?= e($a['nama']) ?>"><span class="t"><b><?= e($a['nama']) ?></b><span class="k"><?= e($a['deskripsi']) ?></span><span class="n"><?= (int)$a['jml'] ?> produk</span></span></a>
  <?php endforeach; ?></div>
  <p style="text-align:center;margin-top:18px"><a class="dp-btn dp-btn-line" href="aroma.php">Lihat Semua Keluarga Aroma</a></p>
</div></section>
<!-- 5. Brand pilihan -->
<section class="dp-section" id="brand" style="padding-top:10px"><div class="dp-wrap">
  <div class="dp-title"><h2>Brand Pilihan</h2><p>Bandingkan dan temukan produk berdasarkan merek.</p></div>
  <div class="dp-brandcards"><?php foreach (array_slice($brands, 0, 6) as $b): ?>
    <a class="dp-brandcard" href="brand.php?slug=<?= e($b['slug']) ?>"><img loading="lazy" src="<?= e(dpImageUrl($b['banner'])) ?>" alt="Banner brand <?= e($b['nama']) ?>"><div><h3><?= e($b['nama']) ?></h3><p><?= e($b['tagline'] ?: $b['deskripsi']) ?></p><span class="n"><?= (int)$b['jml'] ?> produk</span><span class="dp-btn dp-btn-dark">Lihat Koleksi</span></div></a>
  <?php endforeach; ?></div>
  <p style="text-align:center;margin-top:18px"><a class="dp-btn dp-btn-line" href="brand.php">Semua Brand</a></p>
</div></section>
<?php
$block('best-seller', 'Best Seller', $best, 'katalog.php?label=best', 'Pilihan paling disukai pelanggan.');   // 6
$block('new-arrival', 'New Arrival', $new, 'katalog.php?label=new', 'Aroma terbaru di toko.');                   // 7
$block('koleksi-pria', 'Koleksi Pria', $pria, 'katalog.php?untuk=pria', 'Woody, fresh, dan dark luxury.');       // 8
$block('koleksi-wanita', 'Koleksi Wanita', $wanita, 'katalog.php?untuk=wanita', 'Floral, fruity, dan soft luxury.'); // 9
$block('refill', 'Parfum Refill', $refill, 'katalog.php?format=refill', 'Wangi favoritmu, lebih hemat. Pilih ukuran mulai 10 ml.'); // 10
$block('botol', 'Parfum Botol', $botol, 'katalog.php?format=botol', 'Berbagai merek dalam kemasan botol.');         // 11
?>
<!-- 12. Promo -->
<section class="dp-section" id="promo" style="padding-top:26px"><div class="dp-wrap">
  <div class="dp-promo-banner"><img src="<?= e(dpImageUrl('dp-promo-banner.jpg')) ?>" alt="" loading="lazy"><div><h2>Promo Spesial</h2><p>Diskon pilihan untuk parfum dan gift set tertentu. Syarat &amp; periode tertera pada halaman promo.</p><a class="dp-btn dp-btn-gold" href="promo.php">Lihat Semua Promo</a></div></div>
  <?php if ($promo): ?><div class="dp-grid"><?php foreach ($promo as $p) echo dpProductCard($pdo, $p, '', $fav); ?></div><?php endif; ?>
</div></section>
<!-- 13. Testimoni -->
<section class="dp-section" id="testimoni" style="padding-top:10px"><div class="dp-wrap">
  <div class="dp-title"><h2>Kata Pelanggan</h2></div>
  <?php if (!$testi): ?><div class="dp-empty">Ulasan pelanggan akan tampil di sini.</div><?php else: ?>
  <?php
  $starsHtml = function (int $r): string {
      $r = max(0, min(5, $r)); $o = '';
      for ($i = 1; $i <= 5; $i++) $o .= '<span class="s' . ($i <= $r ? ' on' : '') . '" style="--i:' . $i . '">' . ($i <= $r ? '★' : '☆') . '</span>';
      return $o;
  };
  $card = function (array $t, bool $dup) use ($starsHtml): string {
      $h = '<figure class="dp-testi" style="margin:0"' . ($dup ? ' aria-hidden="true"' : '') . '>';
      $h .= '<div class="dp-stars dp-stars-live" aria-label="Rating ' . (int)$t['rating'] . ' dari 5">' . $starsHtml((int)$t['rating']) . '</div>';
      $h .= '<blockquote class="q" style="margin:0">“' . e($t['isi']) . '”</blockquote>';
      $h .= '<figcaption class="m"><span class="av">' . e(mb_strtoupper(mb_substr($t['nama'], 0, 1))) . '</span><span><b>' . e($t['nama']) . '</b><br>' . e(dpDateId($t['created_at']));
      if ($t['produk_nama']) $h .= ' · <a href="detail_menu.php?id=' . (int)$t['produk_id'] . '"' . ($dup ? ' tabindex="-1"' : '') . '>' . e($t['produk_nama']) . '</a>';
      return $h . '</span></figcaption></figure>';
  };
  ?>
  <div class="dp-marquee"><div class="dp-testis dp-testis-run">
    <?php foreach ($testi as $t) echo $card($t, false); ?>
    <?php foreach ($testi as $t) echo $card($t, true); ?>
  </div></div><?php endif; ?>
</div></section>
<!-- 14. Tentang -->
<section class="dp-section" id="tentang" style="padding-top:10px"><div class="dp-wrap"><div class="dp-about">
  <img loading="lazy" src="<?= e(dpImageUrl('dp-about.jpg')) ?>" alt="Tentang Djakarta Parfum">
  <div><h2>Tentang Djakarta Parfum</h2><p>Djakarta Parfum menghadirkan parfum <b>refill</b> dan <b>botol/kemasan</b> dari berbagai merek. Kami membantu kamu menemukan aroma yang cocok — berdasarkan pemakai, karakter aroma, merek, dan ukuran.</p>
  <p>Coba tester di toko, lalu pesan online untuk diantar atau diambil di toko.</p><a class="dp-btn dp-btn-dark" href="user/tentankkami.php">Selengkapnya</a></div>
</div></div></section>
<?php dpPageEnd($pdo); ?>
