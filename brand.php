<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';
$slug = preg_replace('/[^a-z0-9\-]/', '', (string)($_GET['slug'] ?? ''));
$brands = dpBrands($pdo);
$cur = null; foreach ($brands as $b) if ($b['slug'] === $slug) $cur = $b;
$fav = dpFavIds($pdo);
dpPageStart($pdo, ['title' => $cur ? 'Brand ' . $cur['nama'] : 'Brand', 'active' => 'brand']);
$poster = ['mykonos' => 'dp-poster-mykonos.jpg', 'velixir' => 'dp-poster-velixir.jpg'][$slug] ?? 'dp-poster-afnan-cendana.jpg';
?>
<section class="dp-pagehead"><div class="dp-pagehead-art" style="background-image:url('<?= e(dpImageUrl($poster)) ?>')"></div>
  <div class="dp-wrap"><h1><?= $cur ? e($cur['nama']) : 'Brand' ?></h1><p><?= $cur && $cur['deskripsi'] ? e($cur['deskripsi']) : 'Koleksi parfum dari berbagai merek pilihan.' ?></p></div></section>
<div class="dp-wrap" style="padding:26px 20px 44px">
<?php if (!$cur): ?>
  <div class="dp-chips" style="margin-bottom:30px"><?php foreach ($brands as $b): ?><a class="dp-chip" href="brand.php?slug=<?= e($b['slug']) ?>"><?= e($b['nama']) ?> (<?= (int)$b['jml'] ?>)</a><?php endforeach; ?></div>
  <?php if (!$brands): ?><div class="dp-empty">Brand akan tampil di sini setelah admin menambahkannya.</div><?php endif; ?>
<?php else:
  $st = $pdo->prepare(dpProductSelect($pdo) . ' WHERE p.is_active = 1 AND p.tersedia = 1 AND p.deleted_at IS NULL AND p.brand_id = ? ORDER BY p.is_best_seller DESC, p.id DESC');
  $st->execute([(int)$cur['id']]); $rows = $st->fetchAll(); ?>
  <div class="dp-chips" style="margin-bottom:24px"><?php foreach ($brands as $b): ?><a class="dp-chip <?= $b['slug'] === $slug ? 'on' : '' ?>" href="brand.php?slug=<?= e($b['slug']) ?>"><?= e($b['nama']) ?></a><?php endforeach; ?></div>
  <?php if (!$rows): ?><div class="dp-empty">Belum ada produk aktif untuk brand ini.</div>
  <?php else: ?><div class="dp-grid"><?php foreach ($rows as $p) echo dpProductCard($pdo, $p, '', $fav); ?></div><?php endif; ?>
<?php endif; ?>
</div>
<?php dpPageEnd($pdo); ?>
