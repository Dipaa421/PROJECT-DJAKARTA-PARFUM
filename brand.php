<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';
$slug = preg_replace('/[^a-z0-9\-]/', '', (string)($_GET['slug'] ?? ''));
$brands = dpBrandsWithCount($pdo, false);
$cur = null; foreach ($brands as $b) if ($b['slug'] === $slug) $cur = $b;
if ($slug !== '' && !$cur) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
$fav = dpFavIds($pdo);
dpPageStart($pdo, ['title' => $cur ? 'Brand ' . $cur['nama'] : 'Brand', 'active' => 'brand']);
?>
<?php if (!$cur): ?>
<section class="dp-pagehead"><div class="dp-wrap"><h1>Brand</h1><p>Katalog multi-merek: cari dan bandingkan produk berdasarkan merek yang kamu percaya.</p></div></section>
<div class="dp-wrap dp-section">
  <div class="dp-note">Halaman Brand membantu pelanggan menelusuri dan membandingkan produk berdasarkan merek. Seluruh brand pada data demo adalah contoh dan tidak mengklaim afiliasi dengan merek nyata mana pun.</div>
  <div class="dp-brandcards" style="margin-top:18px"><?php foreach ($brands as $b): ?>
    <a class="dp-brandcard" href="brand.php?slug=<?= e($b['slug']) ?>"><img loading="lazy" src="<?= e(dpImageUrl($b['banner'])) ?>" alt="Banner brand <?= e($b['nama']) ?>"><div><h3><?= e($b['nama']) ?></h3><p><?= e($b['deskripsi']) ?></p><span class="n"><?= (int)$b['jml'] ?> produk</span><span class="dp-btn dp-btn-dark">Lihat Koleksi</span></div></a>
  <?php endforeach; if (!$brands): ?><div class="dp-empty">Belum ada brand.</div><?php endif; ?></div>
</div>
<?php else:
  $st = $pdo->prepare(dpProductSelect($pdo) . ' WHERE ' . DP_ACTIVE_SQL . ' AND p.brand_id = ? ORDER BY p.is_best_seller DESC, p.id DESC');
  $st->execute([(int)$cur['id']]); $rows = $st->fetchAll(); ?>
<section class="dp-pagehead"><div class="dp-pagehead-art" style="background-image:url('<?= e(dpImageUrl($cur['banner'])) ?>')"></div>
  <div class="dp-wrap"><div class="dp-crumb" style="padding:0 0 8px;color:#cdbf9f"><a href="brand.php">Brand</a><span>›</span><?= e($cur['nama']) ?></div><h1><?= e($cur['nama']) ?></h1><p><?= e($cur['deskripsi'] ?: $cur['tagline']) ?></p></div></section>
<div class="dp-wrap dp-section">
  <div class="dp-chips" style="margin-bottom:24px"><?php foreach ($brands as $b): ?><a class="dp-chip <?= $b['slug'] === $slug ? 'on' : '' ?>" href="brand.php?slug=<?= e($b['slug']) ?>"><?= e($b['nama']) ?> (<?= (int)$b['jml'] ?>)</a><?php endforeach; ?></div>
  <p class="dp-card-meta"><?= count($rows) ?> produk dari <?= e($cur['nama']) ?></p>
  <?php if (!$rows): ?><div class="dp-empty">Belum ada produk aktif untuk brand ini.<br><a class="dp-btn dp-btn-dark" style="margin-top:12px" href="katalog.php">Lihat Katalog</a></div>
  <?php else: ?><div class="dp-grid"><?php foreach ($rows as $p) echo dpProductCard($pdo, $p, '', $fav); ?></div><?php endif; ?>
</div>
<?php endif; dpPageEnd($pdo); ?>
